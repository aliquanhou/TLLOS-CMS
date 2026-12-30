<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\SystemConfig\Services\MailDnsService;
use App\Modules\SystemConfig\Services\MailSettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * 后台「邮件配置」
 *
 * 用途：让站长在后台直接填 SMTP 账号，保存即生效，不用改 .env、不用重启服务。
 * 三个动作：查看当前配置 / 保存 / 发一封测试邮件。
 */
class MailConfigController extends BaseController
{
    private MailSettingService $service;
    private MailDnsService $dns;

    public function __construct(MailSettingService $service, MailDnsService $dns)
    {
        $this->service = $service;
        $this->dns = $dns;
    }

    /** 读取当前配置（授权码只回传"是否已填"，不泄露） */
    public function show()
    {
        $cfg = $this->service->get();
        $passwordSet = trim((string) ($cfg['password'] ?? '')) !== '';
        unset($cfg['password']);

        return $this->success([
            'config'       => $cfg,
            'password_set' => $passwordSet,
            'configured'   => $this->service->isConfigured(),
            'presets'      => [
                ['key' => 'exmail',  'name' => '腾讯企业邮',   'host' => 'smtp.exmail.qq.com',    'port' => 465, 'encryption' => 'ssl'],
                ['key' => 'aliyun',  'name' => '阿里企业邮',   'host' => 'smtp.qiye.aliyun.com',  'port' => 465, 'encryption' => 'ssl'],
                ['key' => 'netease', 'name' => '网易企业邮',   'host' => 'smtp.qiye.163.com',     'port' => 465, 'encryption' => 'ssl'],
                ['key' => 'qq',      'name' => 'QQ 邮箱',      'host' => 'smtp.qq.com',           'port' => 465, 'encryption' => 'ssl'],
                ['key' => '163',     'name' => '163 邮箱',     'host' => 'smtp.163.com',          'port' => 465, 'encryption' => 'ssl'],
            ],
        ]);
    }

    /**
     * 域名邮箱 DNS 体检
     *
     * 只看四条记录：MX / SPF / DKIM / DMARC。只读查询，不改任何东西。
     */
    public function dnsCheck(Request $request)
    {
        $domain = strtolower(trim((string) $request->input('domain', '')));

        if ($domain === '' && $this->service->get()['from_address']) {
            $domain = (string) substr(strrchr((string) $this->service->get()['from_address'], '@'), 1);
        }

        if (!preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/', $domain)) {
            return $this->error('域名格式不对，例如 tllos.com');
        }

        return $this->success($this->dns->check($domain));
    }

    /** 保存配置 */
    public function save(Request $request)
    {
        $request->validate([
            'enabled'      => 'nullable|in:0,1',
            'host'         => 'required|string|max:120',
            'port'         => 'required|integer|min:1|max:65535',
            'username'     => 'required|string|max:160',
            'password'     => 'nullable|string|max:200',
            'encryption'   => 'required|in:ssl,tls,none',
            'from_address' => 'required|email|max:160',
            'from_name'    => 'nullable|string|max:60',
            'send_pattern_on_paid' => 'nullable|in:0,1',
        ], [
            'host.required'         => '请填写 SMTP 服务器地址',
            'username.required'     => '请填写 SMTP 账号',
            'from_address.required' => '请填写发件邮箱',
            'from_address.email'    => '发件邮箱格式不正确',
        ]);

        $values = [
            'enabled'      => (string) $request->input('enabled', '1'),
            'host'         => trim((string) $request->input('host')),
            'port'         => (string) (int) $request->input('port'),
            'username'     => trim((string) $request->input('username')),
            'encryption'   => (string) $request->input('encryption'),
            'from_address' => trim((string) $request->input('from_address')),
            'from_name'    => trim((string) $request->input('from_name', '')),
            'send_pattern_on_paid' => (string) $request->input('send_pattern_on_paid', '1'),
        ];

        // 授权码留空 = 保持原值（后台不回显密码，避免编辑时被清空）
        if ($request->filled('password')) {
            $values['password'] = (string) $request->input('password');
        }

        $this->service->putMany($values);

        return $this->success([
            'configured' => $this->service->isConfigured(),
        ], '邮件配置已保存');
    }

    /** 发一封测试邮件 */
    public function test(Request $request)
    {
        $request->validate([
            'to' => 'required|email|max:160',
        ], [
            'to.required' => '请填写接收测试邮件的邮箱',
            'to.email'    => '收件邮箱格式不正确',
        ]);

        $applied = $this->service->apply();
        if (!$applied) {
            return $this->error('邮件配置还不完整（服务器/账号/授权码/发件邮箱），请先填完并保存');
        }

        $to = (string) $request->input('to');

        try {
            $body = "这是一封来自 TLLOS 花型库的测试邮件。\n\n"
                . "收到它说明后台邮件配置已生效，忘记密码验证码可以正常发送。\n\n"
                . "发送时间：" . now()->format('Y-m-d H:i:s') . "\n";

            Mail::raw($body, function ($message) use ($to) {
                $message->to($to)->subject('【TLLOS 花型库】邮件配置测试');
            });

            return $this->success(null, '测试邮件已发送到 ' . $to . '，请查收（没看到就翻一下垃圾箱）');
        } catch (\Throwable $e) {
            return $this->error('发送失败：' . $this->friendlyError($e->getMessage()));
        }
    }

    /** 把底层报错翻成人话，站长看得懂才有用 */
    private function friendlyError(string $raw): string
    {
        $msg = mb_substr($raw, 0, 200);
        $map = [
            'Failed to authenticate'             => '认证没通过：SMTP 账号或授权码不对。QQ/163 邮箱要填邮箱后台拿的"授权码"，不是登录密码；企业邮箱要填"客户端专用密码"',
            'Expected response code "235"'       => '认证没通过：SMTP 账号或授权码不对。QQ/163 邮箱要填邮箱后台拿的"授权码"，不是登录密码',
            '535'                                => '认证没通过：账号或授权码不对，也可能这个邮箱还没开启 SMTP 服务',
            'Username and Password not accepted' => '授权码不对。QQ/163 邮箱要用"授权码"，不是邮箱登录密码',
            'Authentication failed'              => '认证失败，检查 SMTP 账号和授权码',
            'Connection refused'                 => '连不上服务器，检查 SMTP 地址和端口（SSL 一般 465，TLS 一般 587）',
            'Connection timed out'               => '连接超时，服务器可能封了 465/587 端口，换个端口试试',
            'Expected response code 250'         => '服务器拒绝了这封邮件，可能发件邮箱与 SMTP 账号不一致，或发件域名没做 SPF',
            'certificate'                        => 'SSL 证书校验失败，试试把加密方式改成 TLS 或端口改 587',
            'getaddrinfo'                        => '域名解析失败，检查 SMTP 服务器地址有没有写错',
        ];

        foreach ($map as $needle => $hint) {
            if (stripos($msg, $needle) !== false) {
                return $hint . '（原始信息：' . $msg . '）';
            }
        }

        return $msg;
    }
}
