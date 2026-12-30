<?php

namespace App\Modules\Payment\Services;

/**
 * 金流通道登记表
 *
 * 这张表是「后台配置界面」的唯一事实来源：后台字段、必填校验、脱敏规则、
 * 自检方式、是否能真正收款，全部从这里读，不允许页面里另写一份。
 *
 * adapter_ready = true 表示本系统已有可用的下单/回调适配器；
 * false 表示配置能存、自检能跑，但真正下单还缺适配器——界面必须如实标注，
 * 不能让人以为填完密钥就能收款。
 */
class GatewayRegistry
{
    public static function all(): array
    {
        return [
            'stripe' => [
                'name' => 'Stripe',
                'name_en' => 'Stripe',
                'region' => 'GLOBAL',
                'sort' => 10,
                'adapter_ready' => false,
                'currencies' => ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'HKD', 'SGD'],
                'docs' => 'https://dashboard.stripe.com/apikeys',
                'note' => '海外信用卡收款首选。密钥在 Stripe Dashboard → Developers → API keys。',
                'fields' => [
                    ['key' => 'mode', 'label' => '运行模式', 'type' => 'select', 'required' => true, 'default' => 'test',
                        'options' => [['value' => 'test', 'label' => '测试 Test'], ['value' => 'live', 'label' => '正式 Live']],
                        'hint' => '先 test 跑通再切 live；切 live 前确认用的是 sk_live_ 开头的密钥。'],
                    ['key' => 'publishable_key', 'label' => 'Publishable key', 'type' => 'text', 'required' => false,
                        'placeholder' => 'pk_live_... / pk_test_...', 'hint' => '可公开，前端收银台会用到。'],
                    ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'password', 'required' => true, 'secret' => true,
                        'placeholder' => 'sk_live_... / sk_test_...', 'hint' => '只存后台，用于创建支付会话与自检。'],
                    ['key' => 'webhook_secret', 'label' => 'Webhook signing secret', 'type' => 'password', 'required' => false, 'secret' => true,
                        'placeholder' => 'whsec_...', 'hint' => 'Dashboard → Developers → Webhooks 里生成，用于校验回调真伪。'],
                    ['key' => 'statement_descriptor', 'label' => '账单显示名', 'type' => 'text', 'required' => false,
                        'placeholder' => 'TLLOS', 'hint' => '客户信用卡账单上显示的名字，22 字符以内。'],
                    ['key' => 'currency', 'label' => '结算币种', 'type' => 'select', 'required' => true, 'default' => 'USD',
                        'options' => [['value' => 'USD', 'label' => 'USD'], ['value' => 'EUR', 'label' => 'EUR'], ['value' => 'GBP', 'label' => 'GBP'], ['value' => 'HKD', 'label' => 'HKD']]],
                ],
            ],

            'paypal' => [
                'name' => 'PayPal',
                'name_en' => 'PayPal',
                'region' => 'GLOBAL',
                'sort' => 20,
                'adapter_ready' => false,
                'currencies' => ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'HKD', 'SGD'],
                'docs' => 'https://developer.paypal.com/dashboard/applications',
                'note' => '海外客户接受度高。密钥在 PayPal Developer → Apps & Credentials。',
                'fields' => [
                    ['key' => 'mode', 'label' => '运行模式', 'type' => 'select', 'required' => true, 'default' => 'sandbox',
                        'options' => [['value' => 'sandbox', 'label' => '沙箱 Sandbox'], ['value' => 'live', 'label' => '生产 Live']],
                        'hint' => '沙箱与生产是两套 Client ID，别混用。'],
                    ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text', 'required' => true,
                        'placeholder' => 'AeA1Q...', 'hint' => '公开信息，可出现在前端。'],
                    ['key' => 'client_secret', 'label' => 'Client Secret', 'type' => 'password', 'required' => true, 'secret' => true,
                        'placeholder' => 'EL...', 'hint' => '只存后台，自检时用它换 access_token。'],
                    ['key' => 'merchant_email', 'label' => '收款邮箱', 'type' => 'text', 'required' => false,
                        'placeholder' => 'billing@example.com', 'hint' => '仅用于对账提示，不影响支付。'],
                    ['key' => 'currency', 'label' => '结算币种', 'type' => 'select', 'required' => true, 'default' => 'USD',
                        'options' => [['value' => 'USD', 'label' => 'USD'], ['value' => 'EUR', 'label' => 'EUR'], ['value' => 'GBP', 'label' => 'GBP']]],
                ],
            ],

            'alipay' => [
                'name' => '支付宝',
                'name_en' => 'Alipay',
                'region' => 'CN',
                'sort' => 30,
                'adapter_ready' => true,
                'currencies' => ['CNY'],
                'docs' => 'https://open.alipay.com/develop/manage',
                'note' => '国内收款已接通（网页/APP）。密钥在支付宝开放平台 → 应用 → 开发设置。',
                'fields' => [
                    ['key' => 'app_id', 'label' => 'APPID', 'type' => 'text', 'required' => true, 'placeholder' => '2021...'],
                    ['key' => 'merchant_private_key', 'label' => '应用私钥', 'type' => 'textarea', 'required' => true, 'secret' => true,
                        'placeholder' => '-----BEGIN PRIVATE KEY-----', 'hint' => 'RSA2 应用私钥，含头尾行。'],
                    ['key' => 'alipay_public_key', 'label' => '支付宝公钥', 'type' => 'textarea', 'required' => true, 'secret' => true,
                        'placeholder' => '-----BEGIN PUBLIC KEY-----', 'hint' => '注意不是「应用公钥」，是支付宝公钥。'],
                    ['key' => 'gateway_url', 'label' => '网关地址', 'type' => 'text', 'required' => false,
                        'placeholder' => 'https://openapi.alipay.com/gateway.do'],
                    ['key' => 'notify_url', 'label' => '异步回调地址', 'type' => 'text', 'required' => false,
                        'placeholder' => 'https://shop.tllos.com/api/v1/payment/notify/alipay'],
                    ['key' => 'return_url', 'label' => '同步跳转地址', 'type' => 'text', 'required' => false,
                        'placeholder' => 'https://shop.tllos.com/api/v1/payment/return/alipay'],
                    ['key' => 'sandbox', 'label' => '沙箱模式', 'type' => 'switch', 'required' => false, 'default' => false],
                ],
            ],

            'wechat' => [
                'name' => '微信支付',
                'name_en' => 'WeChat Pay',
                'region' => 'CN',
                'sort' => 40,
                'adapter_ready' => true,
                'currencies' => ['CNY'],
                'docs' => 'https://pay.weixin.qq.com/index.php/core/cert/api_cert',
                'note' => '国内收款已接通（JSAPI/APP）。密钥在商户平台 → 账户中心 → API 安全。',
                'fields' => [
                    ['key' => 'app_id', 'label' => 'APPID', 'type' => 'text', 'required' => true, 'placeholder' => 'wx...'],
                    ['key' => 'mch_id', 'label' => '商户号', 'type' => 'text', 'required' => true, 'placeholder' => '16xxxxxxxx'],
                    ['key' => 'api_v3_key', 'label' => 'APIv3 密钥', 'type' => 'password', 'required' => true, 'secret' => true,
                        'placeholder' => '32 位', 'hint' => '必须是 32 位，用于回调报文解密。'],
                    ['key' => 'serial_no', 'label' => '证书序列号', 'type' => 'text', 'required' => true, 'secret' => true,
                        'placeholder' => '40 位十六进制'],
                    ['key' => 'private_key', 'label' => '商户私钥', 'type' => 'textarea', 'required' => true, 'secret' => true,
                        'placeholder' => '-----BEGIN PRIVATE KEY-----'],
                    ['key' => 'notify_url', 'label' => '回调地址', 'type' => 'text', 'required' => false,
                        'placeholder' => 'https://shop.tllos.com/api/v1/payment/notify/wechat'],
                    ['key' => 'sandbox', 'label' => '沙箱模式', 'type' => 'switch', 'required' => false, 'default' => false],
                ],
            ],

            'bank_transfer' => [
                'name' => '银行转账 / 电汇',
                'name_en' => 'Bank Transfer',
                'region' => 'GLOBAL',
                'sort' => 50,
                'adapter_ready' => false,
                'currencies' => ['USD', 'EUR', 'CNY', 'HKD'],
                'docs' => '',
                'note' => '手动确认到账。海外大额（>$5,000）推荐走这条，手续费最低。',
                'fields' => [
                    ['key' => 'bank_name', 'label' => '开户行', 'type' => 'text', 'required' => true, 'placeholder' => 'Bank of China, Qingdao Branch'],
                    ['key' => 'account_name', 'label' => '户名', 'type' => 'text', 'required' => true],
                    ['key' => 'account_no', 'label' => '账号', 'type' => 'text', 'required' => true, 'secret' => true],
                    ['key' => 'swift', 'label' => 'SWIFT / BIC', 'type' => 'text', 'required' => false, 'placeholder' => 'BKCHCNBJ'],
                    ['key' => 'iban', 'label' => 'IBAN', 'type' => 'text', 'required' => false, 'secret' => true],
                    ['key' => 'instructions', 'label' => '付款说明（展示给客户）', 'type' => 'textarea', 'required' => false,
                        'placeholder' => 'Please include the invoice number in the transfer reference. Bank charges are borne by the remitter.'],
                ],
            ],
        ];
    }

    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function get(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    /** 该通道的必填字段名 */
    public static function requiredKeys(string $code): array
    {
        $def = self::get($code);
        if (!$def) {
            return [];
        }
        $keys = [];
        foreach ($def['fields'] as $f) {
            if (!empty($f['required'])) {
                $keys[] = $f['key'];
            }
        }
        return $keys;
    }

    public static function defaults(string $code): array
    {
        $def = self::get($code);
        if (!$def) {
            return [];
        }
        $out = [];
        foreach ($def['fields'] as $f) {
            $out[$f['key']] = $f['default'] ?? '';
        }
        return $out;
    }
}
