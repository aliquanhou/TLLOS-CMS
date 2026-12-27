<?php

namespace App\Core\Module;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/**
 * 模块在线安装（E-03）
 *
 * 后台上传 zip 即装模块，装之前有三道闸门：
 *
 *   1) 装之前先读包：manifest 必须合法、key 不能撞、依赖必须已启用；
 *   2) 静态危险函数扫描：exec / eval / shell_exec / 反引号 这类直接拒装，并报出文件与行号；
 *   3) PHP 语法自检：每个 .php 先 `php -l`，语法错一个就整包不落地。
 *
 * 装的过程是「先解到临时目录 → 全部检查通过 → 才移进 app/Modules」，
 * 中途任何一步失败都清掉临时目录，线上代码一行不动。
 * 数据库迁移单独记：模块自带的迁移复制成 module_{key}_*.php 再跑，
 * 卸载时只删模块目录与迁移副本，不自动回滚数据表（删表是破坏性动作，交给人决定）。
 */
class ModuleInstaller
{
    protected const KEY_PATTERN = '/^[a-z][a-z0-9_]{2,30}$/';

    /** 静态扫描命中即拒装：这些函数能直接执行任意命令或代码 */
    protected const DANGEROUS = [
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen',
        'pcntl_exec', 'eval', 'assert', 'create_function', 'call_user_func_array',
    ];

    /** 允许出现的危险函数白名单（按「文件路径片段=>函数」精确放行，默认空） */
    protected const ALLOW = [];

    public function __construct(protected ModuleManager $manager) {}

    /**
     * 只检查不安装：给后台「预检」用
     *
     * @return array{ok:bool, manifest:array, errors:array, warnings:array, files:int, size:int, checksum:string}
     */
    public function inspect(string $zipPath): array
    {
        $result = ['ok' => false, 'manifest' => [], 'errors' => [], 'warnings' => [], 'files' => 0, 'size' => 0, 'checksum' => ''];

        if (!is_file($zipPath)) {
            $result['errors'][] = '安装包不存在';

            return $result;
        }

        $result['size'] = filesize($zipPath);
        $result['checksum'] = hash_file('sha256', $zipPath);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $result['errors'][] = '不是有效的 zip 包（或已损坏）';

            return $result;
        }

        $tmp = $this->makeTempDir();
        try {
            if (!$this->extractSafely($zip, $tmp, $result['errors'])) {
                return $result;
            }
            $zip->close();

            $root = $this->findRoot($tmp);
            if ($root === null) {
                $result['errors'][] = '包里找不到 module.json（模块根目录必须有它）';

                return $result;
            }

            $manifest = json_decode((string) @file_get_contents($root . '/module.json'), true);
            if (!is_array($manifest)) {
                $result['errors'][] = 'module.json 不是合法 JSON';

                return $result;
            }
            $result['manifest'] = $manifest;

            $this->validateManifest($manifest, $result['errors'], $result['warnings']);
            $this->scanFiles($root, $result['errors'], $result['warnings'], $result['files']);

            $result['ok'] = $result['errors'] === [];
        } finally {
            File::deleteDirectory($tmp);
        }

        return $result;
    }

    /**
     * 安装：把 zip 落地成 app/Modules/{Key}
     *
     * @return array{key:string, files:int, migrations:int, enabled:bool}
     */
    public function install(string $zipPath, ?int $adminId = null, bool $enable = true, string $packageName = ''): array
    {
        $check = $this->inspect($zipPath);
        if (!$check['ok']) {
            throw new RuntimeException('预检未通过：' . implode('；', $check['errors']));
        }

        $manifest = $check['manifest'];
        $key = strtolower((string) $manifest['key']);
        $dirName = $this->dirNameFor($manifest);
        $target = app_path('Modules/' . $dirName);

        if (File::isDirectory($target)) {
            throw new RuntimeException("模块目录已存在：app/Modules/{$dirName}。要重装请先卸载。");
        }

        // 依赖必须已安装且启用，否则装上也跑不起来
        $missing = [];
        foreach ((array) ($manifest['requires'] ?? []) as $dep) {
            $dep = strtolower((string) $dep);
            if (!$this->manager->get($dep) || !$this->manager->isEnabled($dep)) {
                $missing[] = $dep;
            }
        }
        if ($missing !== []) {
            throw new RuntimeException('缺少依赖模块（未安装或未启用）：' . implode('、', $missing));
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('无法打开安装包');
        }

        $tmp = $this->makeTempDir();
        $copiedMigrations = [];
        $moved = false;

        try {
            $errs = [];
            $this->extractSafely($zip, $tmp, $errs);
            $zip->close();
            if ($errs !== []) {
                throw new RuntimeException('解包失败：' . implode('；', $errs));
            }

            $root = $this->findRoot($tmp);
            if ($root === null) {
                throw new RuntimeException('包里找不到 module.json');
            }

            // 1) 落地本体
            if (!@rename($root, $target)) {
                // rename 跨分区会失败，退回复制
                File::copyDirectory($root, $target);
                File::deleteDirectory($root);
            }
            $moved = true;

            // 2) 迁移副本：模块自带迁移统一改名进主迁移目录，避免与核心迁移撞名
            $migrations = 0;
            $moduleMigDir = $target . '/database/migrations';
            if (File::isDirectory($moduleMigDir)) {
                $destDir = database_path('migrations');
                foreach (File::files($moduleMigDir) as $f) {
                    if ($f->getExtension() !== 'php') {
                        continue;
                    }
                    // 原名可能带自己的时间戳（2026_12_27_000000_xxx），
                    // 全部剥掉后统一补一个 14 位时间戳，保证主迁移目录里排序仍然合法
                    $bare = preg_replace('/^(\d+_)+/', '', $f->getFilename());
                    $newName = 'module_' . $key . '_' . date('YmdHis') . '_' . $bare;
                    $dest = $destDir . '/' . $newName;
                    File::copy($f->getPathname(), $dest);
                    $copiedMigrations[] = $dest;
                    $migrations++;
                }

                if ($migrations > 0) {
                    \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
                }
            }

            // 3) 安装记录
            if (Schema::hasTable('module_installs')) {
                DB::table('module_installs')->updateOrInsert(
                    ['key' => $key],
                    [
                        'title' => (string) ($manifest['title'] ?? $key),
                        'version' => (string) ($manifest['version'] ?? ''),
                        'type' => (string) ($manifest['type'] ?? 'business'),
                        'source' => 'upload',
                        'package_name' => mb_substr($packageName, 0, 200),
                        'checksum' => $check['checksum'],
                        'files' => $check['files'],
                        'installed_by' => $adminId,
                        'installed_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }

            $this->manager->refresh();

            if (!$enable) {
                $this->manager->setEnabled($key, false);
            } else {
                // 包里的 enabled 可能写 false，安装动作本身表达「我要用它」
                $this->manager->setEnabled($key, true);
            }

            return ['key' => $key, 'files' => $check['files'], 'migrations' => $migrations, 'enabled' => $enable];
        } catch (\Throwable $e) {
            // 回滚：删目录、删迁移副本，让线上回到安装前的样子
            if ($moved && File::isDirectory($target)) {
                File::deleteDirectory($target);
            }
            foreach ($copiedMigrations as $f) {
                @unlink($f);
            }
            throw $e;
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /** 卸载：只删目录与迁移副本，不动数据库表 */
    public function uninstall(string $key): array
    {
        $key = strtolower($key);
        $meta = $this->manager->get($key);
        if (!$meta) {
            throw new RuntimeException("模块不存在：{$key}");
        }
        if ($key === 'core') {
            throw new RuntimeException('内核不可卸载');
        }

        $dirName = basename($meta['path']);
        File::deleteDirectory($meta['path']);

        $removedMigrations = 0;
        foreach (File::glob(database_path('migrations/module_' . $key . '_*.php')) ?: [] as $f) {
            @unlink($f);
            $removedMigrations++;
        }

        if (Schema::hasTable('module_installs')) {
            DB::table('module_installs')->where('key', $key)->delete();
        }

        $this->manager->refresh();

        return ['key' => $key, 'dir' => $dirName, 'migrations_removed' => $removedMigrations];
    }

    // ---------------------------------------------------------------- 内部

    /** 目录名：manifest.dir 优先，其次把 key 首字母大写 */
    protected function dirNameFor(array $manifest): string
    {
        $dir = (string) ($manifest['dir'] ?? '');
        if ($dir !== '' && preg_match('/^[A-Za-z][A-Za-z0-9_]{1,30}$/', $dir)) {
            return $dir;
        }

        return ucfirst(strtolower((string) $manifest['key']));
    }

    public function validateManifest(array $manifest, array &$errors, array &$warnings): void
    {
        $key = strtolower((string) ($manifest['key'] ?? ''));
        if ($key === '') {
            $errors[] = 'module.json 缺少 key';
        } elseif (!preg_match(self::KEY_PATTERN, $key)) {
            $errors[] = "key 不合法（{$key}）：只能用小写字母开头、字母数字下划线，3–31 位";
        } elseif ($key === 'core') {
            $errors[] = 'core 是内核，不允许作为可安装模块';
        }

        if (empty($manifest['title'])) {
            $errors[] = 'module.json 缺少 title';
        }
        if (empty($manifest['version'])) {
            $warnings[] = 'module.json 没有写 version';
        }

        $existing = $this->manager->get($key);
        if ($existing) {
            $errors[] = "模块 {$key} 已安装（app/Modules/" . basename($existing['path']) . '），要重装请先卸载';
        }

        // requires 必须是字符串数组
        if (isset($manifest['requires']) && !is_array($manifest['requires'])) {
            $errors[] = 'requires 必须是数组';
        }
    }

    /** 扫描：路径穿越、可执行脚本、危险函数、语法 */
    public function scanFiles(string $root, array &$errors, array &$warnings, int &$count): void
    {
        $count = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            $count++;
            $path = $file->getPathname();
            $rel = ltrim(str_replace($root, '', $path), DIRECTORY_SEPARATOR);

            if ($file->getExtension() !== 'php') {
                // 模块里混进可执行二进制是危险信号，但不至于直接拒装
                if (in_array(strtolower($file->getExtension()), ['exe', 'so', 'dll', 'bat', 'sh'], true)) {
                    $warnings[] = "包含可执行文件：{$rel}";
                }
                continue;
            }

            $code = (string) @file_get_contents($path);
            $lines = preg_split("/\r\n|\n|\r/", $code) ?: [];

            foreach ($lines as $no => $line) {
                foreach (self::DANGEROUS as $fn) {
                    if (preg_match('/\b' . preg_quote($fn, '/') . '\s*\(/i', $line) && !$this->allowed($rel, $fn)) {
                        $errors[] = "危险函数 {$fn}()：{$rel} 第 " . ($no + 1) . ' 行';
                        continue 3;
                    }
                }
                if ($this->looksLikeShellBacktick($line) && !$this->allowed($rel, 'backtick')) {
                    $errors[] = "反引号执行命令：{$rel} 第 " . ($no + 1) . ' 行';
                    continue 2;
                }
            }

            // 语法检查（exec 可用才做；不可用时降级为提示）
            if (function_exists('exec')) {
                $out = [];
                $code2 = 0;
                @exec('php -l ' . escapeshellarg($path) . ' 2>&1', $out, $code2);
                if ($code2 !== 0) {
                    $errors[] = '语法错误：' . $rel . ' — ' . mb_substr(implode(' ', $out), 0, 200);
                }
            } else {
                $warnings[] = '服务器禁用 exec，已跳过 PHP 语法自检';
            }
        }

        if ($count === 0) {
            $errors[] = '安装包是空的';
        }
    }

    protected function allowed(string $rel, string $fn): bool
    {
        return in_array($rel . ':' . $fn, self::ALLOW, true);
    }

    /**
     * 是否真的是「反引号执行 shell 命令」。
     *
     * 光看有没有反引号会大量误报：注释里的 `表名`、SQL 里的 `字段` 都是正常写法。
     * 真正的命令执行一般长这样：$x = `ls -la`; / echo `id`;
     * 所以这里要求：行内出现反引号，且不是注释行，且不含 SQL 关键字，
     * 且反引号里的内容看起来像命令（有空格、斜杠或常见命令名）。
     */
    protected function looksLikeShellBacktick(string $line): bool
    {
        if (!preg_match_all('/`([^`]*)`/', $line, $m)) {
            return false;
        }

        $trimmed = ltrim($line);
        foreach (['//', '*', '/*', '#'] as $marker) {
            if (str_starts_with($trimmed, $marker)) {
                return false;
            }
        }

        if (preg_match('/\b(select|insert|update|delete|from|where|join|group\s+by|order\s+by|limit|values|exists|table)\b/i', $line)) {
            return false;
        }

        foreach ($m[1] as $inner) {
            if (preg_match('#[\s/]#', $inner) || preg_match('/^(ls|id|whoami|cat|sh|bash|php|curl|wget|rm|cp|mv|echo|ps|kill)\b/i', $inner)) {
                return true;
            }
        }

        return false;
    }

    /** 解包并挡掉路径穿越 */
    public function extractSafely(ZipArchive $zip, string $dest, array &$errors): bool
    {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '') {
                continue;
            }
            $normalized = str_replace('\\', '/', $name);
            if (str_contains($normalized, '../') || str_starts_with($normalized, '/') || preg_match('#^[A-Za-z]:#', $normalized)) {
                $errors[] = "包内含非法路径（路径穿越）：{$name}";
                return false;
            }
        }

        if (!$zip->extractTo($dest)) {
            $errors[] = '解压失败';

            return false;
        }

        return true;
    }

    /** 包内根目录：含 module.json 的那层（支持外面多套一层文件夹） */
    public function findRoot(string $dir): ?string
    {
        if (is_file($dir . '/module.json')) {
            return $dir;
        }

        $items = array_values(array_filter(scandir($dir) ?: [], fn ($i) => $i !== '.' && $i !== '..'));
        if (count($items) === 1 && is_dir($dir . '/' . $items[0]) && is_file($dir . '/' . $items[0] . '/module.json')) {
            return $dir . '/' . $items[0];
        }

        return null;
    }

    public function makeTempDir(): string
    {
        $dir = storage_path('app/module-tmp/' . uniqid('m', true));
        File::ensureDirectoryExists($dir);

        return $dir;
    }
}
