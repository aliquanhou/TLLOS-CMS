<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 按平台结构重建后台菜单，让 admin_menus 成为侧边栏的唯一真源（J-04）。
 *
 * 背景：
 *   改造前侧边栏由前端 AdminLayout.vue 的 menuGroups 硬编码决定，admin_menus 只被
 *   「菜单管理」页读取，改数据库对界面毫无影响，且两边路径口径还不一致
 *   （DB 存 /products/list，前端路由是 /product/list）。菜单因此有两个真源。
 *
 * 本命令把菜单收敛到数据库一份，分区结构：
 *   仪表盘 / 内容 / 媒体库 / 外观 / 模块 / 用户 / 商城 / 设置 / 权限 / 工具
 * 其中「商城」下的商品、订单、营销、分销、商家、财务、应用是二级目录，
 * 支撑三级导航（商城 → 商品 → 商品列表）。
 *
 * 匹配规则（幂等）：
 *   有 path 的节点按 path 唯一匹配；目录节点（path 为空）按 parent_id + name 匹配。
 *   重复执行只更新不重复插入。
 *
 * 用法：
 *   php artisan menu:sync-platform --dry
 *   php artisan menu:sync-platform
 *   php artisan menu:sync-platform --prune     # 同时清理清单之外的历史菜单
 */
class SyncPlatformMenus extends Command
{
    protected $signature = 'menu:sync-platform {--dry : 只演练不写库} {--prune : 删除清单之外的历史菜单}';

    protected $description = '按平台结构重建后台菜单（侧边栏唯一真源）';

    /** @var array<int,int> 本次处理到的菜单 id */
    protected $touched = [];

    /** @var int 本次处理的节点总数（含演练模式下没有 id 的新建节点） */
    protected $total = 0;

    /** @var array<string,int> */
    protected $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

    public function handle()
    {
        $dry = (bool) $this->option('dry');
        $tree = $this->tree();

        if ($dry) {
            $this->warn('演练模式：不会写入数据库');
        }

        $this->walk($tree, 0, $dry);

        $this->line(sprintf(
            '菜单同步完成：新增 %d，更新 %d，无变化 %d，合计 %d 条',
            $this->stats['created'],
            $this->stats['updated'],
            $this->stats['unchanged'],
            $this->total
        ));

        if ($this->option('prune')) {
            $this->prune($dry);
        }

        return self::SUCCESS;
    }

    /**
     * 递归写入一个层级。
     */
    protected function walk(array $nodes, int $parentId, bool $dry): void
    {
        $sort = 0;

        foreach ($nodes as $node) {
            $sort += 10;
            $this->total++;

            $path = $node['path'] ?? null;
            $name = $node['name'];

            if ($path !== null && $path !== '') {
                $existing = DB::table('admin_menus')->where('path', $path)->first();
            } else {
                $existing = DB::table('admin_menus')
                    ->where('parent_id', $parentId)
                    ->where('name', $name)
                    ->first();
            }

            $payload = [
                'parent_id' => $parentId,
                'name'      => $name,
                'path'      => $path,
                'icon'      => $node['icon'] ?? null,
                'sort'      => $sort,
                'status'    => 1,
                'module'    => $node['module'] ?? null,
                'updated_at' => now(),
            ];

            if ($existing) {
                $id = (int) $existing->id;
                $changed = false;
                foreach ($payload as $k => $v) {
                    if ($k === 'updated_at') {
                        continue;
                    }
                    if ((string) $existing->$k !== (string) $v) {
                        $changed = true;
                        break;
                    }
                }

                if ($changed) {
                    if (!$dry) {
                        DB::table('admin_menus')->where('id', $id)->update($payload);
                    }
                    $this->stats['updated']++;
                } else {
                    $this->stats['unchanged']++;
                }
            } else {
                if (!$dry) {
                    $payload['created_at'] = now();
                    $id = (int) DB::table('admin_menus')->insertGetId($payload);
                } else {
                    $id = 0;
                }
                $this->stats['created']++;
            }

            if ($id) {
                $this->touched[] = $id;
            }

            if (!empty($node['children'])) {
                $this->walk($node['children'], $id, $dry);
            }
        }
    }

    /**
     * 清理清单之外的菜单（默认只提示不删）。
     */
    protected function prune(bool $dry): void
    {
        $stale = DB::table('admin_menus')
            ->when($this->touched, fn ($q) => $q->whereNotIn('id', $this->touched))
            ->get(['id', 'name', 'path']);

        if ($stale->isEmpty()) {
            $this->line('没有需要清理的历史菜单');
            return;
        }

        foreach ($stale as $row) {
            $this->line(sprintf('  清理：id=%d %s %s', $row->id, $row->name, $row->path ?? ''));
        }

        if (!$dry) {
            DB::table('admin_menus')->whereIn('id', $stale->pluck('id')->all())->delete();
        }
    }

    /**
     * 平台菜单结构（path 为空表示目录）。
     */
    protected function tree(): array
    {
        return [
            ['name' => '仪表盘', 'path' => '/dashboard', 'icon' => 'Odometer', 'module' => 'system'],

            ['name' => '内容', 'path' => '', 'icon' => 'Document', 'module' => 'content', 'children' => [
                ['name' => '文章', 'path' => '/content/posts', 'icon' => 'Document', 'module' => 'content'],
                ['name' => '页面', 'path' => '/content/pages', 'icon' => 'Files', 'module' => 'content'],
                ['name' => '分类', 'path' => '/content/terms', 'icon' => 'Collection', 'module' => 'content'],
                ['name' => '字段', 'path' => '/fields/index', 'icon' => 'Tickets', 'module' => 'content'],
            ]],

            ['name' => '媒体库', 'path' => '/system/media', 'icon' => 'Picture', 'module' => 'system'],

            ['name' => '外观', 'path' => '', 'icon' => 'Brush', 'module' => 'decorate', 'children' => [
                ['name' => '主题', 'path' => '/theme/index', 'icon' => 'Brush', 'module' => 'decorate'],
                ['name' => '小工具', 'path' => '/widgets/index', 'icon' => 'Grid', 'module' => 'decorate'],
                ['name' => '页面装修', 'path' => '/decoration/index', 'icon' => 'Monitor', 'module' => 'decorate'],
                ['name' => '装修页面', 'path' => '/decoration/page', 'icon' => 'Document', 'module' => 'decorate'],
                ['name' => '导航图标', 'path' => '/decoration/navigation', 'icon' => 'Grid', 'module' => 'decorate'],
                ['name' => '底部导航', 'path' => '/decoration/tabbar', 'icon' => 'Menu', 'module' => 'decorate'],
                ['name' => '轮播图', 'path' => '/decoration/banner', 'icon' => 'Picture', 'module' => 'decorate'],
                ['name' => '模板管理', 'path' => '/decoration/template', 'icon' => 'Files', 'module' => 'decorate'],
            ]],

            ['name' => '模块', 'path' => '/system/module', 'icon' => 'Grid', 'module' => 'system'],

            ['name' => '用户', 'path' => '', 'icon' => 'User', 'module' => 'user', 'children' => [
                ['name' => '用户列表', 'path' => '/user/list', 'icon' => 'List', 'module' => 'user'],
                ['name' => '会员中心', 'path' => '/member/index', 'icon' => 'UserFilled', 'module' => 'user'],
                ['name' => '用户等级', 'path' => '/user/level', 'icon' => 'Medal', 'module' => 'user'],
                ['name' => '充值记录', 'path' => '/user/recharge', 'icon' => 'Wallet', 'module' => 'user'],
                ['name' => '提现管理', 'path' => '/user/withdraw', 'icon' => 'CreditCard', 'module' => 'user'],
                ['name' => '收货地址', 'path' => '/user/address', 'icon' => 'Location', 'module' => 'user'],
                ['name' => '账户日志', 'path' => '/user/account-log', 'icon' => 'Document', 'module' => 'user'],
                ['name' => '实名认证', 'path' => '/user/auth', 'icon' => 'Postcard', 'module' => 'user'],
                ['name' => '用户积分', 'path' => '/user-center/point', 'icon' => 'Star', 'module' => 'user'],
                ['name' => '用户收藏', 'path' => '/user-center/favorite', 'icon' => 'Heart', 'module' => 'user'],
            ]],

            ['name' => '商城', 'path' => '', 'icon' => 'ShoppingBag', 'module' => 'product', 'children' => [
                ['name' => '商品', 'path' => '', 'icon' => 'Goods', 'module' => 'product', 'children' => [
                    ['name' => '商品列表', 'path' => '/product/list', 'icon' => 'List', 'module' => 'product'],
                    ['name' => '商品分类', 'path' => '/product/category', 'icon' => 'Menu', 'module' => 'product'],
                    ['name' => '商品评价', 'path' => '/product/comment', 'icon' => 'ChatDotRound', 'module' => 'product'],
                    ['name' => '商品SKU', 'path' => '/product/sku', 'icon' => 'Grid', 'module' => 'product'],
                    ['name' => '品牌管理', 'path' => '/product/brand', 'icon' => 'Flag', 'module' => 'product'],
                    ['name' => '商品类型', 'path' => '/product/type', 'icon' => 'Collection', 'module' => 'product'],
                    ['name' => '库存预警', 'path' => '/product/stock-warning', 'icon' => 'Warning', 'module' => 'product'],
                ]],
                ['name' => '订单', 'path' => '', 'icon' => 'Document', 'module' => 'order', 'children' => [
                    ['name' => '订单列表', 'path' => '/order/list', 'icon' => 'List', 'module' => 'order'],
                    ['name' => '订单售后', 'path' => '/order/after-sale', 'icon' => 'RefreshLeft', 'module' => 'order'],
                    ['name' => '订单日志', 'path' => '/order/log', 'icon' => 'Document', 'module' => 'order'],
                    ['name' => '下载凭证', 'path' => '/order/download-log', 'icon' => 'Download', 'module' => 'order'],
                    ['name' => '收款总览', 'path' => '/cashier/index', 'icon' => 'Money', 'module' => 'order'],
                ]],
                ['name' => '营销', 'path' => '', 'icon' => 'Present', 'module' => 'marketing', 'children' => [
                    ['name' => '优惠券', 'path' => '/marketing/coupon', 'icon' => 'Ticket', 'module' => 'marketing'],
                    ['name' => '会员折扣', 'path' => '/marketing/member-discount', 'icon' => 'Discount', 'module' => 'marketing'],
                    ['name' => '限时秒杀', 'path' => '/marketing/seckill', 'icon' => 'AlarmClock', 'module' => 'marketing'],
                    ['name' => '拼团活动', 'path' => '/marketing/group', 'icon' => 'Users', 'module' => 'marketing'],
                    ['name' => '拼团开团', 'path' => '/marketing/pt-open', 'icon' => 'User', 'module' => 'marketing'],
                ]],
                ['name' => '分销', 'path' => '', 'icon' => 'Share', 'module' => 'distribute', 'children' => [
                    ['name' => '分销概览', 'path' => '/distribute/overview', 'icon' => 'DataAnalysis', 'module' => 'distribute'],
                    ['name' => '分销商品', 'path' => '/distribute/goods', 'icon' => 'Goods', 'module' => 'distribute'],
                    ['name' => '分销订单', 'path' => '/distribute/order', 'icon' => 'Document', 'module' => 'distribute'],
                    ['name' => '分销等级', 'path' => '/distribute/level', 'icon' => 'Medal', 'module' => 'distribute'],
                    ['name' => '分销商', 'path' => '/distribute/agent', 'icon' => 'User', 'module' => 'distribute'],
                    ['name' => '分销申请', 'path' => '/distribute/apply', 'icon' => 'CircleCheck', 'module' => 'distribute'],
                    ['name' => '分销设置', 'path' => '/distribute/setting', 'icon' => 'Setting', 'module' => 'distribute'],
                ]],
                ['name' => '商家', 'path' => '', 'icon' => 'Shop', 'module' => 'merchant', 'children' => [
                    ['name' => '商家列表', 'path' => '/merchant/list', 'icon' => 'List', 'module' => 'merchant'],
                    ['name' => '入驻审核', 'path' => '/merchant/audit', 'icon' => 'CircleCheck', 'module' => 'merchant'],
                    ['name' => '商家分类', 'path' => '/merchant/category', 'icon' => 'Menu', 'module' => 'merchant'],
                    ['name' => '账户日志', 'path' => '/merchant/account-log', 'icon' => 'Document', 'module' => 'merchant'],
                    ['name' => '商家菜单', 'path' => '/merchant/menu', 'icon' => 'Menu', 'module' => 'merchant'],
                    ['name' => '商家权限', 'path' => '/merchant/permission', 'icon' => 'Key', 'module' => 'merchant'],
                    ['name' => '商家等级', 'path' => '/merchant/level', 'icon' => 'Medal', 'module' => 'merchant'],
                ]],
                ['name' => '财务', 'path' => '', 'icon' => 'Money', 'module' => 'finance', 'children' => [
                    ['name' => '订单收款', 'path' => '/finance/income', 'icon' => 'Money', 'module' => 'finance'],
                    ['name' => '退款记录', 'path' => '/finance/refund', 'icon' => 'Refund', 'module' => 'finance'],
                    ['name' => '提现管理', 'path' => '/finance/withdraw', 'icon' => 'CreditCard', 'module' => 'finance'],
                    ['name' => '商家结算', 'path' => '/finance/settlement', 'icon' => 'AccountBook', 'module' => 'finance'],
                    ['name' => '结算记录', 'path' => '/finance/settlement-record', 'icon' => 'Document', 'module' => 'finance'],
                ]],
                ['name' => '应用', 'path' => '', 'icon' => 'Grid', 'module' => 'application', 'children' => [
                    ['name' => '充值管理', 'path' => '/application/deposit', 'icon' => 'Wallet', 'module' => 'application'],
                    ['name' => '素材管理', 'path' => '/application/material', 'icon' => 'Picture', 'module' => 'application'],
                    ['name' => '旧版文章', 'path' => '/application/article', 'icon' => 'Document', 'module' => 'application'],
                    ['name' => '消息管理', 'path' => '/application/notice', 'icon' => 'Bell', 'module' => 'application'],
                    ['name' => '商城公告', 'path' => '/application/announcement', 'icon' => 'Promotion', 'module' => 'announcement'],
                    ['name' => '商品采集', 'path' => '/application/collect', 'icon' => 'Download', 'module' => 'application'],
                    ['name' => '客服设置', 'path' => '/application/kefu', 'icon' => 'Service', 'module' => 'application'],
                ]],
            ]],

            ['name' => '设置', 'path' => '', 'icon' => 'Setting', 'module' => 'system', 'children' => [
                ['name' => '基础配置', 'path' => '/system/config', 'icon' => 'Setting', 'module' => 'system'],
                ['name' => '网站设置', 'path' => '/system/web-setting', 'icon' => 'Monitor', 'module' => 'system'],
                ['name' => '多语言', 'path' => '/system/languages', 'icon' => 'FullScreen', 'module' => 'languagepack'],
                ['name' => '内容翻译', 'path' => '/system/translations', 'icon' => 'ChatLineSquare', 'module' => 'languagepack'],
                ['name' => '支付配置', 'path' => '/system/payment', 'icon' => 'Wallet', 'module' => 'payment'],
                ['name' => '支付场景', 'path' => '/system/pay-scene', 'icon' => 'Wallet', 'module' => 'payment'],
                ['name' => '物流配置', 'path' => '/system/express', 'icon' => 'Van', 'module' => 'systemconfig'],
                ['name' => '配送方式', 'path' => '/system/delivery-type', 'icon' => 'Van', 'module' => 'systemconfig'],
                ['name' => '快递模板', 'path' => '/system/express-template', 'icon' => 'Van', 'module' => 'systemconfig'],
                ['name' => '订单设置', 'path' => '/system/order-setting', 'icon' => 'Setting', 'module' => 'order'],
                ['name' => '交易设置', 'path' => '/system/transaction-setting', 'icon' => 'Money', 'module' => 'system'],
                ['name' => '用户设置', 'path' => '/system/user-setting', 'icon' => 'User', 'module' => 'user'],
                ['name' => '通知设置', 'path' => '/system/notice-setting', 'icon' => 'Bell', 'module' => 'system'],
                ['name' => '短信配置', 'path' => '/system/sms-config', 'icon' => 'Message', 'module' => 'system'],
                ['name' => '邮件配置', 'path' => '/system/mail-config', 'icon' => 'Promotion', 'module' => 'system'],
                ['name' => '存储设置', 'path' => '/system/storage', 'icon' => 'Folder', 'module' => 'system'],
                ['name' => '数据字典', 'path' => '/system/dict', 'icon' => 'Collection', 'module' => 'systemConfig'],
                ['name' => '热门搜索', 'path' => '/system/hot-search', 'icon' => 'Search', 'module' => 'system'],
                ['name' => '地区管理', 'path' => '/system/area', 'icon' => 'Location', 'module' => 'systemConfig'],
                ['name' => '定时任务', 'path' => '/system/crontab', 'icon' => 'AlarmClock', 'module' => 'system'],
                ['name' => '渠道配置', 'path' => '/channel/setting', 'icon' => 'Connection', 'module' => 'channel'],
                ['name' => '公众号菜单', 'path' => '/channel/oa-menu', 'icon' => 'Menu', 'module' => 'channel'],
                ['name' => '公众号回复', 'path' => '/channel/oa-reply', 'icon' => 'ChatDotRound', 'module' => 'channel'],
                ['name' => '系统缓存', 'path' => '/system/cache', 'icon' => 'Refresh', 'module' => 'system'],
                ['name' => '系统信息', 'path' => '/system/info', 'icon' => 'InfoFilled', 'module' => 'system'],
                ['name' => '系统升级', 'path' => '/system/upgrade', 'icon' => 'Upload', 'module' => 'system'],
                ['name' => '操作日志', 'path' => '/system/log', 'icon' => 'Document', 'module' => 'system'],
            ]],

            ['name' => '权限', 'path' => '', 'icon' => 'Key', 'module' => 'permission', 'children' => [
                ['name' => '角色管理', 'path' => '/permission/role', 'icon' => 'UserFilled', 'module' => 'permission'],
                ['name' => '菜单管理', 'path' => '/permission/menu', 'icon' => 'Menu', 'module' => 'permission'],
                ['name' => '管理员', 'path' => '/permission/admin', 'icon' => 'User', 'module' => 'permission'],
                ['name' => '岗位管理', 'path' => '/permission/job', 'icon' => 'Postcard', 'module' => 'permission'],
                ['name' => '部门管理', 'path' => '/permission/dept', 'icon' => 'OfficeBuilding', 'module' => 'adminManage'],
                ['name' => '组织架构', 'path' => '/org/index', 'icon' => 'Share', 'module' => 'adminManage'],
            ]],

            ['name' => '工具', 'path' => '', 'icon' => 'Tools', 'module' => 'tools', 'children' => [
                ['name' => '代码生成器', 'path' => '/tools/generator', 'icon' => 'MagicStick', 'module' => 'tools'],
                ['name' => '数据导出', 'path' => '/tools/export', 'icon' => 'Download', 'module' => 'tools'],
                ['name' => 'API 总成', 'path' => '/apihub/index', 'icon' => 'Connection', 'module' => 'apihub'],
                ['name' => '文件管理', 'path' => '/system/file', 'icon' => 'Folder', 'module' => 'system'],
            ]],
        ];
    }
}
