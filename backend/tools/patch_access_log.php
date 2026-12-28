<?php
// 平台层统一访问日志：每次请求一行 JSON，含 401/403 等鉴权失败，不记令牌明文
$f = '/var/www/tllos/_saas/platform/src/Api.php';
$s = file_get_contents($f);
if (str_contains($s, 'flushAccess')) { echo "已打过补丁，跳过\n"; exit(0); }

$edits = [];

// 1) 属性
$edits[] = [
"    private static ?array \$auth = null;",
"    private static ?array \$auth = null;\n\n    /** 请求级访问日志（含鉴权失败），shutdown 时落一行 JSON */\n    private static array \$access = [];",
];

// 2) handle() 入口登记
$edits[] = [
"    public static function handle(string \$path, string \$method): void\n    {\n        header('Content-Type: application/json; charset=utf-8');",
"    public static function handle(string \$path, string \$method): void\n    {\n        \$t0 = microtime(true);\n        self::\$access = [\n            'ts' => date('c'),\n            'ip' => \$_SERVER['REMOTE_ADDR'] ?? '',\n            'ua' => mb_substr((string) (\$_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120),\n            'method' => strtoupper(\$method),\n            'path' => \$path,\n            'token' => null,\n            'uid' => null,\n            'status' => 200,\n            'ms' => 0,\n            'note' => null,\n        ];\n        register_shutdown_function(static function () use (\$t0): void {\n            self::\$access['ms'] = (int) round((microtime(true) - \$t0) * 1000);\n            self::\$access['status'] = http_response_code() ?: 200;\n            @file_put_contents(\n                dirname(__DIR__) . '/logs/access.log',\n                json_encode(self::\$access, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . \"\\n\",\n                FILE_APPEND | LOCK_EX\n            );\n        });\n\n        header('Content-Type: application/json; charset=utf-8');",
];

// 3) 鉴权成功记 token id / uid（不记明文）
$edits[] = [
"            Db::run('UPDATE platform_api_tokens SET last_used_at = NOW() WHERE id = ?', [(int) \$row['id']]);",
"            self::\$access['token'] = (int) \$row['id'];\n            self::\$access['uid'] = (int) \$row['user_id'];\n            Db::run('UPDATE platform_api_tokens SET last_used_at = NOW() WHERE id = ?', [(int) \$row['id']]);",
];

// 4) 任何 fail() 都带上原因码
$edits[] = [
"    private static function fail(string \$message, string \$code = 'error', int \$status = 400): void\n    {\n        http_response_code(\$status);",
"    private static function fail(string \$message, string \$code = 'error', int \$status = 400): void\n    {\n        if (self::\$access) {\n            self::\$access['note'] = \$code;\n        }\n        http_response_code(\$status);",
];

foreach ($edits as $i => [$old, $new]) {
    $n = substr_count($s, $old);
    if ($n !== 1) { fwrite(STDERR, "第 " . ($i + 1) . " 处锚点命中 {$n} 次，已中止（未写入）\n"); exit(1); }
    $s = str_replace($old, $new, $s);
}
file_put_contents($f, $s);
echo "补丁已写入 4 处\n";
