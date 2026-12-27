<?php

/*
| 前台通用文案（简体中文）
|
| 约定：
|   - 键名按「区块.语义」分组，主题里一律 __('site.xxx')，不要写死中文；
|   - 这里只放语法骨架与通用词，正文内容走内容翻译表（post_translations）；
|   - 新增键必须同时补 en 一份，缺失时 en 会回落中文（config/i18n.php fallback）。
*/
return [

    'meta' => [
        'lang' => 'zh-CN',
    ],

    'nav' => [
        'home'     => '首页',
        'articles' => '文章',
        'archive'  => '归档',
        'search'   => '搜索',
        'shop'     => '商城',
        'about'    => '关于',
    ],

    'action' => [
        'read_more' => '阅读全文',
        'back'      => '返回',
        'prev'      => '上一页',
        'next'      => '下一页',
        'submit'    => '提交',
        'unlock'    => '解锁查看',
        'search'    => '搜索',
        'reset'     => '重置',
    ],

    'archive' => [
        'all'         => '全部内容',
        'category'    => '分类：:name',
        'tag'         => '标签：:name',
        'author'      => '作者：:name',
        'date'        => ':year 年 :month 月',
        'empty'       => '这里还没有内容',
        'total'       => '共 :count 篇',
        'page'        => '第 :page 页',
    ],

    'search' => [
        'placeholder' => '输入关键词',
        'results'     => '“:keyword” 的搜索结果',
        'empty'       => '没有找到相关内容',
        'count'       => '找到 :count 条结果',
    ],

    'post' => [
        'published_at' => '发布于 :date',
        'updated_at'   => '更新于 :date',
        'author'       => '作者',
        'views'        => ':count 次阅读',
        'password'     => '这是一篇受保护的内容，请输入访问密码',
        'password_error' => '密码不正确',
        'related'      => '相关内容',
    ],

    'shop' => [
        'title'    => '花型商城',
        'enter'    => '进入商城',
        'disabled' => '商城暂未开放',
    ],

    'footer' => [
        'powered_by' => '由 TLLOS 驱动',
        'copyright'  => '© :year :site',
    ],

    'language' => [
        'switch' => '语言',
        'current' => '当前语言：:name',
    ],

];
