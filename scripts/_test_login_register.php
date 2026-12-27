<?php
$base = 'https://shop.tllos.com/api/v1';
function post($url, $data) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
    ]);
    $r = curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return [$c, json_decode($r, true) ?: $r];
}
function show($label, $c, $j) {
    $ok = '';
    if (is_array($j)) {
        $d = $j['data'] ?? [];
        $ok = 'msg=' . ($j['message'] ?? '') . ' is_new=' . var_export($d['is_new'] ?? null, true)
            . ' user_id=' . ($d['user']['id'] ?? '-') . ' nickname=' . ($d['user']['nickname'] ?? '-')
            . ' email=' . ($d['user']['email'] ?? '-') . ' token=' . (isset($d['token']) ? 'YES' : 'NO');
    } else {
        $ok = substr((string)$j, 0, 120);
    }
    echo str_pad($label, 26) . "HTTP $c  $ok\n";
}

$m = '139' . rand(10000000, 99999999);
$e = 'u' . rand(1000, 9999) . '@example.com';

show('新手机号首次登录(应注册)', ...post("$base/auth/login", ['account' => $m, 'password' => 'test1234']));
show('同手机号再次登录', ...post("$base/auth/login", ['account' => $m, 'password' => 'test1234']));
show('同手机号错密码', ...post("$base/auth/login", ['account' => $m, 'password' => 'wrong999']));
show('新邮箱首次登录(应注册)', ...post("$base/auth/login", ['account' => $e, 'password' => 'test1234']));
show('非法账号', ...post("$base/auth/login", ['account' => 'abc', 'password' => 'test1234']));
show('密码太短', ...post("$base/auth/login", ['account' => $m, 'password' => '123']));

echo "\n测试账号: $m / $e\n";
