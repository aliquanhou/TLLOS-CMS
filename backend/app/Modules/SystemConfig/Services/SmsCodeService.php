<?php

namespace App\Modules\SystemConfig\Services;

use Illuminate\Support\Facades\DB;

/**
 * 短信验证码服务：生成、限流、校验
 *
 * 规则（全部落库，不依赖缓存，重启不丢）：
 *   有效期 5 分钟；同一手机号同一场景 60 秒内不可重发；
 *   同一手机号每日最多 10 条；同一 IP 每日最多 20 条；
 *   单条验证码最多校验 5 次，超出作废。
 */
class SmsCodeService
{
    public const TTL          = 300;   // 验证码有效期（秒）
    public const COOLDOWN     = 60;    // 重发冷却（秒）
    public const MAX_PER_MOBILE_DAY = 10;
    public const MAX_PER_IP_DAY     = 20;
    public const MAX_ATTEMPTS = 5;

    protected SmsSender $sender;

    public function __construct(?SmsSender $sender = null)
    {
        $this->sender = $sender ?: new SmsSender();
    }

    /**
     * 发送验证码
     *
     * @return array{success:bool,message:string,code?:int,ttl?:int,cooldown?:int}
     */
    public function send(string $mobile, string $scene = 'reset', ?string $ip = null): array
    {
        if (!$this->sender->available()) {
            return ['success' => false, 'code' => 503, 'message' => '短信通道未开通，请联系客服人工核对'];
        }

        // 冷却
        $last = DB::table('sms_codes')
            ->where('mobile', $mobile)
            ->where('scene', $scene)
            ->orderByDesc('id')
            ->first();
        if ($last && now()->timestamp - strtotime((string) $last->created_at) < self::COOLDOWN) {
            $wait = self::COOLDOWN - (now()->timestamp - strtotime((string) $last->created_at));
            return ['success' => false, 'code' => 429, 'message' => '请求过于频繁，请 ' . max(1, $wait) . ' 秒后再试'];
        }

        // 日限额
        $today = now()->startOfDay();
        $mobileCount = DB::table('sms_codes')
            ->where('mobile', $mobile)
            ->where('created_at', '>=', $today)
            ->count();
        if ($mobileCount >= self::MAX_PER_MOBILE_DAY) {
            return ['success' => false, 'code' => 429, 'message' => '该手机号今日验证码次数已达上限，请明天再试'];
        }
        if ($ip) {
            $ipCount = DB::table('sms_codes')
                ->where('ip', $ip)
                ->where('created_at', '>=', $today)
                ->count();
            if ($ipCount >= self::MAX_PER_IP_DAY) {
                return ['success' => false, 'code' => 429, 'message' => '当前网络今日申请次数过多，请明天再试'];
            }
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $result = $this->sender->sendCode($mobile, $code, $scene);
        if (!$result['success']) {
            return ['success' => false, 'code' => 502, 'message' => $result['message']];
        }

        DB::table('sms_codes')->insert([
            'mobile'     => $mobile,
            'scene'      => $scene,
            'code_hash'  => hash('sha256', $code),
            'attempts'   => 0,
            'expires_at' => now()->addSeconds(self::TTL),
            'ip'         => $ip,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 顺手清理 1 天前的历史
        DB::table('sms_codes')->where('created_at', '<', now()->subDay())->delete();

        return ['success' => true, 'message' => '验证码已发送', 'ttl' => self::TTL, 'cooldown' => self::COOLDOWN];
    }

    /**
     * 校验验证码；通过后该码立即作废（一次性）
     */
    public function verify(string $mobile, string $code, string $scene = 'reset'): array
    {
        $row = DB::table('sms_codes')
            ->where('mobile', $mobile)
            ->where('scene', $scene)
            ->whereNull('used_at')
            ->orderByDesc('id')
            ->first();

        if (!$row) {
            return ['success' => false, 'message' => '请先获取验证码'];
        }
        if (strtotime((string) $row->expires_at) < now()->timestamp) {
            return ['success' => false, 'message' => '验证码已过期，请重新获取'];
        }
        if ((int) $row->attempts >= self::MAX_ATTEMPTS) {
            return ['success' => false, 'message' => '验证码错误次数过多，请重新获取'];
        }

        if (!hash_equals((string) $row->code_hash, hash('sha256', $code))) {
            DB::table('sms_codes')->where('id', $row->id)->update([
                'attempts'   => (int) $row->attempts + 1,
                'updated_at' => now(),
            ]);
            return ['success' => false, 'message' => '验证码不正确'];
        }

        DB::table('sms_codes')->where('id', $row->id)->update([
            'used_at'    => now(),
            'updated_at' => now(),
        ]);

        return ['success' => true, 'message' => '验证通过'];
    }
}
