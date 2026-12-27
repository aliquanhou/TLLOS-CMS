<?php

/**
 * 后台权限映射表（内置默认）
 *
 * 作用：把「后台路径首段」映射到「权限点 code」。
 * 优先级：admin_permissions 表（运营可改） > 本文件（内置兜底）。
 *
 * 新增一个后台模块时：
 *   1) 在本文件 modules 里登记 路径段 => 权限点；
 *   2) 跑 php artisan permission:sync-dict 写入字典表；
 *   3) 中间件无需改动，自动生效。
 */

return [

    // 权限点中文名（用于后台权限点列表展示）
    'labels' => [
        'dashboard.view'      => '工作台查看',
        'product.manage'      => '商品管理',
        'order.manage'        => '订单管理',
        'after_sales.manage'  => '售后管理',
        'decorate.manage'     => '页面装修',
        'finance.manage'      => '财务管理',
        'user.manage'         => '会员管理',
        'permission.manage'   => '权限管理',
        'system.manage'       => '系统设置',
        'distribute.manage'   => '分销管理',
        'marketing.manage'    => '营销管理',
        'application.manage'  => '内容应用',
        'merchant.manage'     => '商户管理',
        'logistics.manage'    => '物流管理',
        'content.manage'      => '内容审核',
        'invoice.manage'      => '发票管理',
        'channel.manage'      => '渠道管理',
        'organization.manage' => '组织架构',
        'developer.manage'    => '开发者工具',
    ],

    // 路径首段 => 权限点
    'modules' => [
        'dashboard' => 'dashboard.view',

        'products' => 'product.manage',
        'categories' => 'product.manage',
        'brands' => 'product.manage',
        'product-types' => 'product.manage',
        'goods-sku' => 'product.manage',
        'stock-warnings' => 'product.manage',
        'download-logs' => 'product.manage',

        'orders' => 'order.manage',
        'refunds' => 'order.manage',
        'order-log' => 'order.manage',
        'order-setting' => 'order.manage',

        'after-sale' => 'after_sales.manage',

        'decorate' => 'decorate.manage',

        'theme' => 'decorate.manage',

        'finance' => 'finance.manage',
        'settlement-record' => 'finance.manage',
        'pay-configs' => 'finance.manage',
        'pay-scene' => 'finance.manage',
        'transaction-setting' => 'finance.manage',

        'users' => 'user.manage',
        'user-points' => 'user.manage',
        'user-favorites' => 'user.manage',
        'user-auth' => 'user.manage',
        'user-center' => 'user.manage',
        'user-setting' => 'user.manage',

        'roles' => 'permission.manage',
        'menus' => 'permission.manage',
        'admin-manage' => 'permission.manage',
        'admin-dept' => 'permission.manage',
        'permission' => 'permission.manage',

        'settings' => 'system.manage',
        'system' => 'system.manage',
        'system-config' => 'system.manage',
        'system-info' => 'system.manage',
        'crontabs' => 'system.manage',
        'storage-configs' => 'system.manage',
        'sms-configs' => 'system.manage',
        'sms-config' => 'system.manage',
        'file-managers' => 'system.manage',
        'operation-logs' => 'system.manage',
        'cache' => 'system.manage',
        'dicts' => 'system.manage',
        'storage' => 'system.manage',
        'web-setting' => 'system.manage',

        'distribute' => 'distribute.manage',

        'coupons' => 'marketing.manage',
        'seckills' => 'marketing.manage',
        'bargains' => 'marketing.manage',
        'marketing' => 'marketing.manage',
        'hot-searches' => 'marketing.manage',

        'agreements' => 'application.manage',
        'announcements' => 'application.manage',
        'announcement' => 'application.manage',
        'application' => 'application.manage',
        'gathers' => 'application.manage',
        'articles' => 'application.manage',
        'help' => 'application.manage',
        'docs' => 'application.manage',

        'merchants' => 'merchant.manage',
        'merchant-levels' => 'merchant.manage',
        'merchant-categories' => 'merchant.manage',
        'merchant-account-logs' => 'merchant.manage',
        'shop-center' => 'merchant.manage',
        'shop-menu' => 'merchant.manage',
        'shop-permission' => 'merchant.manage',

        'express-templates' => 'logistics.manage',
        'delivery-type' => 'logistics.manage',
        'logistics-configs' => 'logistics.manage',
        'areas' => 'logistics.manage',

        'content' => 'content.manage',
        'posts' => 'content.manage',
        'media' => 'content.manage',
        'nav-menus' => 'decorate.manage',
        'nav-items' => 'decorate.manage',
        'terms' => 'content.manage',
        'post-types' => 'content.manage',
        'comments' => 'content.manage',
        'sensitive-words' => 'content.manage',
        'notices' => 'content.manage',
        'notice-setting' => 'content.manage',

        'invoices' => 'invoice.manage',
        'channel' => 'channel.manage',
        'organization' => 'organization.manage',

        'generator' => 'developer.manage',
        'upgrade' => 'developer.manage',
        'export' => 'developer.manage',
        'jobs' => 'developer.manage',
        'groups' => 'developer.manage',
        'pt-open' => 'developer.manage',
        'modules' => 'developer.manage',
    ],

    // 所有登录管理员都放行的路径段（不校验权限点）
    'public' => ['profile', 'logout'],
];
