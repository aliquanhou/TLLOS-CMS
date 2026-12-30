<?php

/*
| 商城前台的交付开关。
|
| free_patterns：/shop/free 是否开放"免登录、免下单直接拿源文件"。
|   默认开。要收回就设 SHOP_FREE_PATTERNS=false 并清配置缓存，
|   页面与下载路由一起变 404，付费链路不受影响。
*/

return [
    'free_patterns' => env('SHOP_FREE_PATTERNS', true),
];
