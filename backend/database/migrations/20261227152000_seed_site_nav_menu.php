<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S-01 站点菜单：后台「外观 → 站点菜单」入口。
 *
 * 幂等：按 path 判断，已存在就不重复插。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('admin_menus')) {
            return;
        }

        $parent = DB::table('admin_menus')->where('path', '/theme/index')->value('parent_id');
        $parentId = (int) ($parent ?: 0);

        if (DB::table('admin_menus')->where('path', '/site/nav')->exists()) {
            return;
        }

        $now = now();

        DB::table('admin_menus')->insert([
            'parent_id'  => $parentId,
            'name'       => '站点菜单',
            'path'       => '/site/nav',
            'component'  => null,
            'icon'       => 'Menu',
            'sort'       => 15,
            'status'     => 1,
            'permission' => null,
            'module'     => 'decorate',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('admin_menus')) {
            DB::table('admin_menus')->where('path', '/site/nav')->delete();
        }
    }
};
