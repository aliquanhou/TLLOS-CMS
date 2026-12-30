<?php

namespace App\Support\Updater;

/**
 * 版本闸门（纯函数，不碰文件系统、不碰数据库）
 *
 * 只回答三个问题：
 *   1) 这个版本号是不是正经版本号；
 *   2) 从 A 能不能升到 B（同版、降级、跨渠道都要拦）；
 *   3) 目标版本要求的 PHP 版本，当前环境够不够。
 *
 * 之所以单独拆出来：升级器最怕的不是「拷文件失败」，而是「拷成功了但版本判断错了」。
 * 这类逻辑必须能被单测直接打，不需要起 Laravel、不需要连库。
 */
final class VersionGate
{
    /** 渠道等级：stable 最保守，dev 最松 */
    public const CHANNEL_RANK = ['stable' => 0, 'beta' => 1, 'dev' => 2];

    public const CHANNELS = ['stable', 'beta', 'dev'];

    /** 去掉前缀 v / V 与首尾空白 */
    public static function normalize(string $version): string
    {
        $v = trim($version);
        if ($v !== '' && ($v[0] === 'v' || $v[0] === 'V')) {
            $v = substr($v, 1);
        }

        return $v;
    }

    /** 形如 1.2.0 / 1.2.0-beta.1 / 1.2.0+build7 */
    public static function isValid(string $version): bool
    {
        return (bool) preg_match('/^\d+\.\d+\.\d+(?:[-.+][0-9A-Za-z.\-]+)?$/', self::normalize($version));
    }

    /** a<b 返回 -1，相等 0，a>b 返回 1 */
    public static function compare(string $a, string $b): int
    {
        $x = self::pad(self::normalize($a));
        $y = self::pad(self::normalize($b));

        if (version_compare($x, $y, '<')) {
            return -1;
        }
        if (version_compare($x, $y, '>')) {
            return 1;
        }

        return 0;
    }

    /** 把 1.2 补成 1.2.0，否则 version_compare 会把 1.2 判成小于 1.2.0 */
    public static function pad(string $version): string
    {
        if (!preg_match('/^(\d+)(?:\.(\d+))?(?:\.(\d+))?(.*)$/', $version, $m)) {
            return $version;
        }

        $major = $m[1] ?? '0';
        $minor = ($m[2] ?? '') !== '' ? $m[2] : '0';
        $patch = ($m[3] ?? '') !== '' ? $m[3] : '0';
        $rest = $m[4] ?? '';

        return $major . '.' . $minor . '.' . $patch . $rest;
    }

    public static function isSame(string $a, string $b): bool
    {
        return self::compare($a, $b) === 0;
    }

    public static function isUpgrade(string $from, string $to): bool
    {
        if (self::normalize($from) === '' || self::normalize($to) === '') {
            return false;
        }

        return self::compare($to, $from) > 0;
    }

    public static function isDowngrade(string $from, string $to): bool
    {
        return self::compare($to, $from) < 0;
    }

    public static function channelRank(string $channel): int
    {
        return self::CHANNEL_RANK[strtolower(trim($channel))] ?? -1;
    }

    public static function isChannel(string $channel): bool
    {
        return in_array(strtolower(trim($channel)), self::CHANNELS, true);
    }

    /**
     * 渠道闸：本机 stable 只能装 stable；beta 可以装 stable 与 beta；dev 不拦。
     * 反过来（beta 机器装 stable）是允许的——回稳定线属于正常操作。
     */
    public static function channelAllowed(string $localChannel, string $remoteChannel): bool
    {
        $local = self::channelRank($localChannel);
        $remote = self::channelRank($remoteChannel);
        if ($local < 0 || $remote < 0) {
            return false;
        }

        return $remote <= $local;
    }

    /**
     * PHP 版本闸。接受 ">=8.2"、"8.2"、">=8.2.0"、"^8.2"。
     * 只支持 >= 与 = 两种语义，够用且不会假装自己懂 Composer 的完整约束语法。
     */
    public static function phpSatisfies(string $constraint, ?string $php = null): bool
    {
        $php = $php ?? PHP_VERSION;
        $need = trim($constraint);
        if ($need === '') {
            return true;
        }

        $op = '>=';
        if (str_starts_with($need, '>=')) {
            $need = substr($need, 2);
        } elseif (str_starts_with($need, '<=')) {
            $need = substr($need, 2);
            $op = '<=';
        } elseif (str_starts_with($need, '^')) {
            $need = substr($need, 1);
        } elseif (str_starts_with($need, '=')) {
            $need = substr($need, 1);
            $op = '=';
        } elseif (str_starts_with($need, '>')) {
            $need = substr($need, 1);
            $op = '>';
        } elseif (str_starts_with($need, '<')) {
            $need = substr($need, 1);
            $op = '<';
        }

        $need = trim($need);
        if (!preg_match('/^\d+(?:\.\d+){0,2}$/', $need)) {
            return false;
        }

        // 补齐成三段，避免 8.2 与 8.2.0 被当成不同
        $parts = explode('.', $need);
        while (count($parts) < 3) {
            $parts[] = '0';
        }
        $need = implode('.', $parts);

        return version_compare($php, $need, $op);
    }
}
