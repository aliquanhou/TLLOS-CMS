<?php

/**
 * 联调夹具（W0-3）：模拟 2~3 台机上报，用来在真机上墙之前先看页面。
 *
 * 用法（站点已经跑起来之后）：
 *   php tools/sim_push.php --site=https://hmi.tllos.com \
 *       --keys="A01=hk_xxx,A02=hk_yyy,A03=hk_zzz" --beats=1
 *
 * 参数：
 *   --site     站点根地址，默认 http://127.0.0.1:8000
 *   --keys     机号=上报key，逗号分隔；不发 key 就只打印样例不发请求
 *   --beats    每台发几条心跳，默认 1
 *   --alarm    1 = 每台再发一条报警，默认 0
 *   --code     报警码，默认 E21
 *   --text     报警文本，默认 "联调测试报警"
 *   --kv       心跳里的 state/rpm/rev 用随机值，默认 1
 *
 * 设计原则：这个脚本只做"发"，不做判断 —— 判断归页面。
 * 所以它永远打印服务端返回的原始 JSON，不解释、不重试。
 */

$opt = [
    'site' => 'http://127.0.0.1:8000',
    'keys' => '',
    'beats' => 1,
    'alarm' => 0,
    'code' => 'E21',
    'text' => '联调测试报警',
    'kv' => 1,
];

for ($i = 1; $i < $argc; $i++) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $argv[$i], $m) && array_key_exists($m[1], $opt)) {
        $opt[$m[1]] = $m[2];
    }
}

$site = rtrim((string) $opt['site'], '/');

if (trim((string) $opt['keys']) === '') {
    echo "未提供 --keys，只打印样例报文（不发送）：\n\n";
    echo json_encode([
        'v' => 1, 'kind' => 'beat', 'machine' => 'A01', 'key' => 'hk_xxx',
        'seq' => 1, 'ts' => date('Y-m-d H:i:s'), 'state' => 'RUN', 'rpm' => 18.5, 'rev' => 120,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n\n";
    echo json_encode([
        'v' => 1, 'kind' => 'alarm', 'machine' => 'A01', 'key' => 'hk_xxx',
        'seq' => 2, 'ts' => date('Y-m-d H:i:s'), 'code' => 'R05', 'item' => 'yarn.up',
        'text' => '上段断纱', 'rev' => 120, 'rpm' => 0.0,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
    exit(0);
}

$pairs = [];
foreach (explode(',', (string) $opt['keys']) as $one) {
    $one = trim($one);
    if ($one === '') {
        continue;
    }
    $parts = explode('=', $one, 2);
    if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
        fwrite(STDERR, "无法解析 --keys 片段：$one（应为 机号=key）\n");
        exit(2);
    }
    $pairs[$parts[0]] = $parts[1];
}

$seq = 1;
$stat = ['ok' => 0, 'fail' => 0];

function send(string $url, array $body): array
{
    $ctx = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content' => json_encode($body, JSON_UNESCAPED_UNICODE),
            'timeout' => 5,
            'ignore_errors' => true,
        ],
    ]);

    $raw = @file_get_contents($url, false, $ctx);
    $code = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $code = (int) $m[1];
    }

    return [$code, (string) $raw];
}

foreach ($pairs as $machine => $key) {
    for ($n = 0; $n < max(1, (int) $opt['beats']); $n++) {
        $body = [
            'v' => 1, 'kind' => 'beat', 'machine' => $machine, 'key' => $key, 'seq' => $seq++,
            'ts' => date('Y-m-d H:i:s'),
            'state' => $opt['kv'] ? (mt_rand(0, 3) === 0 ? 'STOP' : 'RUN') : 'RUN',
            'rpm' => $opt['kv'] ? round(mt_rand(150, 240) / 10, 1) : 18.0,
            'rev' => mt_rand(100, 900),
        ];
        [$code, $raw] = send($site . '/api/v1/hmi/push', $body);
        $ok = $code === 200;
        $stat[$ok ? 'ok' : 'fail']++;
        printf("%-5s beat   %d  %s\n", $machine, $code, $raw);
    }

    if ((int) $opt['alarm'] === 1) {
        $body = [
            'v' => 1, 'kind' => 'alarm', 'machine' => $machine, 'key' => $key, 'seq' => $seq++,
            'ts' => date('Y-m-d H:i:s'), 'code' => (string) $opt['code'], 'item' => 'yarn.up',
            'text' => (string) $opt['text'], 'rev' => mt_rand(100, 900), 'rpm' => 0.0,
        ];
        [$code, $raw] = send($site . '/api/v1/hmi/push', $body);
        $ok = $code === 200;
        $stat[$ok ? 'ok' : 'fail']++;
        printf("%-5s alarm  %d  %s\n", $machine, $code, $raw);
    }
}

printf("\n发送完成：成功 %d，失败 %d。刷新 /hmi 看是否上墙。\n", $stat['ok'], $stat['fail']);
exit($stat['fail'] === 0 ? 0 : 1);
