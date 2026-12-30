<?php

namespace App\Modules\SystemConfig\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * 短信网关发送器
 *
 * 配置来源：sms_configs 表，status=1 且 gateway 非空的第一条为当前生效通道。
 * 后台「系统设置 → 短信通道」保存即生效，不读 .env、不改服务器、不重启进程。
 *
 * 支持的 gateway：
 *   aliyun  —— 阿里云短信（dysmsapi 2017-05-25，RPC 签名）
 *   tencent —— 腾讯云短信（sms 2021-01-11，TC3-HMAC-SHA256 签名）
 *   yunpian —— 云片网（tpl_single_send）
 *   custom  —— 自定义 HTTP 网关（自己对接三方或自家短信中台）
 *
 * 字段约定：
 *   access_key    阿里云 AccessKeyId / 腾讯云 SecretId / 云片 apikey / 自定义网关 URL
 *   secret_key    阿里云 AccessKeySecret / 腾讯云 SecretKey / 自定义网关 Bearer Token
 *   sign_name     短信签名
 *   template_code 模板 ID
 *   name          腾讯云可在此填 SmsSdkAppId（纯数字），也可写进 extra.sdk_app_id
 *   extra         JSON：模板变量名 var、区域 region、自定义网关字段名等
 */
class SmsSender
{
    public const GATEWAYS = [
        'aliyun'  => '阿里云短信',
        'tencent' => '腾讯云短信',
        'yunpian' => '云片网',
        'custom'  => '自定义 HTTP 网关',
    ];

    /** 当前生效的通道配置 */
    public function activeConfig(): ?object
    {
        return DB::table('sms_configs')
            ->where('status', 1)
            ->whereNotNull('gateway')
            ->where('gateway', '<>', '')
            ->orderBy('id')
            ->first();
    }

    public function available(): bool
    {
        $cfg = $this->activeConfig();
        return $cfg && $cfg->access_key && $cfg->secret_key && $cfg->template_code;
    }

    /** 给前台/后台看的开通状态（不含敏感信息） */
    public function status(): array
    {
        $cfg = $this->activeConfig();
        if (!$cfg) {
            return ['enabled' => false, 'gateway' => null, 'gateway_name' => null, 'message' => '未配置短信通道'];
        }
        $missing = [];
        if (!$cfg->access_key)   $missing[] = 'AccessKey';
        if (strtolower((string) $cfg->gateway) !== 'custom' && !$cfg->secret_key) $missing[] = 'SecretKey';
        if (!$cfg->template_code) $missing[] = '模板 ID';
        if (!$cfg->sign_name && strtolower((string) $cfg->gateway) !== 'custom') $missing[] = '短信签名';

        return [
            'enabled'      => empty($missing),
            'gateway'      => $cfg->gateway,
            'gateway_name' => self::GATEWAYS[$cfg->gateway] ?? $cfg->gateway,
            'sign_name'    => $cfg->sign_name,
            'template'     => $cfg->template_code,
            'missing'      => $missing,
            'message'      => empty($missing) ? '短信通道已开通' : ('配置不完整，缺少：' . implode('、', $missing)),
        ];
    }

    /**
     * 发送一条验证码短信
     *
     * @return array{success:bool,message:string,raw?:string}
     */
    public function sendCode(string $mobile, string $code, string $scene = 'verify'): array
    {
        $cfg = $this->activeConfig();
        if (!$cfg) {
            return ['success' => false, 'message' => '短信通道未开通，请联系客服'];
        }

        $extra = $this->extra($cfg);
        $var   = $extra['var'] ?? 'code';

        $result = match (strtolower((string) $cfg->gateway)) {
            'aliyun'  => $this->sendAliyun($cfg, $mobile, $code, $var),
            'tencent' => $this->sendTencent($cfg, $mobile, $code, $extra),
            'yunpian' => $this->sendYunpian($cfg, $mobile, $code, $var),
            'custom'  => $this->sendCustom($cfg, $mobile, $code, $var, $extra),
            default   => ['success' => false, 'message' => '不支持的短信网关：' . $cfg->gateway],
        };

        $this->writeLog($mobile, $scene, (string) $cfg->gateway, (string) $cfg->template_code, $result);

        return $result;
    }

    /* ------------------------------------------------------------------ */
    /* 网关实现                                                            */
    /* ------------------------------------------------------------------ */

    /** 阿里云：RPC 风格 GET + HMAC-SHA1 签名 */
    protected function sendAliyun(object $cfg, string $mobile, string $code, string $var): array
    {
        if (!$cfg->access_key || !$cfg->secret_key) {
            return ['success' => false, 'message' => '阿里云短信缺少 AccessKey/Secret'];
        }
        if (!$cfg->sign_name || !$cfg->template_code) {
            return ['success' => false, 'message' => '阿里云短信缺少签名或模板 ID'];
        }

        $params = [
            'AccessKeyId'      => $cfg->access_key,
            'Action'           => 'SendSms',
            'Format'           => 'JSON',
            'PhoneNumbers'     => $mobile,
            'RegionId'         => 'cn-hangzhou',
            'SignName'         => $cfg->sign_name,
            'SignatureMethod'  => 'HMAC-SHA1',
            'SignatureNonce'   => bin2hex(random_bytes(16)),
            'SignatureVersion' => '1.0',
            'TemplateCode'     => $cfg->template_code,
            'TemplateParam'    => json_encode([$var => $code], JSON_UNESCAPED_UNICODE),
            'Timestamp'        => gmdate('Y-m-d\TH:i:s\Z'),
            'Version'          => '2017-05-25',
        ];
        ksort($params);

        $pairs = [];
        foreach ($params as $k => $v) {
            $pairs[] = $this->percentEncode((string) $k) . '=' . $this->percentEncode((string) $v);
        }
        $canonical    = implode('&', $pairs);
        $stringToSign = 'GET&' . $this->percentEncode('/') . '&' . $this->percentEncode($canonical);
        $signature    = base64_encode(hash_hmac('sha1', $stringToSign, $cfg->secret_key . '&', true));

        $url = 'https://dysmsapi.aliyuncs.com/?Signature=' . $this->percentEncode($signature) . '&' . $canonical;

        try {
            $resp = Http::timeout(10)->acceptJson()->get($url);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '阿里云短信请求异常：' . $e->getMessage()];
        }

        $body = (string) $resp->body();
        $json = json_decode($body, true) ?: [];
        $ok   = ($json['Code'] ?? '') === 'OK';

        return [
            'success' => $ok,
            'message' => $ok ? '发送成功' : ('阿里云返回：' . ($json['Message'] ?? ('HTTP ' . $resp->status()))),
            'raw'     => mb_substr($body, 0, 500),
        ];
    }

    /** 腾讯云：TC3-HMAC-SHA256 + SendSms(2021-01-11) */
    protected function sendTencent(object $cfg, string $mobile, string $code, array $extra): array
    {
        $secretId  = (string) $cfg->access_key;
        $secretKey = (string) $cfg->secret_key;
        $appId     = (string) ($extra['sdk_app_id'] ?? '');
        if ($appId === '' && preg_match('/^\d{6,}$/', (string) $cfg->name)) {
            $appId = (string) $cfg->name;
        }
        if ($secretId === '' || $secretKey === '') {
            return ['success' => false, 'message' => '腾讯云短信缺少 SecretId/SecretKey'];
        }
        if ($appId === '' || !preg_match('/^\d+$/', $appId)) {
            return ['success' => false, 'message' => '腾讯云短信缺少 SmsSdkAppId（应用 AppId，纯数字）'];
        }

        $host    = 'sms.tencentcloudapi.com';
        $service = 'sms';
        $action  = 'SendSms';
        $version = '2021-01-11';
        $region  = (string) ($extra['region'] ?? 'ap-guangzhou');

        $payload = json_encode([
            'PhoneNumberSet'   => ['+86' . $mobile],
            'SmsSdkAppId'      => $appId,
            'SignName'         => (string) $cfg->sign_name,
            'TemplateId'       => (string) $cfg->template_code,
            'TemplateParamSet' => [(string) $code],
        ], JSON_UNESCAPED_UNICODE);

        $timestamp = time();
        $date      = gmdate('Y-m-d', $timestamp);

        $canonicalRequest = "POST\n/\n\ncontent-type:application/json; charset=utf-8\nhost:{$host}\n\ncontent-type;host\n"
            . hash('sha256', (string) $payload);
        $credentialScope = $date . '/' . $service . '/tc3_request';
        $stringToSign    = "TC3-HMAC-SHA256\n{$timestamp}\n{$credentialScope}\n" . hash('sha256', $canonicalRequest);

        $kDate    = hash_hmac('sha256', $date, 'TC3' . $secretKey, true);
        $kService = hash_hmac('sha256', $service, $kDate, true);
        $kSigning = hash_hmac('sha256', 'tc3_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authorization = sprintf(
            'TC3-HMAC-SHA256 Credential=%s/%s, SignedHeaders=content-type;host, Signature=%s',
            $secretId,
            $credentialScope,
            $signature
        );

        try {
            $resp = Http::timeout(10)
                ->withHeaders([
                    'Authorization'  => $authorization,
                    'Content-Type'   => 'application/json; charset=utf-8',
                    'X-TC-Action'    => $action,
                    'X-TC-Version'   => $version,
                    'X-TC-Timestamp' => (string) $timestamp,
                    'X-TC-Region'    => $region,
                ])
                ->withBody((string) $payload, 'application/json; charset=utf-8')
                ->post('https://' . $host);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '腾讯云短信请求异常：' . $e->getMessage()];
        }

        $body = (string) $resp->body();
        $json = json_decode($body, true) ?: [];
        $status = $json['Response']['SendStatusSet'][0]['Code'] ?? null;
        $ok     = $status === 'Ok';

        return [
            'success' => $ok,
            'message' => $ok
                ? '发送成功'
                : ('腾讯云返回：' . ($json['Response']['Error']['Message'] ?? ($status ?: ('HTTP ' . $resp->status())))),
            'raw'     => mb_substr($body, 0, 500),
        ];
    }

    /** 云片网：tpl_single_send */
    protected function sendYunpian(object $cfg, string $mobile, string $code, string $var): array
    {
        if (!$cfg->access_key) {
            return ['success' => false, 'message' => '云片网缺少 apikey'];
        }

        try {
            $resp = Http::timeout(10)->asForm()->post('https://sms.yunpian.com/v2/sms/tpl_single_send.json', [
                'apikey'    => $cfg->access_key,
                'mobile'    => $mobile,
                'tpl_id'    => $cfg->template_code,
                'tpl_value' => rawurlencode('#' . $var . '#=' . $code),
            ]);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '云片网请求异常：' . $e->getMessage()];
        }

        $body = (string) $resp->body();
        $json = json_decode($body, true) ?: [];
        $ok   = (int) ($json['code'] ?? -1) === 0;

        return [
            'success' => $ok,
            'message' => $ok ? '发送成功' : ('云片网返回：' . ($json['msg'] ?? ('HTTP ' . $resp->status()))),
            'raw'     => mb_substr($body, 0, 500),
        ];
    }

    /** 自定义 HTTP 网关：自己或三方中台，约定 JSON 请求体 + 2xx/200 视为成功 */
    protected function sendCustom(object $cfg, string $mobile, string $code, string $var, array $extra): array
    {
        $url = trim((string) $cfg->access_key);
        if (!preg_match('#^https?://#i', $url)) {
            return ['success' => false, 'message' => '自定义网关需要把接口地址填在 AccessKey 里'];
        }

        $payload = [
            $extra['mobile_field'] ?? 'mobile'     => $mobile,
            $extra['code_field']   ?? 'code'       => $code,
            $extra['template_field'] ?? 'template' => (string) $cfg->template_code,
            'sign'                                 => (string) $cfg->sign_name,
            'var'                                  => $var,
        ];

        try {
            $req = Http::timeout(10)->acceptJson();
            if ((string) $cfg->secret_key !== '') {
                $req = $req->withToken((string) $cfg->secret_key);
            }
            $resp = $req->post($url, $payload);
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => '自定义网关请求异常：' . $e->getMessage()];
        }

        $body = (string) $resp->body();
        $json = json_decode($body, true);
        $ok   = $resp->successful();
        if (is_array($json)) {
            if (array_key_exists('code', $json) && (int) $json['code'] !== 0 && (int) $json['code'] !== 200) {
                $ok = false;
            }
            if (array_key_exists('success', $json)) {
                $ok = (bool) $json['success'];
            }
        }

        return [
            'success' => $ok,
            'message' => $ok ? '发送成功' : ('自定义网关返回：' . (is_array($json) ? ($json['message'] ?? $json['msg'] ?? ('HTTP ' . $resp->status())) : ('HTTP ' . $resp->status()))),
            'raw'     => mb_substr($body, 0, 500),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* 工具                                                                */
    /* ------------------------------------------------------------------ */

    /** 阿里云 RPC 签名要求的百分号编码（空格→%20，*→%2A，~→%7E） */
    protected function percentEncode(string $value): string
    {
        return str_replace('+', '%20', urlencode($value));
    }

    protected function extra(object $cfg): array
    {
        $raw = $cfg->extra ?? null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }
        if (is_array($raw)) {
            return $raw;
        }
        return [];
    }

    protected function writeLog(string $mobile, string $scene, string $gateway, string $template, array $result): void
    {
        try {
            DB::table('sms_logs')->insert([
                'mobile'        => $this->mask($mobile),
                'mobile_hash'   => substr(hash('sha256', $mobile), 0, 16),
                'scene'         => $scene,
                'gateway'       => $gateway,
                'template_code' => $template,
                'status'        => $result['success'] ? 'success' : 'fail',
                'message'       => mb_substr((string) ($result['message'] ?? ''), 0, 255),
                'response'      => mb_substr((string) ($result['raw'] ?? ''), 0, 2000),
                'ip'            => request()->ip(),
                'created_at'    => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('短信日志写入失败', ['error' => $e->getMessage()]);
        }
    }

    public function mask(string $mobile): string
    {
        $len = strlen($mobile);
        if ($len < 7) {
            return $mobile;
        }
        return substr($mobile, 0, 3) . str_repeat('*', $len - 7) . substr($mobile, -4);
    }
}
