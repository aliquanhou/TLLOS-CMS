<?php
/**
 * patch_api_errors.php —— 让 api/* 的 404 与 422 返回统一 JSON 壳（只改 bootstrap/app.php 两处）。
 * 幂等：已打过补丁会跳过；每处替换都断言命中次数，命中数不符立即中止且不写文件。
 */
$file = '/var/www/tllos/_saas/core/bootstrap/app.php';
$src = file_get_contents($file);
if ($src === false) {
    fwrite(STDERR, "读取失败: $file\n");
    exit(1);
}
$backup = $file . '.bak-' . date('YmdHis');
file_put_contents($backup, $src);

$changed = false;

// A. 未匹配的 api 路径：从「交给默认渲染（HTML）」改成 JSON 404
$aOld = <<<'TXT'
            if ($request->is('api/*') || $request->expectsJson()) {
                return null; // API 保持 JSON 契约
            }
TXT;
$aNew = <<<'TXT'
            if ($request->is('api/*') || $request->expectsJson()) {
                // 未匹配的接口必须给 JSON：默认的 HTML 404 会让 SDK / 调用方解析失败
                return response()->json(['code' => 404, 'message' => '接口不存在', 'data' => null], 404);
            }
TXT;

if (str_contains($src, $aNew)) {
    echo "A 已打过补丁，跳过\n";
} else {
    $n = substr_count($src, $aOld);
    if ($n !== 1) {
        fwrite(STDERR, "A 锚点命中 {$n} 次（应为 1），中止\n");
        exit(2);
    }
    $src = str_replace($aOld, $aNew, $src);
    $changed = true;
    echo "A 已替换：api 404 → JSON\n";
}

// B. 校验失败：Laravel 默认 {message,errors} 没有 code，补成统一壳（保留 message / errors 兼容前端）
$bAnchor = <<<'TXT'
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['code' => 401, 'message' => '未登录或登录已过期'], 401);
            }
        });
TXT;
$bNew = $bAnchor . <<<'TXT'


        // 校验失败统一成 {code,message,data,errors}：默认只有 {message,errors}，调用方拿不到 code
        $exceptions->render(function (\Illuminate\Validation\ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'code' => 422,
                    'message' => $e->getMessage(),
                    'data' => null,
                    'errors' => $e->errors(),
                ], 422);
            }
        });
TXT;

if (str_contains($src, '校验失败统一成')) {
    echo "B 已打过补丁，跳过\n";
} else {
    $n = substr_count($src, $bAnchor);
    if ($n !== 1) {
        fwrite(STDERR, "B 锚点命中 {$n} 次（应为 1），中止\n");
        exit(2);
    }
    $src = str_replace($bAnchor, $bNew, $src);
    $changed = true;
    echo "B 已插入：422 统一壳\n";
}

if ($changed) {
    file_put_contents($file, $src);
    echo "已写入，备份：{$backup}\n";
}
