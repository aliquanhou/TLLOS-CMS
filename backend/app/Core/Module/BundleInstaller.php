<?php

namespace App\Core\Module;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use ZipArchive;

/**
 * 业务包整包装卸器（Bundle Installer）
 *
 * 与 ModuleInstaller（单个模块）的分工：
 *   ModuleInstaller：一个 module.json 的小包，装进 app/Modules/{Dir}；
 *   BundleInstaller：一个 bundle.json 的整包（如商城 13 个模块 + 迁移 + 前台 SPA），
 *                    装进 modules/{bundle}/{ModuleDir}，一次装卸一整块业务。
 *
 * 包内布局（根目录就是包，zip 外面可以多套一层目录）：
 *
 *   mall/
 *     bundle.json               必需，声明 key / title / version / modules / public
 *     Order/ module.json ...    模块，与 app/Modules 里的布局完全一致
 *     Product/ ...
 *     migrations/               包级数据库迁移（安装时复制成 module_{key}_*.php 再跑）
 *     public/shop/              静态资源，安装时落到 public/shop
 *     admin/                    后台前端产物（模块自带页面，落到 public/modules/{key}/admin）
 *
 * 设计原则与 ModuleInstaller 保持一致：
 *   - 先解到临时目录，全部检查通过才落地；失败清干净，线上代码一行不动；
 *   - 迁移复制成 module_{bundle}_ 前缀，卸载时只删副本，不回滚数据表；
 *   - 静态资源只允许落在 config('modules.package.public_allow') 白名单目录里。
 */
class BundleInstaller
{
    public function __construct(
        protected ModuleManager $manager,
        protected ModuleInstaller $modules,
    ) {}

    /**
     * 只检查不落地（后台预检 / CLI inspect 用）
     *
     * @return array{ok:bool,bundle:array,modules:array,errors:array,warnings:array,files:int,size:int,checksum:string,public:array,migrations:int,schema:int}
     */
    public function inspect(string $zipPath): array
    {
        $result = [
            'ok'         => false,
            'bundle'     => [],
            'modules'    => [],
            'errors'     => [],
            'warnings'   => [],
            'files'      => 0,
            'size'       => 0,
            'checksum'   => '',
            'public'     => [],
            'migrations' => 0,
            'schema'     => 0,
        ];

        if (!is_file($zipPath)) {
            $result['errors'][] = '安装包不存在';

            return $result;
        }

        $result['size'] = (int) filesize($zipPath);
        $result['checksum'] = (string) hash_file('sha256', $zipPath);

        $maxBytes = (int) config('modules.package.max_bytes', 64 * 1024 * 1024);
        if ($result['size'] > $maxBytes) {
            $result['errors'][] = '安装包 ' . $this->human($result['size']) . ' 超过上限 ' . $this->human($maxBytes);

            return $result;
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $result['errors'][] = '不是有效的 zip 包（或已损坏）';

            return $result;
        }

        $tmp = $this->modules->makeTempDir();

        try {
            if (!$this->modules->extractSafely($zip, $tmp, $result['errors'])) {
                return $result;
            }
            $zip->close();

            $root = $this->findBundleRoot($tmp);
            if ($root === null) {
                $result['errors'][] = '包里找不到 bundle.json（整包安装必须有它）';

                return $result;
            }

            $manifest = json_decode((string) @file_get_contents($root . '/bundle.json'), true);
            if (!is_array($manifest)) {
                $result['errors'][] = 'bundle.json 不是合法 JSON';

                return $result;
            }
            $result['bundle'] = $manifest;

            $this->validateBundle($root, $manifest, $result);

            $this->modules->scanFiles($root, $result['errors'], $result['warnings'], $result['files']);

            $result['ok'] = $result['errors'] === [];
        } finally {
            File::deleteDirectory($tmp);
        }

        return $result;
    }

    /**
     * 安装整包：模块落地 modules/{key}，迁移进主迁移目录并执行，静态资源发布到 public。
     *
     * @return array{key:string,modules:array,migrations:int,public:array,files:int,enabled:bool}
     */
    public function install(string $zipPath, ?int $adminId = null, bool $enable = true, string $packageName = ''): array
    {
        $check = $this->inspect($zipPath);
        if (!$check['ok']) {
            throw new RuntimeException('预检未通过：' . implode('；', $check['errors']));
        }

        $key = strtolower((string) $check['bundle']['key']);
        $target = base_path('modules/' . $key);

        if (File::isDirectory($target)) {
            throw new RuntimeException("模块包已存在：modules/{$key}，请先卸载再安装");
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('无法打开安装包');
        }

        $tmp = $this->modules->makeTempDir();
        $moved = false;
        $copiedMigrations = [];
        $publishedDirs = [];

        try {
            $errs = [];
            $this->modules->extractSafely($zip, $tmp, $errs);
            $zip->close();
            if ($errs !== []) {
                throw new RuntimeException('解包失败：' . implode('；', $errs));
            }

            $root = $this->findBundleRoot($tmp);
            if ($root === null) {
                throw new RuntimeException('包里找不到 bundle.json');
            }

            File::ensureDirectoryExists(base_path('modules'));
            if (!@rename($root, $target)) {
                File::copyDirectory($root, $target);
                File::deleteDirectory($root);
            }
            $moved = true;

            // 0) 包级结构基线 schema/*.sql
            //
            // 全部语句写成 CREATE TABLE IF NOT EXISTS：
            //   · 空站装包 —— 这里把商城自己的 51 张表建全（迁移只覆盖其中一部分）；
            //   · 老站装包 —— 表已存在，语句一条也不生效，不会撞表；
            //   · 平台表（用户/内容/设置/权限）由主仓 database/schema/base.sql 负责，
            //     包里的基线只放包自己的表，边界清楚。
            $schemaRan = 0;
            $schemaDir = $target . '/schema';
            if (File::isDirectory($schemaDir)) {
                $sqlFiles = [];
                foreach (File::files($schemaDir) as $f) {
                    if (strtolower($f->getExtension()) === 'sql') {
                        $sqlFiles[$f->getFilename()] = $f->getPathname();
                    }
                }
                ksort($sqlFiles);
                foreach ($sqlFiles as $sqlName => $sqlPath) {
                    try {
                        DB::unprepared((string) file_get_contents($sqlPath));
                        $schemaRan++;
                    } catch (\Throwable $e) {
                        throw new RuntimeException("结构基线 {$sqlName} 执行失败：" . $e->getMessage());
                    }
                }
            }

            // 1) 包级迁移
            //
            // 迁移文件复制成 module_{bundle}_*.php 再逐条执行，而不是直接跑全量 migrate：
            // 存量站点的表早就建好了，migrations 表里记的是原始文件名，副本名字不同会被
            // 当成新迁移再建一次表 → "Table already exists"。所以按「语义名」比对：
            // 已应用过的只复制（留给 fresh 安装用），没应用过的才单条执行。
            $migrations = 0;
            $pending = 0;
            $migDir = $target . '/migrations';
            if (File::isDirectory($migDir)) {
                $applied = [];
                if (Schema::hasTable('migrations')) {
                    foreach (DB::table('migrations')->pluck('migration') as $name) {
                        $applied[$this->migrationSignature((string) $name)] = true;
                    }
                }

                $destDir = database_path('migrations');
                foreach (File::files($migDir) as $f) {
                    if ($f->getExtension() !== 'php') {
                        continue;
                    }
                    $bare = preg_replace('/^(\d+_)+/', '', $f->getFilename());
                    $dest = $destDir . '/module_' . $key . '_' . date('YmdHis') . '_' . $bare;
                    File::copy($f->getPathname(), $dest);
                    $copiedMigrations[] = $dest;
                    $migrations++;

                    if (!isset($applied[$this->migrationSignature($bare)])) {
                        Artisan::call('migrate', [
                            '--path'  => 'database/migrations/' . basename($dest),
                            '--force' => true,
                        ]);
                        $pending++;
                    }
                }
            }

            // 2) 静态资源：包内 public/{dir} → 站点 public/{dir}
            $published = [];
            foreach ((array) ($check['bundle']['public'] ?? []) as $dir) {
                $dir = trim((string) $dir, '/');
                $from = $target . '/public/' . $dir;
                if (!File::isDirectory($from)) {
                    continue;
                }
                $to = public_path($dir);
                if (File::isDirectory($to)) {
                    throw new RuntimeException("静态目录已被占用：public/{$dir}，请先确认并移走");
                }
                File::ensureDirectoryExists(dirname($to));
                File::copyDirectory($from, $to);
                $publishedDirs[] = $to;
                $published[] = 'public/' . $dir;
            }

            // 3) 后台前端产物：包内 admin/ → public/modules/{key}/admin
            $adminFrom = $target . '/admin';
            if (File::isDirectory($adminFrom)) {
                $adminTo = public_path('modules/' . $key . '/admin');
                File::ensureDirectoryExists(dirname($adminTo));
                File::copyDirectory($adminFrom, $adminTo);
                $publishedDirs[] = $adminTo;
                $published[] = 'public/modules/' . $key . '/admin';
            }

            // 4) 安装记录
            if (Schema::hasTable('module_installs')) {
                DB::table('module_installs')->updateOrInsert(
                    ['key' => $key],
                    [
                        'title'        => (string) ($check['bundle']['title'] ?? $key),
                        'version'      => (string) ($check['bundle']['version'] ?? ''),
                        'type'         => 'bundle',
                        'source'       => 'package',
                        'package_name' => mb_substr($packageName, 0, 200),
                        'checksum'     => $check['checksum'],
                        'files'        => $check['files'],
                        'installed_by' => $adminId,
                        'installed_at' => now(),
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ]
                );
            }

            $this->manager->refresh();

            foreach ($check['modules'] as $moduleKey) {
                $this->manager->setEnabled($moduleKey, $enable);
            }

            $this->flushCaches();

            return [
                'key'        => $key,
                'modules'    => $check['modules'],
                'schema'     => $schemaRan,
                'migrations' => $migrations,
                'migrations_ran' => $pending,
                'public'     => $published,
                'files'      => $check['files'],
                'enabled'    => $enable,
            ];
        } catch (\Throwable $e) {
            if ($moved && File::isDirectory($target)) {
                File::deleteDirectory($target);
            }
            foreach ($copiedMigrations as $f) {
                @unlink($f);
            }
            foreach ($publishedDirs as $d) {
                File::deleteDirectory($d);
            }

            throw $e;
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /**
     * 卸载整包：删模块目录、迁移副本、已发布的静态资源。
     * 数据表与数据一律不动——删表是破坏性动作，交给人决定。
     */
    public function uninstall(string $bundleKey): array
    {
        $bundleKey = strtolower($bundleKey);
        $target = base_path('modules/' . $bundleKey);

        if (!File::isDirectory($target)) {
            throw new RuntimeException("模块包不存在：modules/{$bundleKey}");
        }

        $manifest = [];
        if (is_file($target . '/bundle.json')) {
            $manifest = json_decode((string) file_get_contents($target . '/bundle.json'), true) ?: [];
        }

        // 先收集包内模块 key，卸载后要给调用方报告
        $moduleKeys = [];
        foreach (File::directories($target) as $dir) {
            if (is_file($dir . '/module.json')) {
                $meta = json_decode((string) file_get_contents($dir . '/module.json'), true) ?: [];
                $moduleKeys[] = strtolower((string) ($meta['key'] ?? basename($dir)));
            }
        }

        // 1) 已发布的静态资源（只删包自己声明过的目录）
        $removedDirs = [];
        foreach ((array) ($manifest['public'] ?? []) as $dir) {
            $dir = trim((string) $dir, '/');
            if ($dir === '') {
                continue;
            }
            $path = public_path($dir);
            if (File::isDirectory($path)) {
                File::deleteDirectory($path);
                $removedDirs[] = 'public/' . $dir;
            }
        }

        $adminDir = public_path('modules/' . $bundleKey . '/admin');
        if (File::isDirectory($adminDir)) {
            File::deleteDirectory($adminDir);
            $removedDirs[] = 'public/modules/' . $bundleKey . '/admin';
        }

        // 2) 模块本体
        File::deleteDirectory($target);

        // 3) 迁移副本
        $removedMigrations = 0;
        foreach (File::glob(database_path('migrations/module_' . $bundleKey . '_*.php')) ?: [] as $f) {
            @unlink($f);
            $removedMigrations++;
        }

        if (Schema::hasTable('module_installs')) {
            DB::table('module_installs')->where('key', $bundleKey)->delete();
        }

        $this->manager->refresh();
        $this->flushCaches();

        return [
            'bundle'              => $bundleKey,
            'modules'             => $moduleKeys,
            'migrations_removed'  => $removedMigrations,
            'public_removed'      => $removedDirs,
            'note'                => '模块与静态资源已删除，数据库表与数据保留（删表请手动执行）',
        ];
    }

    /** 已安装的整包概览（后台「模块包」页用） */
    public function installed(): array
    {
        $packages = $this->manager->packages();

        foreach ($packages as $key => &$pkg) {
            $manifest = [];
            if (is_file($pkg['path'] . '/bundle.json')) {
                $manifest = json_decode((string) file_get_contents($pkg['path'] . '/bundle.json'), true) ?: [];
            }
            $pkg['bundle'] = $manifest;
            $pkg['uninstallable'] = ($manifest['bundle_type'] ?? '') !== 'system';
            $pkg['public_ready'] = true;
            foreach ((array) ($manifest['public'] ?? []) as $dir) {
                if (!File::isDirectory(public_path(trim((string) $dir, '/')))) {
                    $pkg['public_ready'] = false;
                }
            }
        }
        unset($pkg);

        return [
            'packages'  => array_values($packages),
            'conflicts' => $this->manager->conflicts(),
        ];
    }

    // ------------------------------------------------------------------ 内部

    /**
     * 迁移「语义签名」：去掉时间戳前缀后的名字。
     *
     * 原始迁移 2026083120561713_create_products_table
     * 安装副本 module_mall_20261227…_create_products_table
     * 两者签名都是 create_products_table，用它判断「这张表建过没」。
     */
    protected function migrationSignature(string $name): string
    {
        $name = preg_replace('/\.php$/', '', $name);

        return (string) preg_replace('/^(\d+_)+/', '', $name);
    }

    /** 包根：含 bundle.json 的那一层（支持外面多套一层文件夹） */
    public function findBundleRoot(string $dir): ?string    {
        if (is_file($dir . '/bundle.json')) {
            return $dir;
        }

        $items = array_values(array_filter(scandir($dir) ?: [], fn ($i) => $i !== '.' && $i !== '..'));
        if (count($items) === 1 && is_dir($dir . '/' . $items[0]) && is_file($dir . '/' . $items[0] . '/bundle.json')) {
            return $dir . '/' . $items[0];
        }

        return null;
    }

    /** 包清单校验：key / 模块清单 / 依赖 / public 白名单 */
    protected function validateBundle(string $root, array $manifest, array &$result): void
    {
        $key = strtolower((string) ($manifest['key'] ?? ''));
        $pattern = (string) config('modules.package.key_pattern', '/^[a-z][a-z0-9_]{2,30}$/');

        if ($key === '') {
            $result['errors'][] = 'bundle.json 缺少 key';
        } elseif (!preg_match($pattern, $key)) {
            $result['errors'][] = "包 key 不合法（{$key}）：小写字母开头，3–31 位字母数字下划线";
        }

        if (($manifest['bundle_type'] ?? '') === 'system') {
            $result['errors'][] = '系统内置包不允许以整包方式安装';
        }

        if (empty($manifest['title'])) {
            $result['warnings'][] = 'bundle.json 没有写 title';
        }
        if (empty($manifest['version'])) {
            $result['warnings'][] = 'bundle.json 没有写 version';
        }

        // 已装了同名包
        if (File::isDirectory(base_path('modules/' . $key))) {
            $result['errors'][] = "模块包 {$key} 已安装（modules/{$key}），要重装请先卸载";
        }

        // 模块清单：bundle.json 里声明的目录名
        $declared = (array) ($manifest['modules'] ?? []);
        if ($declared === []) {
            $result['errors'][] = 'bundle.json 的 modules 为空，整包没有可装的模块';

            return;
        }

        $moduleKeys = [];
        $requirements = [];

        foreach ($declared as $dir) {
            $dir = trim((string) $dir, '/');
            if ($dir === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_]{1,30}$/', $dir)) {
                $result['errors'][] = "模块目录名不合法：{$dir}";

                continue;
            }

            $moduleFile = $root . '/' . $dir . '/module.json';
            if (!is_file($moduleFile)) {
                $result['errors'][] = "缺少模块描述：{$dir}/module.json";

                continue;
            }

            $meta = json_decode((string) file_get_contents($moduleFile), true);
            if (!is_array($meta)) {
                $result['errors'][] = "{$dir}/module.json 不是合法 JSON";

                continue;
            }

            $mKey = strtolower((string) ($meta['key'] ?? $dir));
            $moduleKeys[] = $mKey;
            foreach ((array) ($meta['requires'] ?? []) as $dep) {
                $requirements[$mKey][] = strtolower((string) $dep);
            }

            $existing = $this->manager->get($mKey);
            if ($existing) {
                $result['errors'][] = "模块 {$mKey} 已存在（" . $existing['path'] . '），同一个模块不能装两份';
            }
        }

        $result['modules'] = $moduleKeys;

        // 依赖：包内自带，或平台已启用
        foreach ($requirements as $owner => $deps) {
            foreach ($deps as $dep) {
                if (in_array($dep, $moduleKeys, true)) {
                    continue;
                }
                if (!$this->manager->get($dep)) {
                    $result['errors'][] = "模块 {$owner} 依赖 {$dep}，但系统里没有这个模块";
                } elseif (!$this->manager->isEnabled($dep)) {
                    $result['errors'][] = "模块 {$owner} 依赖 {$dep}，但 {$dep} 当前是停用状态";
                }
            }
        }

        // 迁移
        $migDir = $root . '/migrations';
        if (is_dir($migDir)) {
            foreach (File::files($migDir) as $f) {
                if ($f->getExtension() === 'php') {
                    $result['migrations']++;
                } else {
                    $result['warnings'][] = '迁移目录里有非 PHP 文件：' . $f->getFilename();
                }
            }
        }

        // 结构基线（schema/*.sql）：必须是 IF NOT EXISTS 写法，否则老站装包会撞表
        $schemaDir = $root . '/schema';
        if (is_dir($schemaDir)) {
            foreach (File::files($schemaDir) as $f) {
                if (strtolower($f->getExtension()) !== 'sql') {
                    continue;
                }
                $result['schema']++;
                $sql = (string) file_get_contents($f->getPathname());
                $created = preg_match_all('/CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i', $sql);
                if ($created > 0) {
                    $result['warnings'][] = "{$f->getFilename()} 里有 {$created} 条 CREATE TABLE 没写 IF NOT EXISTS，老站装包会撞表";
                }
            }
        }

        // 静态资源白名单
        $allow = (array) config('modules.package.public_allow', ['shop', 'modules']);
        foreach ((array) ($manifest['public'] ?? []) as $dir) {
            $dir = trim((string) $dir, '/');
            $top = explode('/', $dir)[0] ?? '';
            if ($dir === '' || !in_array($top, $allow, true)) {
                $result['errors'][] = "public 目录不在白名单内：{$dir}（允许的顶层目录：" . implode('、', $allow) . '）';
                continue;
            }
            if (!is_dir($root . '/public/' . $dir)) {
                $result['errors'][] = "bundle.json 声明了 public/{$dir}，但包里没有这个目录";
                continue;
            }
            if (is_dir(public_path($dir))) {
                $result['errors'][] = "静态目录已被占用：public/{$dir}，请先移走再安装";
            }
        }
    }

    protected function flushCaches(): void
    {
        Artisan::call('route:clear');
        Artisan::call('config:clear');
        Cache::forget('admin:permission:module_map');
    }

    protected function human(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }

        return round($bytes / 1024, 1) . ' KB';
    }
}
