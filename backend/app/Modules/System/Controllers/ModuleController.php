<?php

namespace App\Modules\System\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Module\ModuleManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/**
 * 模块管理（P-04）
 *
 * 把 ModuleManager 已经具备的能力（摘要 / 启停）暴露成后台接口，
 * 让「模块」真正可插拔，而不是只能在代码里改 module.json。
 *
 * 路由：/api/v1/admin/modules*
 * 权限：modules 路径段 → developer.manage（见 config/permission_map.php）
 */
class ModuleController extends BaseController
{
    /** 禁止停用的模块：停掉后台就进不去了 */
    protected array $protected = ['core', 'admin', 'permission', 'system', 'systemconfig'];

    public function index()
    {
        $manager = app(ModuleManager::class);
        $rows = $manager->summary();

        foreach ($rows as &$row) {
            $row['protected'] = in_array($row['key'], $this->protected, true);
            $row['deps_ok'] = $manager->isEnabled($row['key']);
        }
        unset($row);

        $meta = $manager->all();
        $list = [];
        foreach ($meta as $key => $m) {
            $item = collect($rows)->firstWhere('key', $key) ?? [];
            $item['type'] = $m['type'] ?? 'business';
            $item['requires'] = $m['requires'] ?? [];
            $item['menus'] = count($m['menus'] ?? []);
            $list[] = $item;
        }

        usort($list, fn ($a, $b) => ($a['order'] ?? 100) <=> ($b['order'] ?? 100));

        return $this->success([
            'list' => $list,
            'total' => count($list),
            'enabled_count' => count(array_filter($list, fn ($x) => !empty($x['active']))),
        ]);
    }

    public function toggle(Request $request, $key)
    {
        $request->validate(['enabled' => 'required|boolean']);

        $key = strtolower($key);
        $manager = app(ModuleManager::class);

        if (!$manager->get($key)) {
            return $this->error('模块不存在：' . $key, 404);
        }
        if (in_array($key, $this->protected, true)) {
            return $this->error('该模块为系统基础模块，不允许停用', 403);
        }

        $enabled = (bool) $request->input('enabled');

        // 依赖校验：被其它已启用模块依赖时不允许停用
        if (!$enabled) {
            $dependents = [];
            foreach ($manager->all() as $k => $m) {
                if (!empty($m['enabled']) && in_array($key, $m['requires'] ?? [], true)) {
                    $dependents[] = $k;
                }
            }
            if ($dependents) {
                return $this->error('以下模块依赖它，不能停用：' . implode('、', $dependents), 422);
            }
        }

        if (!$manager->setEnabled($key, $enabled)) {
            return $this->error('写入 module.json 失败，请检查文件权限', 500);
        }

        $manager->refresh();

        // 模块变动会影响路由装配，清掉各类缓存
        Artisan::call('route:clear');
        Artisan::call('config:clear');
        Cache::forget('admin:permission:module_map');

        return $this->success([
            'key' => $key,
            'enabled' => $enabled,
        ], $enabled ? '模块已启用' : '模块已停用（路由已卸载）');
    }

    /**
     * 业务包总览。
     *
     * 模块是零件，业务包是整机：商城由 13 个模块组成，但它们对外应该是
     * 一个「商城」开关。这里把无包归属的模块归到「平台」，其余按 bundle 分组，
     * 让后台能一次看到「商城开没开」而不是逐个去拨 13 个开关。
     */
    public function bundles()
    {
        $manager = app(ModuleManager::class);

        $groups = [];
        foreach ($manager->all() as $key => $m) {
            $name = ($m['bundle'] ?? null) ?: '__platform__';
            $groups[$name][] = [
                'key'        => $key,
                'title'      => $m['title'],
                'enabled'    => (bool) $m['enabled'],
                'active'     => $manager->isEnabled($key),
                'requires'   => $m['requires'] ?? [],
                'protected'  => in_array($key, $this->protected, true),
                'has_admin'  => is_file($m['path'] . '/Routes/admin.php'),
            ];
        }

        $labels = ['mall' => '商城', '__platform__' => '平台功能'];
        $out = [];

        foreach ($groups as $name => $mods) {
            $isPlatform = $name === '__platform__';

            $out[] = [
                'name'          => $isPlatform ? null : $name,
                'label'         => $labels[$name] ?? $name,
                'count'         => count($mods),
                'active_count'  => count(array_filter($mods, fn ($x) => $x['active'])),
                // 平台包不提供整体开关（core/admin/system 一旦停掉后台就进不去）
                'toggleable'    => !$isPlatform,
                'active'        => $isPlatform ? true : $manager->isBundleActive($name),
                'modules'       => $mods,
            ];
        }

        // 商城排前面，平台最后
        usort($out, function ($a, $b) {
            if ($a['name'] === null) return 1;
            if ($b['name'] === null) return -1;
            return strcmp((string) $a['name'], (string) $b['name']);
        });

        return $this->success(['bundles' => $out]);
    }

    /**
     * 整包启停。停用前先检查包外是否有模块依赖包内模块，
     * 否则会出现「包关了，但某个平台模块还在 requires 它」的半死状态。
     */
    public function toggleBundle(Request $request, $name)
    {
        $request->validate(['enabled' => 'required|boolean']);

        $name = strtolower($name);
        $manager = app(ModuleManager::class);

        $mods = $manager->bundle($name);
        if ($mods === []) {
            return $this->error('业务包不存在：' . $name, 404);
        }

        $enabled = (bool) $request->input('enabled');

        if (!$enabled) {
            $outside = [];
            foreach ($manager->all() as $k => $m) {
                if (($m['bundle'] ?? null) === $name) {
                    continue;
                }
                if (empty($m['enabled'])) {
                    continue;
                }
                foreach ($m['requires'] ?? [] as $dep) {
                    if (isset($mods[$dep])) {
                        $outside[] = $k . ' 依赖 ' . $dep;
                    }
                }
            }

            if ($outside) {
                return $this->error('包外模块仍依赖包内模块，不能整包停用：' . implode('、', $outside), 422);
            }
        }

        $result = $manager->setBundleEnabled($name, $enabled);
        $failed = array_keys(array_filter($result, fn ($ok) => !$ok));

        if ($failed) {
            return $this->error('以下模块写入失败：' . implode('、', $failed), 500);
        }

        $manager->refresh();

        Artisan::call('route:clear');
        Artisan::call('config:clear');
        Cache::forget('admin:permission:module_map');

        // 首页缓存键带商城状态（home_data:mall / home_data:plain），
        // 启停后自然分流到另一个键，不需要强行 flush 掉全站缓存。

        return $this->success([
            'bundle'  => $name,
            'enabled' => $enabled,
            'modules' => count($result),
        ], $enabled ? '业务包已启用' : '业务包已停用（相关路由已卸载）');
    }

    /**
     * 预检：上传一个模块 zip，只检查不落地
     *
     * 为什么要单独一个预检：装模块是要动线上代码的动作，
     * 先让用户看到「这个包里有什么、有没有危险函数、依赖缺不缺」再决定装。
     */
    public function preflight(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:zip|max:20480']);

        $path = $request->file('file')->getRealPath();
        $result = app(\App\Core\Module\ModuleInstaller::class)->inspect($path);

        return $this->success([
            'ok'        => $result['ok'],
            'manifest'  => $result['manifest'],
            'errors'    => $result['errors'],
            'warnings'  => $result['warnings'],
            'files'     => $result['files'],
            'size'      => $result['size'],
            'checksum'  => $result['checksum'],
            'origin'    => $request->file('file')->getClientOriginalName(),
        ], $result['ok'] ? '预检通过，可以安装' : '预检未通过');
    }

    /** 安装：把上传的 zip 落地成 app/Modules/{Key} */
    public function upload(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:zip|max:20480']);

        $file = $request->file('file');
        $keep = storage_path('app/module-uploads');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($keep);
        $saved = $file->move($keep, date('YmdHis') . '-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName()));

        try {
            $result = app(\App\Core\Module\ModuleInstaller::class)->install(
                $saved->getPathname(),
                $request->user()?->id ? (int) $request->user()->id : null,
                (bool) $request->input('enable', true),
                $file->getClientOriginalName()
            );
        } catch (\Throwable $e) {
            return $this->error('安装失败：' . $e->getMessage(), 422);
        }

        Artisan::call('route:clear');
        Artisan::call('config:clear');
        Cache::forget('admin:permission:module_map');

        \App\Core\Security\AuditLog::write('modules', 'install', '安装模块 ' . $result['key'] . '（' . $result['files'] . ' 个文件、' . $result['migrations'] . ' 个迁移）', $request->user()?->id, $request->user()?->username);

        return $this->success($result, '模块已安装并启用');
    }

    /** 卸载：删目录与迁移副本，不动数据库表 */
    public function uninstall(Request $request, $key)
    {
        $key = strtolower($key);

        if (in_array($key, $this->protected, true)) {
            return $this->error('系统基础模块不允许卸载', 403);
        }

        try {
            $result = app(\App\Core\Module\ModuleInstaller::class)->uninstall($key);
        } catch (\Throwable $e) {
            return $this->error('卸载失败：' . $e->getMessage(), 422);
        }

        Artisan::call('route:clear');
        Artisan::call('config:clear');
        Cache::forget('admin:permission:module_map');

        \App\Core\Security\AuditLog::write('modules', 'uninstall', '卸载模块 ' . $key, $request->user()?->id, $request->user()?->username);

        return $this->success($result + ['note' => '数据表与数据未删除，如需彻底清理请手动处理'], '模块已卸载');
    }

    // ---------------------------------------------------------------- 业务包（整包）

    /** GET /admin/modules/packages —— 已安装的整包（vs 单模块） */
    public function packages()
    {
        return $this->success(app(\App\Core\Module\BundleInstaller::class)->installed());
    }

    /** POST /admin/modules/packages/preflight —— 整包预检，不落地 */
    public function packagePreflight(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:zip|max:65536']);

        $file = $request->file('file');
        $result = app(\App\Core\Module\BundleInstaller::class)->inspect($file->getRealPath());

        return $this->success([
            'ok'       => $result['ok'],
            'bundle'   => $result['bundle'],
            'modules'  => $result['modules'],
            'errors'   => $result['errors'],
            'warnings' => $result['warnings'],
            'files'    => $result['files'],
            'migrations' => $result['migrations'],
            'size'     => $result['size'],
            'checksum' => $result['checksum'],
            'origin'   => $file->getClientOriginalName(),
        ], $result['ok'] ? '预检通过，可以安装' : '预检未通过');
    }

    /** POST /admin/modules/packages/upload —— 整包安装（模块 + 迁移 + 静态资源） */
    public function packageUpload(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:zip|max:65536']);

        $file = $request->file('file');
        $keep = storage_path('app/module-uploads');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($keep);
        $saved = $file->move($keep, date('YmdHis') . '-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName()));

        try {
            $result = app(\App\Core\Module\BundleInstaller::class)->install(
                $saved->getPathname(),
                $request->user()?->id ? (int) $request->user()->id : null,
                true,
                $file->getClientOriginalName()
            );
        } catch (\Throwable $e) {
            return $this->error('整包安装失败：' . $e->getMessage(), 422);
        }

        \App\Core\Security\AuditLog::write(
            'modules',
            'bundle_install',
            '安装业务包 ' . $result['key'] . '（' . count($result['modules']) . ' 个模块、' . $result['migrations'] . ' 个迁移）',
            $request->user()?->id,
            $request->user()?->username
        );

        return $this->success($result, '业务包已安装并启用');
    }

    /** DELETE /admin/modules/packages/{key} —— 整包卸载（不动数据表） */
    public function packageUninstall(Request $request, $key)
    {
        try {
            $result = app(\App\Core\Module\BundleInstaller::class)->uninstall($key);
        } catch (\Throwable $e) {
            return $this->error('整包卸载失败：' . $e->getMessage(), 422);
        }

        \App\Core\Security\AuditLog::write(
            'modules',
            'bundle_uninstall',
            '卸载业务包 ' . $result['bundle'],
            $request->user()?->id,
            $request->user()?->username
        );

        return $this->success($result, '业务包已卸载');
    }

    /** 安装记录：这个模块是哪来的、装了多少文件 */
    public function installs()
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('module_installs')) {
            return $this->success(['list' => []]);
        }

        return $this->success([
            'list' => \Illuminate\Support\Facades\DB::table('module_installs')->orderByDesc('id')->get(),
        ]);
    }

    /** GET /admin/modules/market —— 模块市场清单（E-04） */
    public function market()
    {
        return $this->success(app(\App\Core\Module\ModuleMarket::class)->index());
    }

    /** POST /admin/modules/market/install —— 从市场安装（下载 → 校验 → 同一套闸门） */
    public function marketInstall(Request $request)
    {
        $key = trim((string) $request->input('key', ''));
        if ($key === '') {
            return $this->error('key 必填', 422);
        }

        $result = app(\App\Core\Module\ModuleMarket::class)->install($key, (int) ($request->user()?->id ?? 0));

        \App\Core\Security\AuditLog::write(
            'modules',
            'market_install',
            '从市场安装 ' . $key . '：' . ($result['message'] ?? ''),
            $request->user()?->id,
            $request->user()?->username
        );

        return $result['ok']
            ? $this->success($result, $result['message'])
            : $this->error($result['message'], 422, $result);
    }
}
