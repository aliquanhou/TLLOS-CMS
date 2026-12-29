<?php

namespace App\Modules\HmiStation\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * 设置快照（通道 C）。
 *
 * 用途只有一个：现场说"参数被人动过"，能查出什么时候、哪一项从什么变成了什么。
 * 所以每次拉到的东西必须原样存全文，再另存一份指纹用于"没变就不写新版本"。
 */
class SnapshotService
{
    /** 允许拉的快照类型，多一个都不给 */
    public const KEYS = [
        'cd83' => '落盘设置（含 nouse.*）',
        'nd.cfg' => '选针器规模',
        'nd.actpat' => '花型表规模与迁移痕迹',
        'jcq' => '参数全表（体量大）',
    ];

    /**
     * 拉一次并落库。
     *
     * @return array{ok:bool,saved:bool,stage:string,reply:string,error:?string,hash:?string,lines:int}
     */
    public static function pull(object $device, string $snapKey): array
    {
        if (!isset(self::KEYS[$snapKey])) {
            return ['ok' => false, 'saved' => false, 'stage' => 'deny', 'reply' => '', 'error' => '不支持的快照类型', 'hash' => null, 'lines' => 0];
        }

        if (empty($device->rc_host) || empty($device->rc_port)) {
            return ['ok' => false, 'saved' => false, 'stage' => 'connect', 'reply' => '', 'error' => '未配置远程地址', 'hash' => null, 'lines' => 0];
        }

        try {
            $token = $device->rc_token_enc ? Crypt::decryptString($device->rc_token_enc) : '';
        } catch (\Throwable $e) {
            return ['ok' => false, 'saved' => false, 'stage' => 'auth', 'reply' => '', 'error' => '远程令牌无法解密', 'hash' => null, 'lines' => 0];
        }

        if ($token === '') {
            return ['ok' => false, 'saved' => false, 'stage' => 'auth', 'reply' => '', 'error' => '未设置远程令牌', 'hash' => null, 'lines' => 0];
        }

        $r = RcClient::run((string) $device->rc_host, (int) $device->rc_port, $token, 'GET ' . $snapKey, 3.0);

        if (!$r['ok'] || $r['reply'] === '') {
            return [
                'ok' => false, 'saved' => false, 'stage' => $r['stage'],
                'reply' => $r['reply'], 'error' => $r['error'], 'hash' => null, 'lines' => 0,
            ];
        }

        $body = $r['reply'];
        $hash = sha1($body);

        $last = DB::table('hmi_snapshots')
            ->where('device_id', $device->id)
            ->where('snap_key', $snapKey)
            ->orderByDesc('taken_at')
            ->first();

        if ($last && $last->body_hash === $hash) {
            return [
                'ok' => true, 'saved' => false, 'stage' => 'unchanged',
                'reply' => $body, 'error' => null, 'hash' => $hash, 'lines' => self::countKeys($body),
            ];
        }

        DB::table('hmi_snapshots')->insert([
            'device_id' => $device->id,
            'snap_key' => $snapKey,
            'body' => $body,
            'body_hash' => $hash,
            'taken_at' => now(),
        ]);

        return [
            'ok' => true, 'saved' => true, 'stage' => 'saved',
            'reply' => $body, 'error' => null, 'hash' => $hash, 'lines' => self::countKeys($body),
        ];
    }

    /**
     * 把 HMI 回的正文解析成键值表。
     *
     * HMI 的格式没有契约文档，所以这里按"能认就认"：
     *   - 首行若是 OK/ERR 开头的应答头，跳过（那不是参数）
     *   - 每行按第一个 = 切；没有 = 就按第一个空白切
     *   - 键必须像标识符（字母数字下划线点），否则整行忽略
     */
    public static function parse(string $body): array
    {
        $map = [];
        $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];

        foreach ($lines as $i => $raw) {
            $line = trim($raw);
            if ($line === '') {
                continue;
            }

            if ($i === 0 && preg_match('/^(OK|ERR)\b/', $line)) {
                continue;
            }

            if (str_contains($line, '=')) {
                [$k, $v] = explode('=', $line, 2);
            } elseif (preg_match('/^(\S+)\s+(.*)$/', $line, $m)) {
                [, $k, $v] = $m;
            } else {
                continue;
            }

            $k = trim($k);
            if (!preg_match('/^[A-Za-z0-9_.\-\[\]]+$/', $k)) {
                continue;
            }

            $map[$k] = trim($v);
        }

        return $map;
    }

    /** 两次快照的差异：只回变化行 */
    public static function diff(string $oldBody, string $newBody): array
    {
        $a = self::parse($oldBody);
        $b = self::parse($newBody);

        $rows = [];
        foreach ($b as $k => $v) {
            $before = $a[$k] ?? null;
            if ($before !== $v) {
                $rows[] = ['key' => $k, 'old' => $before, 'new' => $v, 'kind' => $before === null ? 'added' : 'changed'];
            }
        }
        foreach ($a as $k => $v) {
            if (!array_key_exists($k, $b)) {
                $rows[] = ['key' => $k, 'old' => $v, 'new' => null, 'kind' => 'removed'];
            }
        }

        return $rows;
    }

    private static function countKeys(string $body): int
    {
        return count(self::parse($body));
    }
}
