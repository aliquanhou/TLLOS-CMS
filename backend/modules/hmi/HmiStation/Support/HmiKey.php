<?php

namespace App\Modules\HmiStation\Support;

/**
 * 上报 key 与令牌的生成、校验。
 *
 * 规矩只有一条：**库里不存明文**。
 *   - 上报 key：存 HMAC-SHA256(key, pepper)，校验时对来的 key 做同样运算后 hash_equals
 *   - 远程令牌：用 Laravel Crypt 加密存（对称，能取回来用），页面上永不回显
 *
 * pepper 取 APP_KEY。这样不需要额外配置项，也不会因为忘配而退化成裸 SHA256。
 */
class HmiKey
{
    public static function pepper(): string
    {
        return (string) config('app.key');
    }

    public static function hash(string $rawKey): string
    {
        return hash_hmac('sha256', $rawKey, self::pepper());
    }

    public static function verify(string $rawKey, ?string $storedHash): bool
    {
        if ($storedHash === null || $storedHash === '' || $rawKey === '') {
            return false;
        }

        return hash_equals($storedHash, self::hash($rawKey));
    }

    /** 新上报 key：hk_ + 32 hex，肉眼可辨、粘贴不易错 */
    public static function generate(): string
    {
        return 'hk_' . bin2hex(random_bytes(16));
    }

    /** 只给人看前 6 位，够确认「是哪一把」，不够还原 */
    public static function hint(string $rawKey): string
    {
        return substr($rawKey, 0, 6) . '…';
    }

    /** 远程处置令牌：HMI 侧 CMD rc.tok 用，长度 32，避免带连字符 */
    public static function generateToken(): string
    {
        return bin2hex(random_bytes(16));
    }
}
