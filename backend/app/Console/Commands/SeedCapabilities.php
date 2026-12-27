<?php

namespace App\Console\Commands;

use App\Core\Permission\CapabilityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 角色能力初始化（W-09）
 *
 * 幂等：按角色名匹配后整体覆盖 caps，可反复执行。
 * 角色划分：超级管理员 / 运营专员 / 客服专员 / 其他。
 *
 * php artisan caps:seed
 * php artisan caps:seed --dry
 */
class SeedCapabilities extends Command
{
    protected $signature = 'caps:seed {--dry : 只打印计划，不写库}';

    protected $description = '为内置角色写入能力（caps）';

    /** 角色名关键词 => caps（按顺序匹配，先命中先得） */
    private const PRESET = [
        '超级管理员' => [
            'read', 'edit_posts', 'publish_posts', 'edit_others_posts', 'delete_posts',
            'edit_pages', 'publish_pages', 'upload_files', 'manage_categories',
            'manage_media', 'manage_users', 'manage_options',
        ],
        '运营' => [
            'read', 'edit_posts', 'publish_posts', 'edit_others_posts', 'delete_posts',
            'edit_pages', 'publish_pages', 'upload_files', 'manage_categories', 'manage_media',
        ],
        '客服' => [
            'read', 'edit_posts',
        ],
        '编辑' => [
            'read', 'edit_posts', 'publish_posts', 'edit_others_posts', 'delete_posts',
            'edit_pages', 'publish_pages', 'upload_files', 'manage_categories',
        ],
        '作者' => [
            'read', 'edit_posts', 'publish_posts', 'upload_files',
        ],
        // 兜底：其余角色只读
        '*' => ['read'],
    ];

    public function handle(CapabilityService $caps): int
    {
        $roles = DB::table('admin_roles')->orderBy('id')->get(['id', 'name']);

        if ($roles->isEmpty()) {
            $this->error('roles 表为空，先建角色');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry');
        $service = $caps;

        foreach ($roles as $role) {
            $granted = $this->resolveCaps((string) $role->name);

            $this->line(sprintf(
                '%s#%d %s → %s',
                $dry ? '[dry] ' : '',
                $role->id,
                $role->name,
                implode(', ', $granted)
            ));

            if (!$dry) {
                $service->sync((int) $role->id, $granted);
            }
        }

        $this->info($dry ? '演练完成（未写库）' : '能力写入完成');

        return self::SUCCESS;
    }

    /** @return string[] */
    private function resolveCaps(string $roleName): array
    {
        foreach (self::PRESET as $keyword => $caps) {
            if ($keyword === '*') {
                continue;
            }
            if (mb_strpos($roleName, $keyword) !== false) {
                return $caps;
            }
        }

        return self::PRESET['*'];
    }
}
