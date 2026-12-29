<?php

namespace App\Modules\HmiStation\Support;

/**
 * HMI 远程口客户端（TCP 8899，通道 B/C）。
 *
 * 为什么是短连接而不是常驻连接：
 *   需求书写的是"每机最多 1 条连接、空闲 900 s 断"，但那是常驻进程的思路。
 *   值守台是"人点了按钮才需要"的场景，一次处置 1~2 秒就完，用完即断最省事：
 *   不会因为服务重启丢连接，不会积压无人管的会话，也不会撞上 HMI 的 3 会话上限。
 *   串行由上层锁保证（同一台机同时只允许一个请求），并发不由连接数决定。
 *
 * 协议只认三件事：换行分隔、一行一问一答、原文照抄不翻译。
 */
class RcClient
{
    /** 单行上限 512 B，回复可能多行（prot.log 最多 8 行），这里留足余量 */
    private const MAX_BYTES = 8192;

    private const MAX_LINES = 16;

    /**
     * 执行一条命令。
     *
     * @return array{ok:bool,stage:string,reply:string,ms:int,error:?string}
     *   stage: connect | auth | io | timeout | done
     */
    public static function run(string $host, int $port, string $token, string $line, float $timeout = 2.0): array
    {
        $started = microtime(true);
        $line = trim($line);

        if ($host === '' || $port <= 0) {
            return self::result(false, 'connect', '', $started, '未配置远程地址');
        }

        $fp = @fsockopen($host, $port, $errno, $errstr, 1.5);

        // W3-1：连接失败重连一次。只在 connect 阶段重试 —— 此时命令一个字都没发出去，
        // 重连是安全的；命令发出后的超时绝不能重试（那会让停机变两次）。
        if (!$fp) {
            usleep(200000);
            $fp = @fsockopen($host, $port, $errno, $errstr, 1.5);
        }

        if (!$fp) {
            return self::result(false, 'connect', '', $started, ($errstr ?: ('连接失败 errno=' . $errno)) . '（已重连 1 次）');
        }

        stream_set_timeout($fp, (int) max(1, floor($timeout)), (int) (($timeout - floor($timeout)) * 1e6));

        // 1) 登录
        fwrite($fp, 'TOK ' . $token . "\n");
        [$login, $timedOut] = self::readOnce($fp);

        if ($timedOut || $login === '') {
            fclose($fp);

            return self::result(false, 'auth', '', $started, '登录无响应（超时）');
        }

        if (!str_starts_with($login, 'OK login')) {
            fclose($fp);

            // 令牌错：按契约"配错即停"，绝不自动重试，只记录原文供人判断
            return self::result(false, 'auth', $login, $started, '令牌校验未通过');
        }

        // 2) 命令
        fwrite($fp, $line . "\n");
        [$reply, $timedOut] = self::readLines($fp);
        fclose($fp);

        if ($timedOut && $reply === '') {
            return self::result(false, 'timeout', '', $started, '命令超时未回');
        }

        $ok = str_starts_with($reply, 'OK');

        return self::result($ok, 'done', $reply, $started, $ok ? null : 'HMI 返回非 OK');
    }

    /** 只读一眼能不能登进去（不执行命令） */
    public static function probe(string $host, int $port, string $token, float $timeout = 2.0): array
    {
        return self::run($host, $port, $token, 'GET safety', $timeout);
    }

    private static function result(bool $ok, string $stage, string $reply, float $started, ?string $error): array
    {
        return [
            'ok' => $ok,
            'stage' => $stage,
            'reply' => $reply,
            'ms' => (int) round((microtime(true) - $started) * 1000),
            'error' => $error,
        ];
    }

    /** 读一行，返回 [行, 是否超时] */
    private static function readOnce($fp): array
    {
        $line = fgets($fp, 1024);
        $meta = stream_get_meta_data($fp);
        $timedOut = (bool) ($meta['timed_out'] ?? false) || $line === false;

        return [rtrim((string) $line, "\r\n"), $timedOut];
    }

    /**
     * 读到没有更多行（或超时 / 到上限）。
     * HMI 是一问一答，但 prot.log 这类会连回多行，所以读到自己安静下来为止。
     */
    private static function readLines($fp): array
    {
        $lines = [];
        $bytes = 0;
        $timedOut = false;

        while (count($lines) < self::MAX_LINES) {
            $line = fgets($fp, 1024);
            $meta = stream_get_meta_data($fp);

            if ($line === false || $line === '') {
                $timedOut = (bool) ($meta['timed_out'] ?? false);
                break;
            }

            $lines[] = rtrim($line, "\r\n");
            $bytes += strlen($line);

            if ($bytes >= self::MAX_BYTES || !empty($meta['eof'])) {
                break;
            }
        }

        // 单行回复很常见；多行原样用换行拼接，页面按 pre 展示
        return [implode("\n", $lines), $timedOut];
    }
}
