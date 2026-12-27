<?php

/*
| 站点语言配置（多语言地基）
|
| supported 是「代码层面认识哪些语言」，租户实际开哪几种由 settings 里的
| i18n.enabled_locales 决定——代码认识 ≠ 站点启用。这样新加语言只改这张表，
| 不用动路由（路由按 supported 全量注册，中间件再按启用清单卡）。
|
| code 是 URL 段（/en/…），键名是 Laravel 的 app locale（决定 lang/ 目录与
| Carbon 本地化）。两者分离是因为 zh_CN 里那条下划线放进 URL 太丑。
*/
return [

    // 兜底语言：任何语言缺失的翻译都回落这里
    'fallback' => 'zh_CN',

    'supported' => [

        'zh_CN' => [
            'code'   => 'zh',
            'name'   => '简体中文',
            'native' => '简体中文',
            'dir'    => 'ltr',
        ],

        'en' => [
            'code'   => 'en',
            'name'   => 'English',
            'native' => 'English',
            'dir'    => 'ltr',
        ],

    ],

    /*
    | 内容翻译的回落策略：
    |   strict   —— 没有该语言的翻译就显示默认语言内容（推荐，不留空页）
    |   hidden   —— 没有翻译的内容在非默认语言下不出现在列表与详情（做纯英文站时用）
    */
    'content_fallback' => 'strict',

];
