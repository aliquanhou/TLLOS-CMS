<?php

namespace App\Modules\HmiStation\Support;

/**
 * 通信配置与自检口径（W6）。
 *
 * 值守台要回答客户一句话：**「我这台机器和你们的站，到底通了没有？」**
 * 通不通是两条通道分别的事，不能合并成一个"在线"：
 *   - A 上报：机器 → 站点。判据是"站点最近一次收到这台机的成功上报"（150 秒内算在线）
 *   - B 处置：站点 → 机器 8899。判据是真连一次、拿到 HMI 回的原文
 * 两条都通才算"双方通信成功"；只有一条通，要明确告诉人还差哪条、下一步做什么。
 *
 * 这里只放纯判定与文案，不碰框架、不连库，方便单测和复用。
 */
final class CommCheck
{
    /** A 通道新鲜度：这么久之内收到过成功上报，就算通 */
    public const WINDOW_SECONDS = 150;

    /** 站点上报入口的固定路径（契约，不许各租户自己改） */
    public const PUSH_PATH = '/api/v1/hmi/push';

    /** 上报地址：站点基址 + 固定路径 */
    public static function pushUrl(string $baseUrl): string
    {
        return rtrim($baseUrl, '/') . self::PUSH_PATH;
    }

    /**
     * 距今多少秒。
     *
     * 不用 Carbon 的 diffInSeconds：不同主版本对正负号的定义不一样（Carbon 3 起带符号），
     * 一旦符号反了，"两小时前的上报"会被算成未来，A 通道永远显示已通 —— 这种错最坑人。
     */
    public static function ageSeconds(?string $at): ?int
    {
        if ($at === null || $at === '') {
            return null;
        }
        $ts = strtotime($at);
        if ($ts === false) {
            return null;
        }

        return max(0, time() - $ts);
    }

    /**
     * A 通道判定。
     *
     * @param int|null $ageSeconds   最近一次成功上报距今多少秒（null=从未收到）
     * @param string|null $lastAt    最近一次成功上报的时间原文（给人看）
     * @return array{ok:bool,label:string,detail:string,class:string}
     */
    public static function aState(?int $ageSeconds, ?string $lastAt = null): array
    {
        if ($ageSeconds === null) {
            return [
                'ok' => false,
                'label' => 'A 通道未通',
                'detail' => '还没有收到过这台机的上报。',
                'class' => 'bad',
            ];
        }

        if ($ageSeconds <= self::WINDOW_SECONDS) {
            return [
                'ok' => true,
                'label' => 'A 通道已通',
                'detail' => '最近一次上报在 ' . $ageSeconds . ' 秒前（' . ($lastAt ?: '—') . '）。',
                'class' => 'ok',
            ];
        }

        return [
            'ok' => false,
            'label' => 'A 通道已断',
            'detail' => '最近一次上报在 ' . self::humanAgo($ageSeconds) . '前（' . ($lastAt ?: '—') . '），超过 '
                . self::WINDOW_SECONDS . ' 秒没心跳就算离线。',
            'class' => 'warn',
        ];
    }

    /**
     * B 通道判定（吃 RcClient 的返回）。
     *
     * @param array{ok:bool,stage:string,reply:string,ms:int,error:?string}|null $probe
     * @return array{ok:bool,label:string,detail:string,class:string,reply:string,stage:string,ms:int}
     */
    public static function bState(?array $probe, bool $configured): array
    {
        if (!$configured) {
            return [
                'ok' => false,
                'label' => 'B 通道未配',
                'detail' => '这台机还没填远程地址或令牌，站点连不过去。',
                'class' => 'bad',
                'reply' => '',
                'stage' => 'unconfigured',
                'ms' => 0,
            ];
        }

        if ($probe === null) {
            return [
                'ok' => false,
                'label' => 'B 通道未测',
                'detail' => '还没点过自检。',
                'class' => 'warn',
                'reply' => '',
                'stage' => 'idle',
                'ms' => 0,
            ];
        }

        $reply = (string) ($probe['reply'] ?? '');
        $stage = (string) ($probe['stage'] ?? '');
        $ms = (int) ($probe['ms'] ?? 0);

        if (!empty($probe['ok'])) {
            return [
                'ok' => true,
                'label' => 'B 通道已通',
                'detail' => '8899 登录并回了一条只读查询，' . $ms . ' ms。',
                'class' => 'ok',
                'reply' => $reply,
                'stage' => $stage,
                'ms' => $ms,
            ];
        }

        $why = match ($stage) {
            'connect' => '连不上 8899：地址、端口或网络不通（也可能是 HMI 侧没开 rc.on）。',
            'auth' => '连上了但令牌被拒：站点存的令牌和 HMI 侧 rc.tok 不一致。',
            'timeout' => '登录成功后命令超时：HMI 在忙，或 8899 被别的会话占着。',
            default => 'HMI 回的原文不是 OK，按原文判断。',
        };

        return [
            'ok' => false,
            'label' => 'B 通道不通',
            'detail' => $why . ($probe['error'] ?? '' ? '（' . $probe['error'] . '）' : ''),
            'class' => 'bad',
            'reply' => $reply,
            'stage' => $stage,
            'ms' => $ms,
        ];
    }

    /**
     * 总结论：怎么修，取决于哪条不通。
     *
     * @param array{ok:bool,label:string,detail:string} $a
     * @param array{ok:bool,label:string,detail:string,stage?:string} $b
     * @return array{state:string,ok:bool,title:string,hint:string,class:string}
     */
    public static function verdict(array $a, array $b): array
    {
        $aOk = !empty($a['ok']);
        $bOk = !empty($b['ok']);
        $bConfigured = ($b['stage'] ?? '') !== 'unconfigured';

        if ($aOk && $bOk) {
            return [
                'state' => 'ok',
                'ok' => true,
                'title' => '双方通信成功',
                'hint' => 'A 上报与 B 处置都通了。这台机的报警、心跳会自己进来，处置按钮也能直接下发。',
                'class' => 'ok',
            ];
        }

        if ($aOk && !$bConfigured) {
            return [
                'state' => 'a_only',
                'ok' => false,
                'title' => 'A 已通，B 还没配',
                'hint' => '机器已经在往站点上报了。还差第二步：填 HMI 地址、8899 端口和远程令牌，再点自检。',
                'class' => 'warn',
            ];
        }

        if ($aOk && !$bOk) {
            return [
                'state' => 'b_broken',
                'ok' => false,
                'title' => 'A 已通，B 不通',
                'hint' => '上报没问题，处置通道没打通。对照第三步的报错改：连不上先查地址端口和 rc.on，令牌被拒就重填两边的令牌。',
                'class' => 'warn',
            ];
        }

        if (!$aOk && $bOk) {
            return [
                'state' => 'a_silent',
                'ok' => false,
                'title' => 'B 已通，A 没上来',
                'hint' => '站点能连到 HMI，但没收到这台机的上报。到现场 HMI 上按第一步逐条执行 CMD push.*，再看这里是否变绿。',
                'class' => 'warn',
            ];
        }

        return [
            'state' => 'none',
            'ok' => false,
            'title' => '两条通道都还没通',
            'hint' => '先做第一步把机器指到站点（push.url / push.key / push.dev / push.on），通了再做第二步配 8899。',
            'class' => 'bad',
        ];
    }

    /**
     * 现场要照着敲的命令清单。分三段，和页面三步一一对应。
     *
     * 明文 key / 令牌只在刚生成那一次拿得到，其余时候用占位符提醒人回查。
     *
     * @return array<int,array{key:string,title:string,note:string,lines:array<int,array{label:string,text:string}>}>
     */
    public static function commands(
        string $machine,
        string $pushUrl,
        ?string $keyPlain = null,
        ?string $tokenPlain = null
    ): array {
        $key = $keyPlain ?: '<这台机的上报 key>';
        $tok = $tokenPlain ?: '<这台机的远程令牌>';

        return [
            [
                'key' => 'a',
                'title' => '第一步 · 让机器往站点上报（A 通道）',
                'note' => '在 HMI 的命令行逐条执行，一条一条敲，执行完 push.on 之后心跳就会进来。',
                'lines' => [
                    ['label' => '上报地址', 'text' => 'CMD push.url 1 ' . $pushUrl],
                    ['label' => '上报 key', 'text' => 'CMD push.key 1 ' . $key],
                    ['label' => '机器号', 'text' => 'CMD push.dev 1 ' . $machine],
                    ['label' => '开启上报', 'text' => 'CMD push.on 1'],
                    ['label' => '回读确认', 'text' => 'CMD push.st'],
                ],
            ],
            [
                'key' => 'b',
                'title' => '第二步 · 让站点能连到机器（B 通道）',
                'note' => '令牌两边必须是同一个值：站点这里填什么，HMI 那边就 rc.tok 什么。站点出口 IP 也要在 HMI 侧放行。',
                'lines' => [
                    ['label' => '开启远程口', 'text' => 'CMD rc.on 1'],
                    ['label' => '远程令牌', 'text' => 'CMD rc.tok 1 ' . $tok],
                    ['label' => '放行站点出口', 'text' => 'CMD rc.allow <站点出口IP> 1'],
                    ['label' => '回读确认', 'text' => 'CMD rc.st'],
                ],
            ],
        ];
    }

    /** 秒数说成人话 */
    public static function humanAgo(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' 秒';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60) . ' 分钟';
        }
        if ($seconds < 86400) {
            return intdiv($seconds, 3600) . ' 小时';
        }

        return intdiv($seconds, 86400) . ' 天';
    }
}
