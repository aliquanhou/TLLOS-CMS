<?php

declare(strict_types=1);

namespace Tllos;

/**
 * 统一网关：用平台令牌驱动整个生态，不必在租户站再单独领一套令牌。
 *
 * 入口：
 *   ANY /api/v1/gateway/shop/{tenant 站路径}   → 转发到 shop.tllos.com/api/v1/{路径}
 *   （平台自身端点本来就在 /api/v1 下，与网关同域同令牌，不需要再代理一层）
 *
 * 鉴权：平台令牌（platform_api_tokens）。转发时由服务端注入一个专用的租户站服务令牌，
 * 调用方拿不到它，也不需要知道它。
 *
 * 边界：
 *   - 只放行白名单首段，其余一律 403，避免变成任意 URL 转发器（SSRF）。
 *   - 拒绝含 .. 的路径。
 *   - 每次转发写一行审计日志，便于追谁在用 API 改了什么。
 */
class Gateway
{
    private const SHOP_HOST = 'shop.tllos.com';
    private const SHOP_ADDR = '127.0.0.1';

    /** 允许代理的首段（租户站 /api/v1 下的第一段） */
    private const ALLOW_FIRST = [
        'products', 'patterns', 'categories', 'orders', 'guest', 'cart', 'auth',
        'admin', 'merchant', 'pay', 'comments', 'articles', 'brands', 'coupons',
        'addresses', 'user', 'upload', 'config', 'search',
    ];

    /** 禁止代理的具体路径片段（含敏感操作） */
    private const DENY_CONTAINS = [
        'admin/users/impersonate',
        'admin/system/env',
    ];

    private static function tokenFile(): string
    {
        return dirname(__DIR__) . '/runtime/shop-service-token';
    }

    private static function serviceToken(): string
    {
        $f = self::tokenFile();
        $t = is_file($f) ? trim((string) file_get_contents($f)) : '';
        if ($t === '') {
            self::fail('网关未配置租户站服务令牌', 'gateway_not_configured', 503);
        }
        return $t;
    }

    public static function dispatch(string $rest, string $method): void
    {
        $rest = '/' . ltrim($rest, '/');
        if (str_contains($rest, '..')) {
            self::fail('非法路径', 'invalid_path', 400);
        }
        $segments = array_values(array_filter(explode('/', trim($rest, '/')), fn ($s) => $s !== ''));
        $target = $segments[0] ?? '';
        if ($target !== 'shop') {
            self::fail('未知的网关目标：' . $target . '（当前支持 shop）', 'unknown_target', 404);
        }

        $shopPath = '/' . implode('/', array_slice($segments, 1));
        $first = $segments[1] ?? '';
        if ($first === '' || !in_array($first, self::ALLOW_FIRST, true)) {
            self::fail('该路径不在网关白名单内：' . $shopPath, 'path_not_allowed', 403);
        }
        foreach (self::DENY_CONTAINS as $bad) {
            if (str_contains($shopPath, $bad)) {
                self::fail('该路径被禁止通过网关调用', 'path_denied', 403);
            }
        }

        $url = 'https://' . self::SHOP_HOST . '/api/v1' . $shopPath;
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        if ($qs !== '') {
            $url .= '?' . $qs;
        }

        // multipart 请求会被 PHP 解析并把 php://input 清空，必须用 $_POST + $_FILES 重新打包，
        // 否则上传的文件在网关这一层就丢了（上游只会报字段缺失）
        $ctype = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
        $isMultipart = stripos($ctype, 'multipart/form-data') === 0
            && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET';

        if ($isMultipart) {
            $body = $_POST;
            foreach ($_FILES as $k => $f) {
                if (is_array($f['name'])) {
                    foreach ($f['name'] as $i => $nm) {
                        if ((int) ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                            $body[$k . '[' . $i . ']'] = new \CURLFile($f['tmp_name'][$i], $f['type'][$i] ?: 'application/octet-stream', (string) $nm);
                        }
                    }
                } elseif ((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $body[$k] = new \CURLFile($f['tmp_name'], $f['type'] ?: 'application/octet-stream', (string) $f['name']);
                }
            }
        } else {
            $body = (string) file_get_contents('php://input');
        }
        $headers = [
            'Authorization: Bearer ' . self::serviceToken(),
            'Accept: ' . (($_SERVER['HTTP_ACCEPT'] ?? '') !== '' ? $_SERVER['HTTP_ACCEPT'] : 'application/json'),
            'X-Gateway: app.tllos.com',
        ];
        if (! $isMultipart && is_string($body) && $body !== '') {
            $headers[] = 'Content-Type: ' . ($ctype !== '' ? $ctype : 'application/json');
        }

        $respHeaders = [];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_RESOLVE => [self::SHOP_HOST . ':443:' . self::SHOP_ADDR],
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders) {
                $p = strpos($line, ':');
                if ($p !== false) {
                    $k = strtolower(trim(substr($line, 0, $p)));
                    $v = trim(substr($line, $p + 1));
                    $respHeaders[$k] = $v;
                }
                return strlen($line);
            },
        ]);
        if ((is_string($body) && $body !== '') || (is_array($body) && $body !== [])) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $out = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        self::audit($method, $url, $code, $err);

        if ($out === false || $code === 0) {
            self::fail('网关转发失败：' . ($err !== '' ? $err : '连接不上租户站'), 'gateway_upstream_error', 502);
        }

        http_response_code($code);
        header_remove('Content-Type');
        $upType = $respHeaders['content-type'] ?? 'application/json; charset=utf-8';
        header('Content-Type: ' . $upType);
        header('X-Gateway-Target: shop');
        header('Cache-Control: no-store');

        foreach (['content-disposition', 'content-length', 'etag', 'last-modified'] as $h) {
            if (isset($respHeaders[$h]) && $h !== 'content-length') {
                header($h . ': ' . $respHeaders[$h]);
            }
        }

        echo $out;
        exit;
    }

    private static function audit(string $method, string $url, int $code, string $err): void
    {
        try {
            $dir = dirname(__DIR__) . '/logs';
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $user = $_SERVER['HTTP_X_GATEWAY_USER'] ?? '';
            $ip = $_SERVER['REMOTE_ADDR'] ?? '-';
            $line = sprintf(
                "%s\t%s\t%s\t%s\t%s\t%s\t%s\n",
                date('Y-m-d H:i:s'),
                $ip,
                $method,
                $url,
                (string) $code,
                $err !== '' ? $err : '-',
                $user
            );
            @file_put_contents($dir . '/gateway.log', $line, FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            // 审计失败不影响业务
        }
    }

    private static function fail(string $msg, string $code, int $status): void
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
