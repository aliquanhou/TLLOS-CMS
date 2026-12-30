<?php

namespace App\Modules\Payment\Support;

use Illuminate\Support\Facades\Crypt;

/**
 * 支付密钥封箱
 *
 * 数据库 config 里允许两种形态共存：
 *  - 明文（历史数据、手工 SQL 写入）
 *  - 封箱串 `enc:v1:<laravel cipher>`（后台页面保存时自动封）
 *
 * 读的地方一律先过 openConfig()，写的地方一律 seal()。
 * 解不开（换过 APP_KEY）时返回空串，绝不能把密文当密钥发出去。
 */
class SecretBox
{
    public const PREFIX = 'enc:v1:';

    public static function isSealed($value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    public static function seal($value)
    {
        if (!is_string($value) || $value === '' || self::isSealed($value)) {
            return $value;
        }
        try {
            return self::PREFIX . Crypt::encryptString($value);
        } catch (\Throwable $e) {
            return $value;
        }
    }

    public static function open($value)
    {
        if (!self::isSealed($value)) {
            return $value;
        }
        try {
            return Crypt::decryptString(substr($value, strlen(self::PREFIX)));
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function openConfig($config): array
    {
        if (is_string($config)) {
            $config = json_decode($config, true);
        }
        if (!is_array($config)) {
            return [];
        }
        foreach ($config as $k => $v) {
            if (self::isSealed($v)) {
                $config[$k] = self::open($v);
            }
        }
        return $config;
    }
}
