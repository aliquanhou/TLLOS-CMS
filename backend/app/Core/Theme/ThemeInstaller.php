<?php

namespace App\Core\Theme;

use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

/**
 * 主题安装器：把上传的 zip 变成 themes/{key}
 *
 * 安全约束（不是可选项，全都在这里做）：
 *   - 只认白名单扩展名，其余条目直接跳过并计入告警
 *   - 逐条读流写文件，不用 extractTo —— 避免 zip 里的符号链接被还原
 *   - 条目名拒绝绝对路径、盘符、`..`、反斜杠（防 zip slip）
 *   - 总解压体积、文件数、单文件体积三项上限，防压缩炸弹
 *   - 落盘走「临时目录 → rename」，中途失败不会留下半个主题
 *   - 替换已存在主题时先移到 storage/app/theme_trash，可人工回滚
 *   - 扫描危险函数只报不改：主题是管理员主动装的，给风险提示比悄悄改动更诚实
 */
class ThemeInstaller
{
    public const MAX_BYTES = 20 * 1024 * 1024;      // 上传包体积

    public const MAX_UNPACKED = 60 * 1024 * 1024;   // 解压后总体积

    public const MAX_FILE = 5 * 1024 * 1024;        // 单文件体积

    public const MAX_ENTRIES = 3000;

    protected const ALLOWED_EXT = [
        'php', 'css', 'js', 'mjs', 'cjs', 'json', 'map', 'svg', 'png', 'jpg', 'jpeg',
        'gif', 'webp', 'avif', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'md', 'txt', 'html',
    ];

    /** 命中即记告警（不阻断） */
    protected const RISKY = '/\b(eval|assert|create_function)\s*\(|base64_decode\s*\(|\b(shell_exec|passthru|proc_open|popen|pcntl_exec)\s*\(|\bsystem\s*\(|\bexec\s*\(/i';

    protected string $root;

    protected string $trash;

    public function __construct()
    {
        $this->root = base_path('themes');
        $this->trash = storage_path('app/theme_trash');
    }

    /**
     * 安装（或升级）一个主题包
     *
     * @return array{key:string,title:string,version:string,warnings:array,replaced:bool}
     */
    public function install(string $zipPath, string $originalName = ''): array
    {
        if (!File::exists($zipPath)) {
            throw new RuntimeException('上传文件不在临时目录，请重试');
        }
        if (File::size($zipPath) > self::MAX_BYTES) {
            throw new RuntimeException('主题包超过 ' . (self::MAX_BYTES / 1024 / 1024) . 'MB');
        }
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('服务器缺少 zip 扩展，无法解包');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('压缩包损坏或不是 zip 格式');
        }

        try {
            $total = $zip->numFiles;
            if ($total <= 0) {
                throw new RuntimeException('压缩包是空的');
            }
            if ($total > self::MAX_ENTRIES) {
                throw new RuntimeException('压缩包内文件过多（' . $total . ' 个），上限 ' . self::MAX_ENTRIES);
            }

            // 第一遍：找最浅的 theme.json，确定主题根目录前缀
            $rootFile = null;
            $prefix = '';
            for ($i = 0; $i < $total; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($name === '' || substr($name, -1) === '/') {
                    continue;
                }
                $norm = $this->normalize($name);
                if ($norm === null) {
                    throw new RuntimeException('压缩包内含非法路径：' . $name);
                }
                if (basename($norm) === 'theme.json') {
                    if ($rootFile === null || strlen($norm) < strlen($rootFile)) {
                        $rootFile = $norm;
                    }
                }
            }
            if ($rootFile === null) {
                throw new RuntimeException('这个包里没有 theme.json，不是主题包');
            }
            $prefix = dirname($rootFile);
            $prefix = ($prefix === '.' || $prefix === '') ? '' : $prefix . '/';

            // 第二遍：逐条写文件到临时目录
            $tmp = $this->root . '/.installing-' . bin2hex(random_bytes(4));
            File::ensureDirectoryExists($tmp, 0775, true);

            $warnings = [];
            $unpacked = 0;
            $skipped = 0;
            for ($i = 0; $i < $total; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($name === '' || substr($name, -1) === '/') {
                    continue;
                }
                $norm = $this->normalize($name);
                if ($norm === null) {
                    throw new RuntimeException('压缩包内含非法路径：' . $name);
                }
                if ($prefix !== '') {
                    if (strpos($norm, $prefix) !== 0) {
                        continue;
                    }
                    $rel = substr($norm, strlen($prefix));
                } else {
                    $rel = $norm;
                }
                if ($rel === '') {
                    continue;
                }

                $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                if ($ext === '' || !in_array($ext, self::ALLOWED_EXT, true)) {
                    $skipped++;
                    if (count($warnings) < 20) {
                        $warnings[] = '跳过不允许的文件类型：' . $rel;
                    }
                    continue;
                }

                $stat = $zip->statIndex($i);
                $size = (int) ($stat['size'] ?? 0);
                if ($size > self::MAX_FILE) {
                    $warnings[] = '单文件过大已跳过：' . $rel;
                    continue;
                }
                $unpacked += $size;
                if ($unpacked > self::MAX_UNPACKED) {
                    throw new RuntimeException('解压后体积超过 ' . (self::MAX_UNPACKED / 1024 / 1024) . 'MB，已中止');
                }

                $buffer = $zip->getFromIndex($i);
                if ($buffer === false) {
                    $warnings[] = '读取失败已跳过：' . $rel;
                    continue;
                }

                $target = $tmp . '/' . $rel;
                File::ensureDirectoryExists(dirname($target), 0775, true);
                if (File::put($target, $buffer) === false) {
                    throw new RuntimeException('写入失败：' . $rel);
                }
            }

            $metaFile = $tmp . '/theme.json';
            if (!File::exists($metaFile)) {
                throw new RuntimeException('theme.json 不在包根目录，请把它放在压缩包顶层');
            }
            $meta = json_decode((string) File::get($metaFile), true);
            if (!is_array($meta)) {
                throw new RuntimeException('theme.json 不是合法 JSON');
            }

            $key = strtolower(trim((string) ($meta['key'] ?? '')));
            if ($key === '' || !preg_match('/^[a-z0-9][a-z0-9_-]{1,31}$/', $key)) {
                throw new RuntimeException('theme.json 的 key 不合法：必须是 2–32 位小写字母 / 数字 / 下划线 / 连字符');
            }
            if (empty($meta['title'])) {
                throw new RuntimeException('theme.json 缺少 title（主题名称）');
            }
            if (empty($meta['colors']['primary'])) {
                $warnings[] = 'theme.json 没给 colors.primary，前台会回落到默认主色';
            }

            // 危险函数扫描（只报不改）
            $risky = [];
            foreach (File::allFiles($tmp) as $f) {
                if (strtolower($f->getExtension()) !== 'php') {
                    continue;
                }
                if ($f->getSize() > 1024 * 1024) {
                    continue;
                }
                if (preg_match(self::RISKY, (string) File::get($f->getPathname()))) {
                    $risky[] = str_replace($tmp . '/', '', $f->getPathname());
                }
            }
            if ($risky) {
                $warnings[] = '这些模板文件里有可疑调用，请人工确认：' . implode('、', array_slice($risky, 0, 10));
            }
            if ($skipped > 0) {
                $warnings[] = '共跳过 ' . $skipped . ' 个非白名单文件';
            }

            // 落盘：已存在同名主题先备份，再 rename
            File::ensureDirectoryExists($this->root, 0775, true);
            $dest = $this->root . '/' . $key;
            $replaced = false;
            if (File::isDirectory($dest)) {
                $this->moveToTrash($dest, $key . '-before-' . date('YmdHis'));
                $replaced = true;
            }
            if (!@rename($tmp, $dest)) {
                File::copyDirectory($tmp, $dest);
                File::deleteDirectory($tmp);
            }
            @chmod($dest, 0775);

            $this->remember($key, [
                'installed_at' => date('c'),
                'original_name' => $originalName,
                'version' => (string) ($meta['version'] ?? ''),
                'warnings' => $warnings,
            ]);

            return [
                'key' => $key,
                'title' => (string) $meta['title'],
                'version' => (string) ($meta['version'] ?? ''),
                'warnings' => $warnings,
                'replaced' => $replaced,
            ];
        } catch (\Throwable $e) {
            if (isset($tmp) && File::isDirectory($tmp)) {
                File::deleteDirectory($tmp);
            }
            throw $e;
        } finally {
            $zip->close();
        }
    }

    /** 卸载：只移不删，进 trash 可人工取回 */
    public function remove(string $key, string $activeKey): array
    {
        $key = strtolower(trim($key));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,31}$/', $key)) {
            throw new RuntimeException('主题标识不合法');
        }
        if ($key === 'default') {
            throw new RuntimeException('默认主题是兜底主题，不能卸载');
        }
        if ($key === $activeKey) {
            throw new RuntimeException('这个主题正在使用中，先切到别的主题再卸载');
        }
        $dir = $this->root . '/' . $key;
        if (!File::isDirectory($dir)) {
            throw new RuntimeException('主题不存在：' . $key);
        }

        $moved = $this->moveToTrash($dir, $key . '-' . date('YmdHis'));
        $this->forget($key);

        return ['key' => $key, 'trash' => $moved];
    }

    /** 安装记录（给后台显示来源与安装时间） */
    public function installed(): array
    {
        $file = storage_path('app/theme_installed.json');
        if (!File::exists($file)) {
            return [];
        }

        return json_decode((string) File::get($file), true) ?: [];
    }

    protected function remember(string $key, array $meta): void
    {
        $all = $this->installed();
        $all[$key] = $meta;
        File::put(storage_path('app/theme_installed.json'), json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    protected function forget(string $key): void
    {
        $all = $this->installed();
        if (isset($all[$key])) {
            unset($all[$key]);
            File::put(storage_path('app/theme_installed.json'), json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }
    }

    protected function moveToTrash(string $dir, string $name): string
    {
        File::ensureDirectoryExists($this->trash, 0775, true);
        $target = $this->trash . '/' . $name;
        if (!@rename($dir, $target)) {
            File::copyDirectory($dir, $target);
            File::deleteDirectory($dir);
        }

        return $target;
    }

    /** 归一路径；非法返回 null */
    protected function normalize(string $name): ?string
    {
        $name = str_replace('\\', '/', $name);
        if ($name === '' || $name[0] === '/' || preg_match('#^[A-Za-z]:#', $name)) {
            return null;
        }
        $parts = [];
        foreach (explode('/', $name) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                return null;
            }
            $parts[] = $seg;
        }

        return $parts ? implode('/', $parts) : null;
    }
}
