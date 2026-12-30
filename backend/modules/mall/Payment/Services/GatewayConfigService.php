<?php

namespace App\Modules\Payment\Services;

use App\Modules\Payment\Support\SecretBox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * 金流通道配置服务
 *
 * 三件事：
 *  1) 把 pay_configs 里的通道按 GatewayRegistry 补齐（seed），后台永远有卡片可填；
 *  2) 读的时候给界面「脱敏视图」——密钥只回“是否已配置 + 尾 4 位”，绝不回明文；
 *  3) 写的时候把密钥封箱（SecretBox），并保证「留空 = 不修改」，防止误清空。
 */
class GatewayConfigService
{
    /** 补齐缺失通道。可重复执行，不覆盖已有配置。 */
    public function seed(): int
    {
        $added = 0;
        foreach (GatewayRegistry::all() as $code => $def) {
            $exists = DB::table('pay_configs')->where('code', $code)->exists();
            if ($exists) {
                continue;
            }
            $row = [
                'code' => $code,
                'name' => $def['name'],
                'config' => json_encode(GatewayRegistry::defaults($code), JSON_UNESCAPED_UNICODE),
                'sort' => $def['sort'] ?? 0,
                'status' => 0,
            ];
            if (Schema::hasColumn('pay_configs', 'created_at')) {
                $row['created_at'] = now();
                $row['updated_at'] = now();
            }
            DB::table('pay_configs')->insert($row);
            $added++;
        }
        return $added;
    }

    /** 明文配置（内部用：下单、回调、自检） */
    public function plain(string $code): array
    {
        $row = DB::table('pay_configs')->where('code', $code)->first();
        if (!$row) {
            return [];
        }
        return SecretBox::openConfig($row->config);
    }

    /** 是否填全了必填项 */
    public function isConfigured(string $code, ?array $cfg = null): bool
    {
        $cfg = $cfg ?? $this->plain($code);
        foreach (GatewayRegistry::requiredKeys($code) as $k) {
            $v = $cfg[$k] ?? '';
            if (!is_bool($v) && ($v === '' || $v === null)) {
                return false;
            }
        }
        return true;
    }

    /** 后台列表：通道 + 字段定义 + 脱敏值 */
    public function listForAdmin(): array
    {
        $this->seed();

        $rows = DB::table('pay_configs')->get()->keyBy('code');
        $out = [];

        foreach (GatewayRegistry::all() as $code => $def) {
            $row = $rows[$code] ?? null;
            $cfg = $row ? SecretBox::openConfig($row->config) : [];

            $fields = [];
            foreach ($def['fields'] as $f) {
                $v = $cfg[$f['key']] ?? '';
                $item = [
                    'key' => $f['key'],
                    'label' => $f['label'],
                    'type' => $f['type'] ?? 'text',
                    'required' => !empty($f['required']),
                    'hint' => $f['hint'] ?? '',
                    'placeholder' => $f['placeholder'] ?? '',
                    'options' => $f['options'] ?? [],
                    'value' => '',
                    'has_value' => false,
                    'preview' => '',
                ];
                if (!empty($f['secret'])) {
                    $item['has_value'] = is_string($v) ? $v !== '' : !empty($v);
                    $item['preview'] = $this->tail($v);
                } else {
                    $item['value'] = $v;
                    $item['has_value'] = !is_bool($v) && ($v !== '' && $v !== null);
                }
                $fields[] = $item;
            }

            $out[] = [
                'code' => $code,
                'name' => $def['name'],
                'name_en' => $def['name_en'] ?? $def['name'],
                'region' => $def['region'] ?? '',
                'currencies' => $def['currencies'] ?? [],
                'docs' => $def['docs'] ?? '',
                'note' => $def['note'] ?? '',
                'adapter_ready' => !empty($def['adapter_ready']),
                'status' => $row ? (int) $row->status : 0,
                'configured' => $this->isConfigured($code, $cfg),
                'missing' => $this->missing($code, $cfg),
                'updated_at' => $row ? (string) $row->updated_at : '',
                'fields' => $fields,
            ];
        }

        return $out;
    }

    /** 未填的必填项（给人看的字段名） */
    public function missing(string $code, ?array $cfg = null): array
    {
        $cfg = $cfg ?? $this->plain($code);
        $def = GatewayRegistry::get($code);
        $labels = [];
        foreach (($def['fields'] ?? []) as $f) {
            $labels[$f['key']] = $f['label'];
        }
        $out = [];
        foreach (GatewayRegistry::requiredKeys($code) as $k) {
            $v = $cfg[$k] ?? '';
            if (!is_bool($v) && ($v === '' || $v === null)) {
                $out[] = $labels[$k] ?? $k;
            }
        }
        return $out;
    }

    /**
     * 保存
     *  - 密钥类：空串 / 含掩码圆点 = 不修改
     *  - 其他字段：按提交值覆盖
     *  - 只接受 schema 里声明过的字段，防止往 config 里塞杂物
     */
    public function save(string $code, array $input): array
    {
        $def = GatewayRegistry::get($code);
        if (!$def) {
            return ['ok' => false, 'message' => '未知通道'];
        }

        $row = DB::table('pay_configs')->where('code', $code)->first();
        $cfg = $row ? SecretBox::openConfig($row->config) : GatewayRegistry::defaults($code);

        $changed = [];
        foreach ($def['fields'] as $f) {
            $k = $f['key'];
            if (!array_key_exists($k, $input)) {
                continue;
            }
            $v = $input[$k];

            if (($f['type'] ?? 'text') === 'switch') {
                $cfg[$k] = (bool) $v;
                $changed[] = $k;
                continue;
            }

            if (is_array($v)) {
                continue;
            }
            $v = is_string($v) ? trim($v) : $v;

            if (!empty($f['secret'])) {
                // 留空或回传掩码 → 保留原值
                if (!is_string($v) || $v === '' || str_contains($v, '••')) {
                    continue;
                }
                $cfg[$k] = SecretBox::seal($v);
                $changed[] = $k;
                continue;
            }

            // 下拉框收敛到合法选项
            if (($f['type'] ?? '') === 'select' && !empty($f['options'])) {
                $allowed = array_column($f['options'], 'value');
                if (!in_array($v, $allowed, true)) {
                    continue;
                }
            }

            $cfg[$k] = $v;
            $changed[] = $k;
        }

        $patch = ['config' => json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        if (array_key_exists('status', $input) && Schema::hasColumn('pay_configs', 'status')) {
            $patch['status'] = ((int) $input['status']) ? 1 : 0;
        }
        if (Schema::hasColumn('pay_configs', 'updated_at')) {
            $patch['updated_at'] = now();
        }

        if ($row) {
            DB::table('pay_configs')->where('code', $code)->update($patch);
        } else {
            DB::table('pay_configs')->insert(array_merge([
                'code' => $code,
                'name' => $def['name'],
                'sort' => $def['sort'] ?? 0,
                'status' => 0,
            ], $patch));
        }

        return [
            'ok' => true,
            'message' => '已保存',
            'changed' => $changed,
            'configured' => $this->isConfigured($code),
            'missing' => $this->missing($code),
        ];
    }

    /** 启停：开启前必须填全，否则把钱路敞开却收不到钱。 */
    public function toggle(string $code, bool $on): array
    {
        if (!GatewayRegistry::get($code)) {
            return ['ok' => false, 'message' => '未知通道'];
        }
        if ($on && !$this->isConfigured($code)) {
            return [
                'ok' => false,
                'message' => '还没填全，不能开启：' . implode('、', $this->missing($code)),
                'missing' => $this->missing($code),
            ];
        }
        $patch = ['status' => $on ? 1 : 0];
        if (Schema::hasColumn('pay_configs', 'updated_at')) {
            $patch['updated_at'] = now();
        }
        DB::table('pay_configs')->where('code', $code)->update($patch);

        return ['ok' => true, 'message' => $on ? '已开启' : '已关闭', 'status' => $on ? 1 : 0];
    }

    /**
     * 连通性自检
     * 只做「凭据能不能用」这一件事，不产生任何订单、扣款或配置变更。
     */
    public function test(string $code): array
    {
        $def = GatewayRegistry::get($code);
        if (!$def) {
            return $this->fail('未知通道');
        }
        if (!$this->isConfigured($code)) {
            return $this->fail('还没填全：' . implode('、', $this->missing($code)));
        }

        $cfg = $this->plain($code);

        switch ($code) {
            case 'stripe':
                return $this->testStripe($cfg);
            case 'paypal':
                return $this->testPaypal($cfg);
            case 'alipay':
                return $this->testKeys($cfg, 'merchant_private_key', 'alipay_public_key');
            case 'wechat':
                return $this->testWechat($cfg);
            case 'bank_transfer':
                return $this->ok('账户信息已填全。到账需人工确认，不做自动验真。');
        }

        return $this->warn('该通道没有自检项');
    }

    // ---------------------------------------------------------------- 自检实现

    protected function testStripe(array $cfg): array
    {
        $checks = [];
        try {
            $res = Http::withToken((string) $cfg['secret_key'])
                ->timeout(10)
                ->acceptJson()
                ->get('https://api.stripe.com/v1/balance');

            if ($res->status() === 200 && $res->json('object') === 'balance') {
                $checks[] = $this->check('密钥可用', true, '已读取到账户余额');
                $checks[] = $this->check('币种', true, $cfg['currency'] ?? 'USD');
                $live = str_starts_with((string) $cfg['secret_key'], 'sk_live_');
                $mode = $cfg['mode'] ?? 'test';
                if ($mode === 'live' && !$live) {
                    $checks[] = $this->check('模式一致', false, '模式选了正式，但密钥是测试密钥');
                    return $this->result('warn', '密钥能连上，但模式和密钥不匹配', $checks);
                }
                if ($mode === 'test' && $live) {
                    $checks[] = $this->check('模式一致', false, '模式选了测试，但密钥是正式密钥');
                    return $this->result('warn', '密钥能连上，但模式和密钥不匹配', $checks);
                }
                $checks[] = $this->check('模式一致', true, $mode);
                if (empty($cfg['webhook_secret'])) {
                    $checks[] = $this->check('回调签名密钥', false, '未填 webhook_secret，回调无法验真');
                    return $this->result('warn', '密钥可用，但回调签名密钥未配置', $checks);
                }
                return $this->result('ok', 'Stripe 凭据有效', $checks);
            }

            if ($res->status() === 401) {
                return $this->fail('Stripe 拒绝了这个密钥（401）。检查是否用了 sk_live_/sk_test_ 完整密钥，是否已被撤销。');
            }

            return $this->fail('Stripe 返回异常状态 ' . $res->status() . '：' . mb_substr($res->body(), 0, 200));
        } catch (\Throwable $e) {
            return $this->fail('连不上 Stripe：' . mb_substr($e->getMessage(), 0, 160));
        }
    }

    protected function testPaypal(array $cfg): array
    {
        $base = (($cfg['mode'] ?? 'sandbox') === 'live')
            ? 'https://api-m.paypal.com'
            : 'https://api-m.sandbox.paypal.com';

        try {
            $res = Http::asForm()
                ->withBasicAuth((string) $cfg['client_id'], (string) $cfg['client_secret'])
                ->timeout(10)
                ->acceptJson()
                ->post($base . '/v1/oauth2/token', ['grant_type' => 'client_credentials']);

            if ($res->status() === 200 && $res->json('access_token')) {
                $checks = [
                    $this->check('凭据可用', true, '已取得 access_token'),
                    $this->check('环境', true, $cfg['mode'] ?? 'sandbox'),
                ];
                return $this->result('ok', 'PayPal 凭据有效（' . ($cfg['mode'] ?? 'sandbox') . '）', $checks);
            }

            if ($res->status() === 401) {
                return $this->fail('PayPal 拒绝了这个 Client ID / Secret（401）。沙箱与生产是两套凭据，别混用。');
            }

            return $this->fail('PayPal 返回异常状态 ' . $res->status() . '：' . mb_substr($res->body(), 0, 200));
        } catch (\Throwable $e) {
            return $this->fail('连不上 PayPal：' . mb_substr($e->getMessage(), 0, 160));
        }
    }

    protected function testKeys(array $cfg, string $privKey, string $pubKey): array
    {
        $checks = [];

        $priv = openssl_pkey_get_private((string) ($cfg[$privKey] ?? ''));
        $checks[] = $this->check('应用私钥', (bool) $priv, $priv ? '格式正确' : '无法解析，检查是否含头尾行、是否被换行截断');

        $pub = openssl_pkey_get_public((string) ($cfg[$pubKey] ?? ''));
        $checks[] = $this->check('平台公钥', (bool) $pub, $pub ? '格式正确' : '无法解析，注意用「支付宝公钥」而非「应用公钥」');

        $ok = $priv && $pub;
        return $this->result($ok ? 'ok' : 'fail', $ok ? '密钥对格式可用（未发起联网校验）' : '密钥格式有问题', $checks);
    }

    protected function testWechat(array $cfg): array
    {
        $checks = [];
        $key = (string) ($cfg['api_v3_key'] ?? '');
        $checks[] = $this->check('APIv3 密钥', strlen($key) === 32, strlen($key) . ' 位（必须 32 位）');

        $priv = (string) ($cfg['private_key'] ?? '');
        $hasPem = str_contains($priv, 'BEGIN') && str_contains($priv, 'KEY');
        $checks[] = $this->check('商户私钥', $hasPem, $hasPem ? '含 PEM 头' : '缺少 PEM 头尾');

        $serial = (string) ($cfg['serial_no'] ?? '');
        $checks[] = $this->check('证书序列号', strlen($serial) >= 16, strlen($serial) . ' 位');

        $ok = strlen($key) === 32 && $hasPem && strlen($serial) >= 16;
        return $this->result($ok ? 'ok' : 'fail', $ok ? '三项齐全（未发起联网校验）' : '有项目不合格', $checks);
    }

    // ---------------------------------------------------------------- 工具

    protected function tail($value): string
    {
        if (!is_string($value) || $value === '') {
            return '';
        }
        if (strlen($value) <= 4) {
            return '••••';
        }
        return '••••' . substr($value, -4);
    }

    protected function check(string $name, bool $ok, string $detail = ''): array
    {
        return ['name' => $name, 'ok' => $ok, 'detail' => $detail];
    }

    protected function result(string $level, string $message, array $checks): array
    {
        return ['ok' => $level === 'ok', 'level' => $level, 'message' => $message, 'checks' => $checks];
    }

    protected function ok(string $message): array
    {
        return $this->result('ok', $message, []);
    }

    protected function warn(string $message): array
    {
        return $this->result('warn', $message, []);
    }

    protected function fail(string $message): array
    {
        return $this->result('fail', $message, []);
    }
}
