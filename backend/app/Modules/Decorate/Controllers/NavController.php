<?php

namespace App\Modules\Decorate\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Navigation\NavResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 前台导航（地基 G-06 / S-01）
 *
 * 与主题解耦：换皮不丢导航配置。
 *  - 前台：GET /api/v1/nav/{key} 返回树形（含解析后的 url）
 *  - 后台：导航套（nav_menus）与导航项（nav_items）的增删改查
 *
 * 菜单项只存「指向什么」，URL 在渲染时由 NavResolver 算：
 * 内容换 slug、分类改名、商城模块停用都不会留死链。
 */
class NavController extends BaseController
{
    // ---------------------------------------------------------------- 前台

    /** GET /api/v1/nav/{key} */
    public function show(string $key)
    {
        $nav = app(NavResolver::class);
        $items = $nav->tree($key);

        return $this->success(['key' => $key, 'items' => $items]);
    }

    /** GET /api/v1/nav —— 一次返回全部导航套 */
    public function all()
    {
        $menus = DB::table('nav_menus')->orderBy('id')->get();
        $nav = app(NavResolver::class);
        $out = [];

        foreach ($menus as $menu) {
            $out[] = [
                'key'   => $menu->key,
                'name'  => $menu->name,
                'items' => $nav->tree($menu->key, false),
            ];
        }

        return $this->success($out);
    }

    // ---------------------------------------------------------------- 后台

    /** GET /admin/nav-menus */
    public function menuIndex()
    {
        $menus = DB::table('nav_menus')->orderBy('id')->get()->map(function ($m) {
            $m->item_count = DB::table('nav_items')->where('menu_id', $m->id)->count();

            return $m;
        });

        return $this->success($menus);
    }

    /** POST /admin/nav-menus */
    public function menuStore(Request $request)
    {
        $name = trim((string) $request->input('name', ''));
        $key = trim((string) $request->input('key', ''));

        if ($name === '') {
            return $this->error('导航名称必填', 422);
        }
        if ($key === '') {
            $key = Str::slug($name) ?: 'nav-' . substr(md5($name . microtime()), 0, 6);
        }
        if (DB::table('nav_menus')->where('key', $key)->exists()) {
            return $this->error('该标识已存在', 422);
        }

        $id = DB::table('nav_menus')->insertGetId([
            'key'         => $key,
            'name'        => $name,
            'description' => $request->input('description'),
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return $this->success(['id' => $id, 'key' => $key], '创建成功');
    }

    /** DELETE /admin/nav-menus/{id} */
    public function menuDestroy(int $id)
    {
        $menu = DB::table('nav_menus')->where('id', $id)->first();
        if (!$menu) {
            return $this->error('导航不存在', 404);
        }

        DB::table('nav_items')->where('menu_id', $id)->delete();
        DB::table('nav_menus')->where('id', $id)->delete();
        app(NavResolver::class)->flush();

        return $this->success(null, '已删除');
    }

    /** GET /admin/nav-options —— 菜单目标的可选项（类型 / 内容 / 词条） */
    public function options()
    {
        return $this->success(app(NavResolver::class)->options());
    }

    /** GET /admin/nav-items?menu_id=1 */
    public function itemIndex(Request $request)
    {
        $menuId = (int) $request->input('menu_id', 0);
        if ($menuId <= 0) {
            return $this->error('menu_id 必填', 422);
        }

        $rows = DB::table('nav_items')
            ->where('menu_id', $menuId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $nav = app(NavResolver::class);
        $tree = $this->buildTree($rows);
        array_walk($tree, function (&$node) use ($nav) {
            $node['url'] = $nav->urlFor($node);
        });

        return $this->success($tree);
    }

    /** POST /admin/nav-items */
    public function itemStore(Request $request)
    {
        $menuId = (int) $request->input('menu_id', 0);
        if (!DB::table('nav_menus')->where('id', $menuId)->exists()) {
            return $this->error('导航不存在', 404);
        }

        $title = trim((string) $request->input('title', ''));
        if ($title === '') {
            return $this->error('标题必填', 422);
        }

        $type = (string) $request->input('type', 'link');
        if (!in_array($type, NavResolver::TYPES, true)) {
            return $this->error('类型不合法', 422);
        }

        $id = DB::table('nav_items')->insertGetId([
            'menu_id'   => $menuId,
            'parent_id' => (int) $request->input('parent_id', 0),
            'type'      => $type,
            'object_id' => (int) $request->input('object_id', 0),
            'title'     => $title,
            'url'       => $request->input('url'),
            'icon'      => $request->input('icon'),
            'target'    => $request->input('target', '_self') === '_blank' ? '_blank' : '_self',
            'sort'      => (int) $request->input('sort', 0),
            'status'    => (int) $request->input('status', 1) ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(NavResolver::class)->flush();

        return $this->success(['id' => $id], '创建成功');
    }

    /** PUT /admin/nav-items/{id} */
    public function itemUpdate(Request $request, int $id)
    {
        $item = DB::table('nav_items')->where('id', $id)->first();
        if (!$item) {
            return $this->error('导航项不存在', 404);
        }

        $data = [];
        foreach (['title', 'url', 'icon'] as $f) {
            if ($request->has($f)) {
                $data[$f] = $request->input($f);
            }
        }
        foreach (['parent_id', 'object_id', 'sort', 'status'] as $f) {
            if ($request->has($f)) {
                $data[$f] = (int) $request->input($f);
            }
        }
        if ($request->has('type')) {
            $type = (string) $request->input('type');
            if (!in_array($type, NavResolver::TYPES, true)) {
                return $this->error('类型不合法', 422);
            }
            $data['type'] = $type;
        }
        if ($request->has('target')) {
            $data['target'] = $request->input('target') === '_blank' ? '_blank' : '_self';
        }

        // 不允许把自己挂到自己下面（简单防环）
        if (isset($data['parent_id']) && $data['parent_id'] === $id) {
            return $this->error('不能把导航项挂到自身下', 422);
        }

        $data['updated_at'] = now();
        DB::table('nav_items')->where('id', $id)->update($data);
        app(NavResolver::class)->flush();

        return $this->success(['id' => $id], '保存成功');
    }

    /** DELETE /admin/nav-items/{id} */
    public function itemDestroy(int $id)
    {
        if (!DB::table('nav_items')->where('id', $id)->exists()) {
            return $this->error('导航项不存在', 404);
        }

        DB::table('nav_items')->where('parent_id', $id)->update(['parent_id' => 0, 'updated_at' => now()]);
        DB::table('nav_items')->where('id', $id)->delete();
        app(NavResolver::class)->flush();

        return $this->success(null, '已删除');
    }

    // ---------------------------------------------------------------- 内部

    protected function buildTree($rows, int $parentId = 0): array
    {
        $out = [];
        foreach ($rows as $row) {
            if ((int) $row->parent_id !== $parentId) {
                continue;
            }
            $item = (array) $row;
            $item['children'] = $this->buildTree($rows, (int) $row->id);
            $out[] = $item;
        }

        return $out;
    }
}
