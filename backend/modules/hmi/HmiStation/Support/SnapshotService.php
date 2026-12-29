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
     * 把 HMI 回的正文解析成键值表（只取 kv，供 diff 与页面用）。
     *
     * 详细格式判定与元信息见 parseFull()。
     */
    public static function parse(string $body): array
    {
        return self::parseFull($body)['kv'];
    }

    /**
     * 解析 HMI 应答并带上应答头信息。
     *
     * 现场实测（2026-12-30，三段原文见 hmi_snapshots）三种格式并存，
     * 统一按 "=" 切会把 cd83 整行切成 "OK cd83 420 machine" 这个假键，
     * 于是什么也读不到。按 obj 分流：
     *
     *   ① key=value     ：cd83 / jcq / state
     *        OK cd83 420 machine=福 nouse.cnt=3 ... sys.mno= ...
     *   ② 空格位置串    ：nd.cfg / jd.loop / nd.force
     *        OK nd.cfg groups 204 blades 12 slots 2448
     *   ③ 前缀+键值     ：nd.actpat
     *        OK nd.actpat n 204 b 12 cust 1 src 1 mig "-"
     *        OK nd.actpat g 9 st 0 cust 0 bits 0 bv 000000000000
     *
     * 规则：
     *   - 首词恒为 OK；出错是 ERR <码> "人话"，原文照显，不吞不猜
     *   - mig 带引号：mig "-" 表示无迁移，有迁移是 mig "144x8->204x12"
     *   - bv 是逐刀位 0/1 串、0 基，长度应等于 b（blades）
     *   - sys.mno= 这种空值是合法占位，不当格式错误
     *   - 规模以 nd.cfg 为准，不要拿 jcq 的 act.num 推（两处会不同步）
     *
     * @return array{status:string,obj:?string,code:?int,error:?string,format:?string,kv:array<string,string>,warnings:array<int,string>,raw:array<int,string>}
     */
    public static function parseFull(string $body): array
    {
        $out = [
            'status' => '?', 'obj' => null, 'code' => null, 'error' => null,
            'format' => null, 'kv' => [], 'warnings' => [], 'raw' => [],
        ];

        $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];
        $first = true;

        foreach ($lines as $raw) {
            $line = trim($raw);
            if ($line === '') {
                continue;
            }

            $rest = $line;

            // 应答头只出现在首行；ERR 一律记原文，不再试着抠参数
            if ($first) {
                $first = false;
                if (preg_match('/^(OK|ERR)\b\s*(.*)$/su', $line, $m)) {
                    $out['status'] = $m[1];
                    $rest = trim($m[2]);

                    if ($m[1] === 'ERR') {
                        $out['raw'][] = $line;
                        if (preg_match('/^(\d+)\s*"([^"]*)"/su', $rest, $me)) {
                            $out['code'] = (int) $me[1];
                            $out['error'] = $me[2];
                        } elseif (preg_match('/^(\d+)\s*(.*)$/su', $rest, $me)) {
                            $out['code'] = (int) $me[1];
                            $out['error'] = trim($me[2]);
                        } else {
                            $out['error'] = $rest;
                        }
                        $out['format'] = 'err';

                        return $out;
                    }

                    // OK 后面第一个词若形如标识符，就是 obj（cd83 / nd.cfg / nd.actpat）
                    if (preg_match('/^([A-Za-z][\w.\-]*)\s+(.*)$/su', $rest, $mo)) {
                        $out['obj'] = $mo[1];
                        $rest = trim($mo[2]);
                    } elseif (preg_match('/^([A-Za-z][\w.\-]*)$/su', $rest, $mo)) {
                        $out['obj'] = $mo[1];
                        $rest = '';
                    }

                    // obj 后面紧跟纯数字就是应答码（例：OK cd83 420 ...）
                    if ($rest !== '' && preg_match('/^(\d+)\s*(.*)$/su', $rest, $mc)) {
                        $out['code'] = (int) $mc[1];
                        $rest = trim($mc[2]);
                    }
                }
            } else {
                // 多行正文：每行可能重复带 obj 前缀，剥掉再解析
                if ($out['obj'] !== null) {
                    $rest = preg_replace('/^' . preg_quote($out['obj'], '/') . '\s+/u', '', $line);
                } else {
                    $rest = $line;
                }
            }

            if ($rest === '') {
                continue;
            }

            // ②③ 还是 ①？有 "标识符=" 就是 kv，否则按空格位置串成对读
            if (preg_match('/[A-Za-z_][\w.\-]*=/u', $rest)) {
                $out['format'] = $out['format'] ?? 'kv';
                if (preg_match_all('/([A-Za-z_][\w.\-]*)=("[^"]*"|\S*)/u', $rest, $mm, PREG_SET_ORDER)) {
                    foreach ($mm as $one) {
                        $out['kv'][$one[1]] = self::unquote($one[2]);
                    }
                }
            } else {
                $out['format'] = $out['format'] ?? 'pair';
                preg_match_all('/"[^"]*"|\S+/u', $rest, $mt);
                $tokens = array_map([self::class, 'unquote'], $mt[0] ?? []);

                for ($i = 0, $n = count($tokens); $i < $n; $i += 2) {
                    $k = $tokens[$i];
                    if (!preg_match('/^[A-Za-z][\w.\-]*$/u', $k)) {
                        continue;
                    }
                    $out['kv'][$k] = $tokens[$i + 1] ?? '';
                }
            }
        }

        // bv 是逐刀位串：长度必须等于 b（blades），不等就是报文/规模对不上
        if ($out['obj'] === 'nd.actpat' && isset($out['kv']['bv'])) {
            $blades = (int) ($out['kv']['b'] ?? 0);
            $len = strlen($out['kv']['bv']);
            if ($blades > 0 && $len !== $blades) {
                $out['warnings'][] = "bv 长度 {$len} 与 blades {$blades} 不一致";
            }
        }

        return $out;
    }

    /** 去掉一层 HTML 式双引号："-" → - ；"144x8->204x12" → 144x8->204x12 */
    private static function unquote(string $v): string
    {
        $v = trim($v);
        if (strlen($v) >= 2 && $v[0] === '"' && substr($v, -1) === '"') {
            return substr($v, 1, -1);
        }

        return $v;
    }

    /**
     * 机台规模：以 nd.cfg 为准。
     *
     * jcq 里的 act.num 是"当前动作针数"，与 nd.cfg 的 slots 本来就不是一回事，
     * 历史上出现过两处不同步把页面数字带偏，所以这里定一个唯一口径。
     *
     * @param array<string,array<string,string>> $byObj obj => kv
     * @return array{groups:?int,blades:?int,slots:?int,source:?string}
     */
    public static function size(array $byObj): array
    {
        $cfg = $byObj['nd.cfg'] ?? null;
        if (is_array($cfg)) {
            return [
                'groups' => isset($cfg['groups']) ? (int) $cfg['groups'] : null,
                'blades' => isset($cfg['blades']) ? (int) $cfg['blades'] : null,
                'slots' => isset($cfg['slots']) ? (int) $cfg['slots'] : null,
                'source' => 'nd.cfg',
            ];
        }

        // 没有 nd.cfg 时退回 nd.actpat 的 n / b，并标明来源，页面上要能看出是推断的
        $act = $byObj['nd.actpat'] ?? null;
        if (is_array($act)) {
            return [
                'groups' => isset($act['n']) ? (int) $act['n'] : null,
                'blades' => isset($act['b']) ? (int) $act['b'] : null,
                'slots' => null,
                'source' => 'nd.actpat',
            ];
        }

        return ['groups' => null, 'blades' => null, 'slots' => null, 'source' => null];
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
