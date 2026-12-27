<?php

declare(strict_types=1);

namespace Tllos;

/**
 * 事件回调（webhook）投递器。
 *
 * 设计取舍：
 * - emit 只落库不发送，保证业务主流程不被外部 HTTP 拖慢或拖挂；
 * - 真正投递由 bin/api-worker.php 在 cron 里跑，失败按退避重试，5 次后进 dead；
 * - 签名 X-TLLOS-Signature: t=<ts>,v1=<hmac_sha256(secret, ts.body)>，接收方可校验时效与真实性。
 */
class Webhook
{
    public const EVENTS = [
        'tenant.created' => '站点创建（进入开通队列）',
        'tenant.provisioned' => '站点开通完成',
        'tenant.failed' => '站点开通失败',
        'tenant.suspended' => '站点暂停',
        'tenant.resumed' => '站点恢复',
        'tenant.backup_done' => '站点备份完成',
        'tenant.deleted' => '站点删除',
        'tenant.domain_added' => '域名绑定完成',
        'tenant.domain_removed' => '域名解绑',
        'tenant.plan_changed' => '套餐变更',
        'invoice.paid' => '订阅续费记账',
    ];

    private const BACKOFF = [30, 120, 600, 3600, 21600];

    /** 落一条事件到所有订阅了它的回调地址，返回待投递条数 */
    public static function emit(string $event, array $payload, ?int $tenantId = null): int
    {
        try {
            $subs = Db::all('SELECT id, events FROM webhook_subscriptions WHERE status = "active"');
        } catch (\Throwable $e) {
            return 0;
        }
        $n = 0;
        $body = json_encode([
            'event' => $event,
            'occurred_at' => date('c'),
            'tenant_id' => $tenantId,
            'data' => $payload,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach ($subs as $s) {
            $list = array_filter(array_map('trim', explode(',', (string) $s['events'])));
            if (!in_array($event, $list, true) && !in_array('*', $list, true)) {
                continue;
            }
            Db::insert(
                'INSERT INTO webhook_deliveries (subscription_id, event, payload, status, attempts, next_retry_at, created_at)
                 VALUES (?,?,?,?,0,NOW(),NOW())',
                [(int) $s['id'], $event, $body, 'pending']
            );
            $n++;
        }
        return $n;
    }

    /** 投递到期的待发事件，返回 [成功数, 失败数] */
    public static function deliverDue(int $limit = 20): array
    {
        $rows = Db::all(
            'SELECT d.*, s.url, s.secret, s.id AS sid
             FROM webhook_deliveries d JOIN webhook_subscriptions s ON s.id = d.subscription_id
             WHERE d.status IN ("pending","retrying") AND d.next_retry_at <= NOW() AND s.status = "active"
             ORDER BY d.id ASC LIMIT ' . max(1, min(200, $limit))
        );
        $okN = 0;
        $failN = 0;
        foreach ($rows as $d) {
            [$code, $resp] = self::post((string) $d['url'], (string) $d['payload'], (string) $d['secret'], (string) $d['event'], (int) $d['id']);
            $success = $code >= 200 && $code < 300;
            $attempts = (int) $d['attempts'] + 1;

            if ($success) {
                Db::run('UPDATE webhook_deliveries SET status = "success", attempts = ?, response_code = ?, response_body = ?, delivered_at = NOW() WHERE id = ?', [
                    $attempts, $code, mb_substr($resp, 0, 500), (int) $d['id'],
                ]);
                Db::run('UPDATE webhook_subscriptions SET last_delivery_at = NOW(), failure_count = 0 WHERE id = ?', [(int) $d['sid']]);
                $okN++;
                continue;
            }

            $failN++;
            if ($attempts >= 5) {
                Db::run('UPDATE webhook_deliveries SET status = "dead", attempts = ?, response_code = ?, response_body = ? WHERE id = ?', [
                    $attempts, $code, mb_substr($resp, 0, 500), (int) $d['id'],
                ]);
                Db::run('UPDATE webhook_subscriptions SET failure_count = failure_count + 1 WHERE id = ?', [(int) $d['sid']]);
            } else {
                $delay = self::BACKOFF[min($attempts - 1, count(self::BACKOFF) - 1)];
                Db::run('UPDATE webhook_deliveries SET status = "retrying", attempts = ?, response_code = ?, response_body = ?, next_retry_at = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE id = ?', [
                    $attempts, $code, mb_substr($resp, 0, 500), $delay, (int) $d['id'],
                ]);
            }
        }
        return [$okN, $failN];
    }

    /** 立即投递一条（用于「发送测试事件」） */
    public static function sendNow(array $sub, string $event, array $payload): array
    {
        $body = json_encode([
            'event' => $event,
            'occurred_at' => date('c'),
            'tenant_id' => null,
            'data' => $payload,
            'test' => true,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        [$code, $resp] = self::post((string) $sub['url'], $body, (string) $sub['secret'], $event, 0);
        return ['code' => $code, 'ok' => $code >= 200 && $code < 300, 'response' => mb_substr($resp, 0, 500)];
    }

    public static function sign(string $secret, string $body, int $ts): string
    {
        return 't=' . $ts . ',v1=' . hash_hmac('sha256', $ts . '.' . $body, $secret);
    }

    /** @return array{0:int,1:string} [HTTP 状态码, 响应体片段] */
    private static function post(string $url, string $body, string $secret, string $event, int $deliveryId): array
    {
        $ts = time();
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'User-Agent: TLLOS-Webhook/1.0',
                'X-TLLOS-Event: ' . $event,
                'X-TLLOS-Delivery: ' . $deliveryId,
                'X-TLLOS-Signature: ' . self::sign($secret, $body, $ts),
            ],
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($resp === false) {
            return [0, 'curl error: ' . $err];
        }
        return [$code, (string) $resp];
    }
}
