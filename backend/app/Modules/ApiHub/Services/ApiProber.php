<?php

namespace App\Modules\ApiHub\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * API 总成 · 探针
 *
 * 真的发一次 HTTP 请求去打自己的接口——不是静态判断，是真闭环：
 * 路由命中、中间件、鉴权、控制器、SQL、序列化，一条链上任何一环断了都能暴露。
 *
 * 安全约束：
 *   1. 默认只探 GET；写操作必须显式 allowWrite=true 才执行
 *   2. 风险等级 2（删除/清空/退款类）永不自动执行
 *   3. 每次只保留响应前 1200 字符，不落库敏感大报文
 */
class ApiProber
{
    protected string $baseUrl;

    public function __construct(?string $baseUrl = null)
    {
        $this->baseUrl = rtrim($baseUrl ?: (string) config('app.url'), '/');
        if ($this->baseUrl === '') {
            $this->baseUrl = 'http://127.0.0.1';
        }
    }

    /**
     * 探一条接口
     * @param  array|null $payload 写接口的请求体（从台账 payload 读或页面临时传入）
     * @return array{ok:bool,level:string,code:int|null,ms:int,message:string,body:string}
     */
    public function probe(object $endpoint, ?string $token = null, bool $allowWrite = false, ?array $payload = null, bool $confirm = false, array $headers = []): array
    {
        if ((int) $endpoint->risk >= 2 && !$confirm) {
            return ['ok' => false, 'level' => 'blocked', 'code' => null, 'ms' => 0, 'message' => '危险接口，需人工确认（confirm=true）后执行', 'body' => ''];
        }
        if ((int) $endpoint->is_write === 1 && !$allowWrite) {
            return ['ok' => false, 'level' => 'blocked', 'code' => null, 'ms' => 0, 'message' => '写操作，需人工确认后执行', 'body' => ''];
        }

        // 请求体：显式传入 > 台账里存的 > 空
        if ($payload === null) {
            $raw = trim((string) ($endpoint->payload ?? ''));
            if ($raw !== '') {
                $decoded = json_decode($raw, true);
                $payload = is_array($decoded) ? $decoded : null;
            }
        }

        // 路径参数：payload 里可用 "_path" 精确指定；否则 id 类给 1，其它给 test
        $pathMap = [];
        if (is_array($payload) && isset($payload['_path']) && is_array($payload['_path'])) {
            $pathMap = $payload['_path'];
            unset($payload['_path']);
        }

        $path = preg_replace_callback('/\{([^}]+)\}/', function ($m) use ($pathMap) {
            $name = $m[1];
            if (array_key_exists($name, $pathMap)) {
                return (string) $pathMap[$name];
            }
            if (preg_match('/id|page|limit|num|count/i', $name)) {
                return '1';
            }
            return 'test';
        }, $endpoint->uri);

        $url = $this->baseUrl . '/' . ltrim($path, '/');
        $start = microtime(true);

        try {
            $req = Http::timeout(20)->acceptJson();
            if ($token) {
                $req = $req->withToken($token);
            }
            if (!empty($headers)) {
                $req = $req->withHeaders($headers);
            }

            /** @var Response $res */
            $body_ = $payload ?? [];
            $res = match (strtoupper($endpoint->method)) {
                'GET'    => $req->get($url, $body_),
                'POST'   => $req->post($url, $body_),
                'PUT'    => $req->put($url, $body_),
                'PATCH'  => $req->patch($url, $body_),
                'DELETE' => $req->withBody(json_encode($body_), 'application/json')->delete($url),
                default  => $req->get($url, $body_),
            };

            $ms = (int) round((microtime(true) - $start) * 1000);
            $code = $res->status();
            $ctype = strtolower($res->header('Content-Type'));

            // 二进制响应（下载类接口）不落原文：只记大小与类型，避免污染台账与流水
            if (str_contains($ctype, 'octet-stream') || str_contains($ctype, 'image/')
                || str_contains($ctype, 'application/pdf') || str_contains($ctype, 'zip')
                || str_contains($ctype, 'text/csv') || str_contains($ctype, 'spreadsheet')) {
                $size = strlen((string) $res->body());
                $body = "[二进制响应 {$size} bytes · {$ctype}]";
            } else {
                $body = mb_substr((string) $res->body(), 0, 1200);
                if (!mb_check_encoding($body, 'UTF-8')) {
                    $body = '[非 UTF-8 响应 · ' . strlen($body) . ' bytes]';
                }
            }

            [$ok, $level] = $this->judge($code);
            $msg = $ok ? '通过' : $this->briefError($body, $code);

            return [
                'ok'    => $ok,
                'level' => $level,
                'code'  => $code,
                'ms'    => $ms,
                'message' => mb_substr($msg, 0, 480),
                'body'  => $body,
            ];
        } catch (\Throwable $e) {
            $ms = (int) round((microtime(true) - $start) * 1000);
            return [
                'ok' => false, 'level' => 'failed', 'code' => null, 'ms' => $ms,
                'message' => mb_substr('请求异常：' . $e->getMessage(), 0, 480), 'body' => '',
            ];
        }
    }

    /**
     * 批量并发探测（同一批请求并行发出，显著缩短整批耗时）
     *
     * 与 probe() 的差别只有一处：不再一条条串行等待，而是每 $concurrency 条一起发。
     * 判定口径、写库口径完全一致；耗时字段在并发下取「本块总耗时 ÷ 本块条数」的估算值。
     *
     * @param  iterable $endpoints 台账行（需含 id/method/uri/risk/is_write/payload）
     * @return array<int, array> [endpointId => result]
     */
    public function probeBatch(iterable $endpoints, ?string $token = null, bool $allowWrite = false, bool $confirm = false, array $headers = [], int $concurrency = 6): array
    {
        $concurrency = max(1, min(20, $concurrency));
        $out = [];
        $runnable = [];

        foreach ($endpoints as $ep) {
            if ((int) $ep->risk >= 2 && !$confirm) {
                $out[(int) $ep->id] = ['ok' => false, 'level' => 'blocked', 'code' => null, 'ms' => 0, 'message' => '危险接口，需人工确认（confirm=true）后执行', 'body' => ''];
                continue;
            }
            if ((int) $ep->is_write === 1 && !$allowWrite) {
                $out[(int) $ep->id] = ['ok' => false, 'level' => 'blocked', 'code' => null, 'ms' => 0, 'message' => '写操作，需人工确认后执行', 'body' => ''];
                continue;
            }
            $runnable[] = $ep;
        }

        foreach (array_chunk($runnable, $concurrency) as $chunk) {
            $prepared = [];
            foreach ($chunk as $ep) {
                $prepared[(string) $ep->id] = $this->prepare($ep);
            }

            $start = microtime(true);
            try {
                $responses = Http::pool(function (\Illuminate\Http\Client\Pool $pool) use ($prepared, $token, $headers) {
                    foreach ($prepared as $key => $p) {
                        $req = $pool->as($key)->timeout(20)->acceptJson();
                        if ($token) $req = $req->withToken($token);
                        if (!empty($headers)) $req = $req->withHeaders($headers);

                        switch (strtoupper($p['method'])) {
                            case 'POST':   $req->post($p['url'], $p['payload'] ?? []); break;
                            case 'PUT':    $req->put($p['url'], $p['payload'] ?? []); break;
                            case 'PATCH':  $req->patch($p['url'], $p['payload'] ?? []); break;
                            case 'DELETE': $req->withBody(json_encode($p['payload'] ?? []), 'application/json')->delete($p['url']); break;
                            default:       $req->get($p['url'], $p['payload'] ?? []); break;
                        }
                    }
                });
            } catch (\Throwable $e) {
                foreach ($chunk as $ep) {
                    $out[(int) $ep->id] = ['ok' => false, 'level' => 'failed', 'code' => null, 'ms' => 0, 'message' => mb_substr('并发请求异常：' . $e->getMessage(), 0, 480), 'body' => ''];
                }
                continue;
            }

            $elapsed = (int) round((microtime(true) - $start) * 1000);
            $avg = $chunk ? (int) round($elapsed / max(1, count($chunk))) : 0;

            foreach ($chunk as $ep) {
                $key = (string) $ep->id;
                $res = $responses[$key] ?? null;

                if ($res instanceof \Illuminate\Http\Client\Response) {
                    $out[(int) $ep->id] = $this->summarize($res, $avg);
                } else {
                    $msg = $res instanceof \Throwable ? $res->getMessage() : '无响应';
                    $out[(int) $ep->id] = ['ok' => false, 'level' => 'failed', 'code' => null, 'ms' => $avg, 'message' => mb_substr('请求异常：' . $msg, 0, 480), 'body' => ''];
                }
            }

            // 并发本身会把同一 IP 的请求堆到限流阈值上：被 429 的条目退避后串行补测一次，
            // 否则台账会被我们自己打出来的限流污染成「需人工」。
            $throttled = [];
            foreach ($chunk as $ep) {
                if (($out[(int) $ep->id]['level'] ?? '') === 'throttled') {
                    $throttled[] = $ep;
                }
            }
            if ($throttled) {
                usleep(1200000); // 先让限流窗口走一格
                foreach ($throttled as $ep) {
                    usleep(200000);
                    $out[(int) $ep->id] = $this->probe($ep, $token, $allowWrite, null, $confirm, $headers);
                }
            }

            usleep(120000); // 块间隔，避免连续打满
        }

        return $out;
    }

    /** 把台账行翻译成「URL + 请求体 + 方法」 */
    protected function prepare(object $endpoint): array
    {
        $payload = null;
        $raw = trim((string) ($endpoint->payload ?? ''));
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            $payload = is_array($decoded) ? $decoded : null;
        }

        $pathMap = [];
        if (is_array($payload) && isset($payload['_path']) && is_array($payload['_path'])) {
            $pathMap = $payload['_path'];
            unset($payload['_path']);
        }

        $path = preg_replace_callback('/\{([^}]+)\}/', function ($m) use ($pathMap) {
            $name = $m[1];
            if (array_key_exists($name, $pathMap)) {
                return (string) $pathMap[$name];
            }
            if (preg_match('/id|page|limit|num|count/i', $name)) {
                return '1';
            }
            return 'test';
        }, $endpoint->uri);

        return [
            'method'  => (string) $endpoint->method,
            'url'     => $this->baseUrl . '/' . ltrim($path, '/'),
            'payload' => $payload,
        ];
    }

    /** 把一条响应整理成 probe() 同构的结果数组 */
    protected function summarize(\Illuminate\Http\Client\Response $res, int $ms): array
    {
        $code = $res->status();
        $ctype = strtolower((string) $res->header('Content-Type'));

        if (str_contains($ctype, 'octet-stream') || str_contains($ctype, 'image/')
            || str_contains($ctype, 'application/pdf') || str_contains($ctype, 'zip')
            || str_contains($ctype, 'text/csv') || str_contains($ctype, 'spreadsheet')) {
            $body = "[二进制响应 " . strlen((string) $res->body()) . " bytes · {$ctype}]";
        } else {
            $body = mb_substr((string) $res->body(), 0, 1200);
            if (!mb_check_encoding($body, 'UTF-8')) {
                $body = '[非 UTF-8 响应 · ' . strlen($body) . ' bytes]';
            }
        }

        [$ok, $level] = $this->judge($code);

        return [
            'ok'      => $ok,
            'level'   => $level,
            'code'    => $code,
            'ms'      => $ms,
            'message' => mb_substr($ok ? '通过' : $this->briefError($body, $code), 0, 480),
            'body'    => $body,
        ];
    }

    /**
     * 销账口径：不是「非 2xx 就算挂」，而是分清谁的问题
     *   passed     路由/中间件/控制器/序列化整链通了
     *   need_data  通了但缺参数或缺记录（探针没有真实 id / 必填字段），人工确认
     *   need_auth  通了但探针身份不够（会员态 / 商户态 / 未登录）
     *   throttled  被限流打到，需退避后重试
     *   failed     5xx 或异常——这是真问题，必须修
     */
    protected function judge(int $code): array
    {
        if ($code >= 200 && $code < 400) {
            return [true, 'passed'];
        }
        if ($code === 401 || $code === 403) {
            return [false, 'need_auth'];
        }
        if ($code === 429) {
            return [false, 'throttled'];
        }
        if ($code === 400 || $code === 404 || $code === 405 || $code === 422) {
            return [false, 'need_data'];
        }
        return [false, 'failed'];
    }

    /** 把响应体压成一句人话 */
    protected function briefError(string $body, int $code): string
    {
        $json = json_decode($body, true);
        if (is_array($json)) {
            $msg = $json['message'] ?? ($json['error'] ?? '');
            if ($msg) {
                return 'HTTP ' . $code . ' · ' . $msg;
            }
        }
        $plain = trim(preg_replace('/\s+/', ' ', strip_tags($body)));
        return 'HTTP ' . $code . ' · ' . mb_substr($plain, 0, 160);
    }

    /** 把探测结果写进台账与执行流水 */
    public function record(int $endpointId, string $method, string $uri, array $result): void
    {
        $level = $result['level'] ?? null;
        if ($level === null) {
            // 兼容：未参与探测（写操作待确认 / 危险接口）
            $level = $result['ok'] ? 'passed' : (str_contains($result['message'], '禁止') || str_contains($result['message'], '需人工') ? 'blocked' : 'failed');
        }
        $status = match ($level) {
            'passed'    => 1,
            'failed'    => 2,
            default     => 3,  // need_data / need_auth / throttled / blocked 都要人工看一眼
        };

        DB::table('api_endpoints')->where('id', $endpointId)->update([
            'status'         => $status,
            'level'          => $level,
            'last_code'      => $result['code'],
            'last_ms'        => $result['ms'],
            'last_tested_at' => now(),
            'last_message'   => $result['message'],
            'updated_at'     => now(),
        ]);

        DB::table('api_test_runs')->insert([
            'endpoint_id' => $endpointId,
            'method'      => $method,
            'uri'         => $uri,
            'status_code' => $result['code'],
            'duration_ms' => $result['ms'],
            'ok'          => $result['ok'] ? 1 : 0,
            'message'     => $result['message'],
            'response'    => mb_check_encoding((string) ($result['body'] ?? ''), 'UTF-8') ? (string) ($result['body'] ?? '') : '[非文本响应，已省略]',
            'created_at'  => now(),
        ]);
    }
}
