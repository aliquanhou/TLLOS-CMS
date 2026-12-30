<?php

namespace App\Core\Module;

use Illuminate\Support\Facades\File;

/**
 * 模块内核（Module Kernel）
 *
 * 设计目标——对标 WordPress 的「主题 / 插件 / 模块」三层：
 *   Core（本目录）：不可关停的地基，负责装配；
 *   Module：一个业务板块（会员、收银台、订单……），等价于 WordPress 插件，
 *           自带 module.json 契约 + Routes/*.php + 后台菜单声明，可独立启停；
 *   Theme：前台外观包，只换皮不动业务，见 ThemeManager。
 *
 * 契约：app/Modules/{Name}/module.json
 * {
 *   "key":"user",            // 唯一标识，也是目录名小写
 *   "title":"会员",
 *   "version":"1.0.0",
 *   "description":"...",
 *   "enabled":true,          // 默认启用
 *   "order":20,              // 装配顺序，小的先加载
 *   "type":"core|business|tool",
 *   "requires":["user"],     // 依赖的其它模块 key
 *   "menus":[{ "group":"会员", "title":"会员列表", "path":"/user/list", "perm":"user.list" }]
 * }
 *
 * 约定目录：
 *   app/Modules/{Name}/Routes/api.php    → 挂在 /api/v1 下（前台/会员端）
 *   app/Modules/{Name}/Routes/admin.php  → 挂在 /api/v1/admin 下（已鉴权）
 *   app/Modules/{Name}/Routes/guest.php  → 挂在 /api/v1 下，无需登录
 *
 * 注意：本内核只负责「发现 + 装配」，不迁移旧路由。
 * 旧 routes/api/v1.php 保持原样运行，新模块可逐步搬进自己的 Routes 目录。
 */
class ModuleManager
{
    /** @var array<string,array> 已发现模块，按装配顺序 */
    protected array $modules = [];

    /** @var array<string,array> key 冲突记录：[key => ['kept'=>内置路径, 'skipped'=>外部路径]] */
    protected array $conflicts = [];

    protected string $basePath;

    public function __construct()
    {
        $this->basePath = (string) config('modules.paths.builtin', app_path('Modules'));
        $this->discover();
    }

    /**
     * 扫描模块根目录。
     *
     * 两类根：builtin（随发行版走的 app/Modules）与 external（整包装卸的
     * backend/modules/{bundle}/{Module}）。builtin 先扫，因此同 key 冲突时
     * 内置版本胜出，外部那份记进 conflicts() 并在后台提示。
     */
    protected function discover(): void
    {
        $this->modules = [];
        $this->conflicts = [];

        foreach ($this->roots() as $source => $root) {
            $this->scanRoot($root, $source);
        }

        uasort($this->modules, function ($a, $b) {
            return [$a['order'], $a['key']] <=> [$b['order'], $b['key']];
        });
    }

    /** 模块根目录，按扫描优先级排列（builtin 在前） */
    public function roots(): array
    {
        $roots = [];

        $builtin = (string) config('modules.paths.builtin', app_path('Modules'));
        if ($builtin !== '') {
            $roots['builtin'] = $builtin;
        }

        $external = (string) config('modules.paths.external', base_path('modules'));
        if ($external !== '') {
            $roots['external'] = $external;
        }

        return $roots;
    }

    protected function scanRoot(string $root, string $source): void
    {
        if (!File::isDirectory($root)) {
            return;
        }

        foreach (File::directories($root) as $dir) {
            // ① 目录本身就是一个模块（内置模块是这种布局）
            if (File::exists($dir . DIRECTORY_SEPARATOR . 'module.json')) {
                $this->registerModule($dir, $source, null);
                continue;
            }

            // ② 目录是一个业务包（外部包：modules/mall/{Order,Product,...}）
            foreach (File::directories($dir) as $sub) {
                if (File::exists($sub . DIRECTORY_SEPARATOR . 'module.json')) {
                    $this->registerModule($sub, $source, $dir);
                }
            }
        }
    }

    protected function registerModule(string $dir, string $source, ?string $packageDir): void
    {
        $meta = json_decode((string) File::get($dir . DIRECTORY_SEPARATOR . 'module.json'), true);
        if (!is_array($meta)) {
            return;
        }

        $meta['dir']    = basename($dir);
        $meta['path']   = $dir;
        $meta['key']    = strtolower((string) ($meta['key'] ?? basename($dir)));
        $meta['title']  = $meta['title'] ?? $meta['dir'];
        $meta['enabled'] = (bool) ($meta['enabled'] ?? true);
        $meta['order']  = (int) ($meta['order'] ?? 100);
        $meta['menus']  = $meta['menus'] ?? [];
        $meta['requires'] = $meta['requires'] ?? [];
        // 声明式钩子（G-03）：模块在 module.json 里挂载平台钩子，无需改别人的代码
        $meta['hooks'] = is_array($meta['hooks'] ?? null) ? $meta['hooks'] : [];
        // 业务包归属：null 表示平台自身功能（内容体系、用户、系统…），
        // 'mall' 表示可整包停用的商城业务。停用包内全部模块后，
        // 平台侧只应依赖数据表契约，不应 import 包内类。
        $meta['bundle'] = isset($meta['bundle']) && $meta['bundle'] !== '' ? strtolower((string) $meta['bundle']) : null;

        // 来源：内置随版本发布，外部来自整包安装，卸载时只动外部
        $meta['source']  = $source;
        $meta['package'] = $packageDir ? $this->packageKey($packageDir) : null;
        if ($meta['bundle'] === null && $meta['package'] !== null) {
            $meta['bundle'] = $meta['package'];
        }

        if (isset($this->modules[$meta['key']])) {
            $this->conflicts[$meta['key']] = [
                'kept'    => $this->modules[$meta['key']]['path'],
                'skipped' => $dir,
            ];

            return;
        }

        $this->modules[$meta['key']] = $meta;
    }

    /** 业务包目录名 → 包 key（优先读包内 bundle.json 的 key） */
    protected function packageKey(string $packageDir): string
    {
        $file = $packageDir . DIRECTORY_SEPARATOR . 'bundle.json';
        if (File::exists($file)) {
            $meta = json_decode((string) File::get($file), true);
            if (is_array($meta) && !empty($meta['key'])) {
                return strtolower((string) $meta['key']);
            }
        }

        return strtolower(basename($packageDir));
    }

    /** 重新扫描（后台启停模块后调用） */
    public function refresh(): void
    {
        $this->discover();
    }

    /** @return array<string,array> */
    public function all(): array
    {
        return $this->modules;
    }

    /** @return array<string,array> 只含已启用且依赖满足的模块 */
    public function enabled(): array
    {
        return array_filter($this->modules, fn ($m) => $this->isEnabled($m['key']));
    }

    public function get(string $key): ?array
    {
        return $this->modules[strtolower($key)] ?? null;
    }

    public function isEnabled(string $key, array $seen = []): bool
    {
        $key = strtolower($key);
        // 循环依赖（A requires B，B requires A）按「未满足」处理，避免无限递归
        if (in_array($key, $seen, true)) {
            return false;
        }
        if (!isset($this->modules[$key])) {
            return false;
        }
        if (!$this->modules[$key]['enabled']) {
            return false;
        }
        $seen[] = $key;
        foreach ($this->modules[$key]['requires'] as $dep) {
            if (!$this->isEnabled($dep, $seen)) {
                return false;
            }
        }
        return true;
    }

    /** 列出某类路由文件：[['prefix'=>..., 'file'=>...], ...] */
    public function routeFiles(string $type = 'api'): array
    {
        $out = [];
        foreach ($this->enabled() as $key => $m) {
            $file = $m['path'] . DIRECTORY_SEPARATOR . 'Routes' . DIRECTORY_SEPARATOR . $type . '.php';
            if (File::exists($file)) {
                $out[] = ['key' => $key, 'type' => $type, 'file' => $file];
            }
        }
        return $out;
    }

    /** 聚合所有启用模块声明的后台菜单 */
    public function menus(): array
    {
        $out = [];
        foreach ($this->enabled() as $m) {
            foreach ($m['menus'] as $menu) {
                $menu['module'] = $m['key'];
                $out[] = $menu;
            }
        }
        return $out;
    }

    /**
     * 聚合所有启用模块声明的钩子（G-03）。
     *
     * @return array<int,array{owner:string,type:string,name:string,handler:string,priority:int}>
     */
    public function hooks(): array
    {
        $out = [];

        foreach ($this->enabled() as $key => $m) {
            $hooks = $m['hooks'] ?? [];
            if (!is_array($hooks) || $hooks === []) {
                continue;
            }

            foreach (['actions' => 'action', 'filters' => 'filter'] as $bucket => $type) {
                foreach ($this->flattenHookBucket($hooks[$bucket] ?? []) as $item) {
                    $name    = trim((string) ($item['name'] ?? ''));
                    $handler = $item['handler'] ?? null;

                    if ($name === '' || !is_string($handler) || trim($handler) === '') {
                        continue;
                    }

                    $out[] = [
                        'owner'    => $key,
                        'type'     => $type,
                        'name'     => $name,
                        'handler'  => trim($handler),
                        'priority' => (int) ($item['priority'] ?? 10),
                    ];
                }
            }
        }

        return $out;
    }

    /** 统一 {"hook":[...]} 与 [{...}] 两种写法 */
    protected function flattenHookBucket($bucket): array
    {
        if (!is_array($bucket) || $bucket === []) {
            return [];
        }

        if (array_is_list($bucket)) {
            return array_values(array_filter($bucket, 'is_array'));
        }

        $out = [];
        foreach ($bucket as $hookName => $entry) {
            $entries = is_array($entry) && array_is_list($entry) ? $entry : [$entry];
            foreach ($entries as $one) {
                if (!is_array($one)) {
                    continue;
                }
                $one['name'] = $one['name'] ?? (string) $hookName;
                $out[] = $one;
            }
        }

        return $out;
    }

    /** 给后台「模块管理」页用的概览 */
    public function summary(): array
    {
        $rows = [];
        foreach ($this->modules as $m) {
            $rows[] = [
                'key'         => $m['key'],
                'title'       => $m['title'],
                'version'     => $m['version'] ?? '1.0.0',
                'description' => $m['description'] ?? '',
                'enabled'     => $m['enabled'],
                'active'      => $this->isEnabled($m['key']),
                'order'       => $m['order'],
                'type'        => $m['type'] ?? 'business',
                'bundle'      => $m['bundle'] ?? null,
                'source'      => $m['source'] ?? 'builtin',
                'package'     => $m['package'] ?? null,
                'requires'    => $m['requires'],
                'has_api'     => File::exists($m['path'] . '/Routes/api.php'),
                'has_admin'   => File::exists($m['path'] . '/Routes/admin.php'),
                'has_guest'   => File::exists($m['path'] . '/Routes/guest.php'),
            ];
        }
        return $rows;
    }

    // ---------------------------------------------------------------- 外部模块包

    /** key 冲突记录：内置与外置同 key 时，内置胜出，这里给后台提示 */
    public function conflicts(): array
    {
        return $this->conflicts;
    }

    /** 该模块是否来自外置模块包（卸载/升级只动外部，内置模块只允许启停） */
    public function isExternal(string $key): bool
    {
        $meta = $this->get($key);

        return $meta !== null && ($meta['source'] ?? 'builtin') === 'external';
    }

    /** @return array<string,array> 全部外置模块 */
    public function externalModules(): array
    {
        return array_filter($this->modules, fn ($m) => ($m['source'] ?? 'builtin') === 'external');
    }

    /**
     * 已安装的业务包清单（按包目录聚合，读包内 bundle.json 拿标题与版本）。
     *
     * 与 bundle() 的区别：bundle() 只回答「包内有哪些模块」，
     * packages() 还要回答「这个包是从哪装的、版本多少、能不能整体卸掉」。
     */
    public function packages(): array
    {
        $out = [];

        // 装入时间以安装记录（module_installs.installed_at）为准；目录 mtime 只做兜底。
        // 目录一被 cp/rsync/改文件就会变，直接把它当「装入时间」会随运维动作漂移，
        // 与安装记录、与真实装入时刻对不上。
        $installedAt = [];
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('module_installs')) {
                $installedAt = \Illuminate\Support\Facades\DB::table('module_installs')
                    ->pluck('installed_at', 'key')
                    ->toArray();
            }
        } catch (\Throwable $e) {
            $installedAt = [];
        }

        foreach ($this->modules as $key => $m) {
            if (($m['source'] ?? 'builtin') !== 'external' || empty($m['package'])) {
                continue;
            }

            $pkg = $m['package'];

            if (!isset($out[$pkg])) {
                $dir = dirname($m['path']);
                $manifest = [];
                $file = $dir . DIRECTORY_SEPARATOR . 'bundle.json';
                if (File::exists($file)) {
                    $manifest = json_decode((string) File::get($file), true) ?: [];
                }

                $out[$pkg] = [
                    'key'         => $pkg,
                    'title'       => (string) ($manifest['title'] ?? $pkg),
                    'version'     => (string) ($manifest['version'] ?? ''),
                    'description' => (string) ($manifest['description'] ?? ''),
                    'path'        => $dir,
                    'installed_at' => $installedAt[$pkg]
                        ?? (@filemtime($dir) ? date('Y-m-d H:i:s', (int) filemtime($dir)) : null),
                    'modules'     => [],
                    'active'      => true,
                ];
            }

            $entry = [
                'key'     => $key,
                'title'   => $m['title'],
                'version' => $m['version'] ?? '',
                'enabled' => (bool) $m['enabled'],
                'active'  => $this->isEnabled($key),
            ];
            $out[$pkg]['modules'][] = $entry;

            if (!$entry['active']) {
                $out[$pkg]['active'] = false;
            }
        }

        ksort($out);

        return $out;
    }

    /** @return array<string,array> 某业务包下的全部模块（不看启用状态） */
    public function bundle(string $name): array    {
        $name = strtolower($name);

        return array_filter($this->modules, fn ($m) => ($m['bundle'] ?? null) === $name);
    }

    /** 包内的模块是否全部处于启用且依赖满足状态 */
    public function isBundleActive(string $name): bool
    {
        $mods = $this->bundle($name);
        if ($mods === []) {
            return false;
        }
        foreach ($mods as $key => $_) {
            if (!$this->isEnabled($key)) {
                return false;
            }
        }
        return true;
    }

    /** 整包启停，返回每个模块的写入结果 */
    public function setBundleEnabled(string $name, bool $enabled): array
    {
        $out = [];
        foreach ($this->bundle($name) as $key => $_) {
            $out[$key] = $this->setEnabled($key, $enabled);
        }
        return $out;
    }

    /** 写回 module.json 的 enabled 开关 */
    public function setEnabled(string $key, bool $enabled): bool    {
        $key = strtolower($key);
        if (!isset($this->modules[$key])) {
            return false;
        }
        if ($key === 'core') {
            return false; // 内核不允许关停
        }

        $file = $this->modules[$key]['path'] . DIRECTORY_SEPARATOR . 'module.json';
        $meta = json_decode(File::get($file), true) ?: [];
        $meta['enabled'] = $enabled;

        $ok = File::put($file, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n") !== false;
        if ($ok) {
            $this->modules[$key]['enabled'] = $enabled;
        }
        return $ok;
    }
}
