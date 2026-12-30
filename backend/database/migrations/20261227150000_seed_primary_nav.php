<?php

use App\Core\Navigation\NavResolver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * S-01：把原先写死在 header 里的四项导航迁成可编辑的「主导航」。
 *
 * 只建一次（primary 已存在则跳过），因此对已有站点无副作用；
 * 空库安装时也会得到一套能用的导航。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nav_menus') || !Schema::hasTable('nav_items')) {
            return;
        }

        if (DB::table('nav_menus')->where('key', 'primary')->exists()) {
            return;
        }

        $menuId = DB::table('nav_menus')->insertGetId([
            'key'         => 'primary',
            'name'        => '主导航',
            'description' => '站点头部导航（替代原先写死在模板里的链接）',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $items = [
            ['title' => '内容', 'type' => 'link', 'url' => '/articles', 'sort' => 10],
            ['title' => '花型商城', 'type' => 'shop', 'url' => null, 'sort' => 20],
            ['title' => '使用帮助', 'type' => 'link', 'url' => '/page/help', 'sort' => 30],
            ['title' => '关于', 'type' => 'link', 'url' => '/page/about', 'sort' => 40],
        ];

        foreach ($items as $item) {
            if (!in_array($item['type'], NavResolver::TYPES, true)) {
                continue;
            }
            DB::table('nav_items')->insert([
                'menu_id'    => $menuId,
                'parent_id'  => 0,
                'type'       => $item['type'],
                'object_id'  => 0,
                'title'      => $item['title'],
                'url'        => $item['url'],
                'target'     => '_self',
                'sort'       => $item['sort'],
                'status'     => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('nav_menus')) {
            return;
        }

        $menu = DB::table('nav_menus')->where('key', 'primary')->first();
        if ($menu) {
            DB::table('nav_items')->where('menu_id', $menu->id)->delete();
            DB::table('nav_menus')->where('id', $menu->id)->delete();
        }
    }
};
