<?php

namespace App\Core\Permission;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 角色能力（caps）服务（W-09）
 *
 * capability 模型：角色 → 一组 cap 字符串（edit_posts / publish_posts / ...），
 * 接口与业务逻辑只问"有没有这个 cap"，不再把授权绑死在菜单或接口路径上。
 *
 * 与既有权限体系的关系：菜单级授权（admin_permissions + permission:auto）保持不变，
 * 本服务补的是**动作级**粒度，两者叠加生效。
 */
class CapabilityService
{
    private const CACHE_TTL = 300;

    /** 平台内置 cap 清单（只保留内容平台用得到的） */
    public const CAPS = [
        'read'                 => '登录后台',
        'edit_posts'           => '编辑文章',
        'publish_posts'        => '发布文章',
        'edit_others_posts'    => '编辑他人文章',
        'delete_posts'         => '删除文章',
        'edit_pages'           => '编辑页面',
        'publish_pages'        => '发布页面',
        'upload_files'         => '上传文件',
        'manage_categories'    => '管理分类/标签',
        'manage_media'         => '管理媒体库',
        'manage_users'         => '管理用户',
        'manage_options'       => '管理站点设置',
    ];

    public function has(int $roleId, string $cap): bool
    {
        if ($roleId <= 0) {
            return false;
        }

        return in_array($cap, $this->all($roleId), true);
    }

    /** @return string[] */
    public function all(int $roleId): array
    {
        return Cache::remember($this->cacheKey($roleId), self::CACHE_TTL, function () use ($roleId) {
            try {
                return DB::table('admin_role_caps')->where('role_id', $roleId)->pluck('cap')->all();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    public function grant(int $roleId, string $cap): void
    {
        if (!isset(self::CAPS[$cap])) {
            throw new \InvalidArgumentException('未知的能力：' . $cap);
        }

        DB::table('admin_role_caps')->updateOrInsert(
            ['role_id' => $roleId, 'cap' => $cap],
            ['created_at' => now()]
        );
        $this->flush($roleId);
    }

    public function revoke(int $roleId, string $cap): void
    {
        DB::table('admin_role_caps')->where('role_id', $roleId)->where('cap', $cap)->delete();
        $this->flush($roleId);
    }

    /** 整体覆盖某角色的 caps */
    public function sync(int $roleId, array $caps): void
    {
        DB::table('admin_role_caps')->where('role_id', $roleId)->delete();
        foreach (array_unique($caps) as $cap) {
            if (isset(self::CAPS[$cap])) {
                DB::table('admin_role_caps')->insert([
                    'role_id'    => $roleId,
                    'cap'        => $cap,
                    'created_at' => now(),
                ]);
            }
        }
        $this->flush($roleId);
    }

    public function flush(int $roleId): void
    {
        Cache::forget($this->cacheKey($roleId));
    }

    /** 角色 × caps 矩阵（后台权限页展示用） */
    public function matrix(): array
    {
        $roles = DB::table('admin_roles')->orderBy('id')->get(['id', 'name', 'description']);
        $rows = DB::table('admin_role_caps')->get(['role_id', 'cap']);

        $map = [];
        foreach ($rows as $r) {
            $map[$r->role_id][] = $r->cap;
        }

        return $roles->map(function ($role) use ($map) {
            return [
                'role_id'     => $role->id,
                'name'        => $role->name,
                'description' => $role->description,
                'caps'        => $map[$role->id] ?? [],
            ];
        })->all();
    }

    private function cacheKey(int $roleId): string
    {
        return 'role_caps_' . $roleId;
    }
}
