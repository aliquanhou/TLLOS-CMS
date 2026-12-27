<?php

/**
 * 闭环自测账号
 *
 * ApiHub 的闭环执行器要拿真实 token 打真实 HTTP，所以需要真实账号密码。
 * 这些值一律从 .env 读取，不写死在代码里——仓库是公开的，凭据不能进代码。
 *
 * .env 里配：
 *   SELFTEST_ADMIN_USERNAME=admin
 *   SELFTEST_ADMIN_PASSWORD=
 *   SELFTEST_CEO_PASSWORD=
 *   SELFTEST_USER_ACCOUNT=
 *   SELFTEST_USER_PASSWORD=
 *   SELFTEST_MERCHANT_USERNAME=
 *   SELFTEST_MERCHANT_PASSWORD=
 *
 * 没配的角色，闭环执行器会跳过该角色的登录，不会用默认弱口令硬闯。
 */

return [
    'admin' => [
        'username' => env('SELFTEST_ADMIN_USERNAME', 'admin'),
        'password' => env('SELFTEST_ADMIN_PASSWORD'),
    ],
    'user' => [
        'account'  => env('SELFTEST_USER_ACCOUNT'),
        'password' => env('SELFTEST_USER_PASSWORD'),
    ],
    'merchant' => [
        'username' => env('SELFTEST_MERCHANT_USERNAME'),
        'password' => env('SELFTEST_MERCHANT_PASSWORD'),
    ],
    'ceo' => [
        'password' => env('SELFTEST_CEO_PASSWORD'),
    ],
];
