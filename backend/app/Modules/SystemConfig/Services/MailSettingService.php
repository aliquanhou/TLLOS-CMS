<?php

namespace App\Modules\SystemConfig\Services;

use App\Modules\Payment\Support\SecretBox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 邮件（SMTP）配置读写。
 *
 * 配置存在 settings 表 group_name='mail'，不写 .env——
 * 后台改完立即生效，不用登服务器改文件、不用重启 php-fpm。
 */
class MailSettingService
{
    public const GROUP = 'mail';
    public const CACHE_KEY = 'settings:mail:v1';

    /** 配置项默认值 */
    public const DEFAULTS = [
        'enabled'      => '0',
        'host'         => '',
        'port'         => '465',
        'username'     => '',
        'password'     => '',
        'encryption'   => 'ssl',
        'from_address' => '',
        'from_name'    => 'TLLOS 花型库',
    ];

    public const TITLES = [
        'enabled'      => '启用邮件',
        'host'         => 'SMTP 服务器',
        'port'         => '端口',
        'username'     => 'SMTP 账号',
        'password'     => 'SMTP 授权码',
        'encryption'   => '加密方式',
        'from_address' => '发件邮箱',
        'from_name'    => '发件人名称',
    ];

    /** 读取全部邮件配置（带缓存） */
    public function get(): array
    {
        $data = Cache::remember(self::CACHE_KEY, 600, function () {
            $rows = DB::table('settings')
                ->where('group_name', self::GROUP)
                ->whereNull('deleted_at')
                ->pluck('value', 'name')
                ->toArray();

            return array_merge(self::DEFAULTS, array_map('strval', $rows));
        });

        // 授权码落库是封箱串，这里统一解箱（历史明文原样返回）
        $data['password'] = (string) SecretBox::open($data['password'] ?? '');

        return $data;
    }

    /** 配置是否完整可用 */
    public function isConfigured(?array $cfg = null): bool
    {
        $cfg = $cfg ?? $this->get();

        return (string) ($cfg['enabled'] ?? '0') === '1'
            && trim((string) ($cfg['host'] ?? '')) !== ''
            && trim((string) ($cfg['username'] ?? '')) !== ''
            && trim((string) ($cfg['password'] ?? '')) !== ''
            && trim((string) ($cfg['from_address'] ?? '')) !== '';
    }

    /** 写入一组配置（不存在则插入）；授权码封箱后再落库 */
    public function putMany(array $values): void
    {
        foreach ($values as $key => $value) {
            if ($key === 'password') {
                $value = SecretBox::seal((string) $value);
            }
            $exists = DB::table('settings')
                ->where('group_name', self::GROUP)
                ->where('name', $key)
                ->exists();

            if ($exists) {
                DB::table('settings')
                    ->where('group_name', self::GROUP)
                    ->where('name', $key)
                    ->update(['value' => (string) $value, 'updated_at' => now()]);
            } else {
                DB::table('settings')->insert([
                    'name'       => $key,
                    'title'      => self::TITLES[$key] ?? $key,
                    'value'      => (string) $value,
                    'group_name' => self::GROUP,
                    'type'       => $key === 'password' ? 'password' : 'input',
                    'remark'     => '',
                    'status'     => 1,
                    'sort'       => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * 把库里的配置应用到 Laravel 运行时 config
     *
     * 失败静默：邮件没配好也不该让整站请求挂掉。
     */
    public function apply(): bool
    {
        try {
            $cfg = $this->get();
            if (!$this->isConfigured($cfg)) {
                return false;
            }

            $encryption = (string) $cfg['encryption'];
            $scheme = in_array($encryption, ['ssl', 'tls'], true) ? $encryption : null;

            config([
                'mail.default'                 => 'smtp',
                'mail.mailers.smtp.transport'  => 'smtp',
                'mail.mailers.smtp.host'       => (string) $cfg['host'],
                'mail.mailers.smtp.port'       => (int) $cfg['port'],
                'mail.mailers.smtp.username'   => (string) $cfg['username'],
                'mail.mailers.smtp.password'   => (string) $cfg['password'],
                'mail.mailers.smtp.encryption' => $scheme,
                'mail.mailers.smtp.timeout'    => 15,
                'mail.from.address'            => (string) $cfg['from_address'],
                'mail.from.name'               => (string) ($cfg['from_name'] ?: 'TLLOS'),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('邮件配置应用失败: ' . $e->getMessage());
            return false;
        }
    }
}
