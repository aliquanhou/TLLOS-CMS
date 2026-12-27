<?php

namespace App\Console\Commands;

use App\Core\Module\ModuleManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 模块菜单播种（P-02）
 *
 * 口径：
 *   admin_menus 表 = 运行时唯一菜单来源；
 *   module.json 的 menus = 模块「安装种子」，只在模块新增/升级时写入表，之后以表为准。
 *
 * 幂等：按 path 唯一键 upsert。已存在的菜单只更新 name/icon/module，
 * 不动 parent_id / sort / status / component —— 不覆盖运营调过的顺序与显隐。
 *
 * 用法：
 *   php artisan module:sync-menus --dry-run     只看将要发生什么
 *   php artisan module:sync-menus               落库
 */
class SyncModuleMenus extends Command
{
    protected $signature = 'module:sync-menus {--dry-run} {--module=}';

    protected $description = '把各模块 module.json 的 menus 种子幂等写入 admin_menus';

    public function handle(): int
    {
        if (!Schema::hasTable('admin_menus')) {
            $this->error('admin_menus 表不存在');
            return self::FAILURE;
        }

        $manager = app(ModuleManager::class);
        $seeds = $manager->menus();

        if ($this->option('module')) {
            $only = strtolower($this->option('module'));
            $seeds = array_values(array_filter($seeds, fn ($m) => ($m['module'] ?? '') === $only));
        }

        if (!$seeds) {
            $this->info('没有任何模块声明 menus 种子');
            return self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $created = 0;
        $updated = 0;
        $rows = [];

        foreach ($seeds as $seed) {
            $path = $seed['path'] ?? null;
            if (!$path) {
                $this->warn('跳过无 path 的菜单种子：' . json_encode($seed, JSON_UNESCAPED_UNICODE));
                continue;
            }

            $existing = DB::table('admin_menus')->where('path', $path)->first();
            $name = $seed['title'] ?? $path;
            $icon = $seed['icon'] ?? null;
            $module = $seed['module'] ?? null;

            if ($existing) {
                $rows[] = ['动作' => '更新', 'path' => $path, 'name' => $name, 'module' => $module];
                if (!$dry) {
                    DB::table('admin_menus')->where('id', $existing->id)->update([
                        'name' => $name,
                        'icon' => $icon ?: $existing->icon,
                        'module' => $module,
                        'updated_at' => now(),
                    ]);
                }
                $updated++;
            } else {
                $rows[] = ['动作' => '新增', 'path' => $path, 'name' => $name, 'module' => $module];
                if (!$dry) {
                    DB::table('admin_menus')->insert([
                        'parent_id' => 0,
                        'name' => $name,
                        'path' => $path,
                        'component' => trim($path, '/'),
                        'icon' => $icon,
                        'sort' => 99,
                        'status' => 1,
                        'permission' => $seed['perm'] ?? null,
                        'module' => $module,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $created++;
            }
        }

        $this->table(['动作', 'path', 'name', 'module'], $rows);

        if ($dry) {
            $this->warn("dry-run：将新增 {$created} 条、更新 {$updated} 条，未写库");
        } else {
            $this->info("完成：新增 {$created} 条、更新 {$updated} 条；菜单总数 " . DB::table('admin_menus')->count());
        }

        return self::SUCCESS;
    }
}
