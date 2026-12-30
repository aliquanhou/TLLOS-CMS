<?php

namespace App\Jobs;

use App\Modules\SystemConfig\Services\MailSettingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * 付款成功后，给买家再发一份图案附件备份（内部增值服务）。
 *
 * 设计口径（2026-12-26 修定）：
 * - **对外唯一的交付方式是「在线下载」**：付款后在支付成功页/订单下载页取文件，下载凭证后台留存。
 * - 本邮件只是内部附加的文件备份，不对外承诺、不作为交付凭据写入协议与页面文案。
 * - 多数客户不会绑邮箱，所以没有绑定邮箱就静默跳过，绝不因此影响交付。
 * - 附件过大时退化为文字提醒，绝不阻断。
 * - 全程 try/catch，邮件失败绝不影响支付与订单状态。
 */
class SendPatternMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** 最多重试 2 次 */
    public $tries = 2;

    /** 单次执行上限 */
    public $timeout = 180;

    /** 附件总量上限（20MB），超过改为发下载链接 */
    private const MAX_TOTAL_BYTES = 20 * 1024 * 1024;

    /** 附件个数上限 */
    private const MAX_FILES = 8;

    public function __construct(public int $orderId)
    {
    }

    public function handle(MailSettingService $mailSetting): void
    {
        try {
            if (! $mailSetting->isConfigured()) {
                return;
            }
            $mailSetting->apply();

            $order = DB::table('orders')->where('id', $this->orderId)->first();
            if (! $order || ! in_array((int) $order->status, [1, 2, 3], true)) {
                return;
            }

            $user = DB::table('users')->where('id', (int) $order->user_id)->first();
            $email = trim((string) ($user->email ?? ''));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return; // 没绑邮箱就不发，前端会提示去绑定
            }

            // 订单里的数字图案
            $items = DB::table('order_items')->where('order_id', $order->id)->get();
            $productIds = $items->pluck('product_id')->filter()->unique()->values()->all();
            if (empty($productIds)) {
                return;
            }

            $products = DB::table('products')
                ->whereIn('id', $productIds)
                ->where('is_virtual', 1)
                ->get();

            $attachments = [];
            $totalBytes = 0;
            $names = [];

            foreach ($products as $p) {
                $relative = ltrim(str_replace('\\', '/', (string) $p->download_file), '/');
                if ($relative === '') {
                    continue;
                }
                $path = storage_path('app/private/patterns/' . $relative);
                if (! is_file($path)) {
                    continue;
                }
                $names[] = $p->name;
                $size = (int) @filesize($path);
                if ($size > 0 && count($attachments) < self::MAX_FILES && ($totalBytes + $size) <= self::MAX_TOTAL_BYTES) {
                    $attachments[] = ['path' => $path, 'name' => basename($path)];
                    $totalBytes += $size;
                }
            }

            if (empty($names)) {
                return;
            }

            $orderNo = (string) $order->order_no;
            $siteName = 'TLLOS 花型库';
            $nameList = implode('、', $names);
            $hasAttachment = ! empty($attachments);

            $body = "你好：\n\n"
                . "你在 TLLOS 花型库购买的提花图案，这里再附一份备份，方便你存档。\n\n"
                . "订单号：{$orderNo}\n"
                . "图案：" . $nameList . "\n"
                . "金额：¥" . number_format((float) $order->pay_amount, 2) . "\n"
                . "时间：" . now()->format('Y-m-d H:i:s') . "\n\n";

            if ($hasAttachment) {
                $body .= "BMP 原文件已作为附件随本邮件发送，共 " . count($attachments) . " 个文件。\n"
                    . "附件与网站交付的文件完全一致，可直接导入 CAD 分解或生成机器文件。\n\n";
            } else {
                $body .= "本次图案较多或文件较大，附件放不下，请登录网站下载交付文件。\n\n";
            }

            $body .= "说明：本站对外的交付方式为在线下载（付款后在订单页下载），本邮件是额外提供的文件备份，不作为交付凭据。\n"
                . "请把附件另存到你自己的电脑或网盘长期保存。\n\n"
                . "—— {$siteName}";

            Mail::raw($body, function ($message) use ($email, $attachments, $orderNo) {
                $message->to($email)->subject('【TLLOS 花型库】你购买的图案已发货 · ' . $orderNo);
                foreach ($attachments as $a) {
                    $message->attach($a['path'], [
                        'as'   => $a['name'],
                        'mime' => 'image/bmp',
                    ]);
                }
            });

            // 留一条订单日志，便于对账「这单邮件发没发」
            try {
                DB::table('order_logs')->insert([
                    'order_id'      => $order->id,
                    'order_no'      => $orderNo,
                    'action'        => 7,
                    'action_name'   => '图案邮件发货',
                    'operator_type' => 'system',
                    'operator_id'   => 0,
                    'remark'        => $email . ' / ' . count($attachments) . ' 个附件',
                    'created_at'    => now(),
                ]);
            } catch (\Throwable $e) {
                // 日志失败不影响发货
            }
        } catch (\Throwable $e) {
            Log::warning('图案邮件发货失败', [
                'order_id' => $this->orderId,
                'error'    => $e->getMessage(),
            ]);
        }
    }
}
