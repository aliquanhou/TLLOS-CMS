<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 同步后台权限字典
 *
 * admin_permissions 的语义是「后台入口 → 权限点」绑定表：
 *   一行 = 一个后台路径段（module）绑定到一个权限点（code）。
 *   同一个 code 可以绑定多个 module（如 product.manage 绑 products/categories/brands...）。
 *
 * 用法：
 *   php artisan permission:sync-dict            增量写入（默认，不删旧行）
 *   php artisan permission:sync-dict --fresh    先清空再写（仅限初始化）
 *   php artisan permission:sync-dict --prune    删除 config 中已不存在的 module 行
 */
class SyncPermissionDict extends Command
{
    protected $signature = 'permission:sync-dict {--fresh} {--prune}';

    protected $description = '把内置权限映射同步进 admin_permissions 字典表';

    public function handle(): int
    {
        if (!Schema::hasTable('admin_permissions')) {
            $this->error('admin_permissions 表不存在');
            return self::FAILURE;
        }

        if (!Schema::hasColumn('admin_permissions', 'module')) {
            $this->error('admin_permissions 缺少 module 列，请先执行 ALTER TABLE');
            return self::FAILURE;
        }

        $modules = (array) config('permission_map.modules', []);
        $labels  = (array) config('permission_map.labels', []);

        if (!$modules) {
            $this->error('config/permission_map.php 的 modules 为空');
            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            DB::table('admin_permissions')->truncate();
            $this->warn('已清空 admin_permissions');
        }

        if ($this->option('prune')) {
            $removed = DB::table('admin_permissions')
                ->whereNotNull('module')
                ->whereNotIn('module', array_keys($modules))
                ->delete();
            $this->info("清理失效 module 行：{$removed} 条");
        }

        $now = now();
        $created = 0;
        $updated = 0;

        foreach ($modules as $module => $code) {
            $exists = DB::table('admin_permissions')->where('module', $module)->first();

            $payload = [
                'code'   => $code,
                'name'   => $labels[$code] ?? $code,
                'type'   => 'api',
                'status' => 1,
                'updated_at' => $now,
            ];

            if ($exists) {
                DB::table('admin_permissions')->where('id', $exists->id)->update($payload);
                $updated++;
            } else {
                DB::table('admin_permissions')->insert($payload + [
                    'module'     => $module,
                    'parent_id'  => 0,
                    'sort'       => 0,
                    'created_at' => $now,
                ]);
                $created++;
            }
        }

        Cache::forget('admin:permission:module_map');

        $total  = DB::table('admin_permissions')->count();
        $points = DB::table('admin_permissions')->distinct()->count('code');

        $this->info("新增 {$created} 条，更新 {$updated} 条；字典共 {$total} 行 / {$points} 个权限点");

        return self::SUCCESS;
    }
}
