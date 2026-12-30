<?php

namespace App\Modules\Payment\Services;

use Illuminate\Support\Facades\Log;

class AlipayAppService
{
    private array $config;
    private bool $isSandbox = false;

    public function __construct()
    {
        $payConfig = \DB::table('pay_configs')->where('code', 'alipay')->first();
        // 封箱密钥在此解箱；老库明文照旧可用
        $this->config = $payConfig
            ? \App\Modules\Payment\Support\SecretBox::openConfig($payConfig->config)
            : [];
    }

    /**
     * APP支付：返回签名串，App端直接调起支付宝SDK
     */
    public function appPay(array $params): array
    {
        try {
            $gateway = $this->config['gateway_url'] ?? 'https://openapi.alipay.com/gateway.do';

            $bizContent = [
                'subject' => $params['description'] ?? '商品支付',
                'out_trade_no' => $params['out_trade_no'],
                'total_amount' => number_format($params['amount'], 2, '.', ''),
                'product_code' => 'QUICK_MSECURITY_PAY',
            ];

            $reqParams = [
                'app_id' => $this->config['app_id'],
                'method' => 'alipay.trade.app.pay',
                'format' => 'JSON',
                'charset' => 'utf-8',
                'sign_type' => 'RSA2',
                'timestamp' => date('Y-m-d H:i:s'),
                'version' => '1.0',
                'notify_url' => $params['notify_url'] ?? ($this->config['notify_url'] ?? ''),
                'biz_content' => json_encode($bizContent, JSON_UNESCAPED_UNICODE),
            ];

            // 签名
            $reqParams['sign'] = $this->sign($reqParams);

            // APP支付需要的签名串（不包含gateway URL，直接传给SDK）
            $orderString = http_build_query($reqParams);

            return [
                'success' => true,
                'order_string' => $orderString,
                'out_trade_no' => $params['out_trade_no'],
            ];
        } catch (\Exception $e) {
            Log::error('支付宝APP支付下单异常', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    private function sign(array $params): string
    {
        ksort($params);
        $stringToSign = urldecode(http_build_query($params));
        $privateKey = $this->config['merchant_private_key'];

        $res = openssl_sign($stringToSign, $sign, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$res) {
            throw new \Exception('支付宝签名失败');
        }
        return base64_encode($sign);
    }
}
