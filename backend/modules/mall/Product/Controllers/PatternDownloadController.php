<?php

namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderLog;
use App\Modules\Product\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 数字商品（提花图案 BMP）下载交付。
 *
 * 规则：
 * 1. 必须登录（auth:sanctum）
 * 2. 必须存在本人名下的已支付订单（status 1/2/3）且订单内包含该商品
 * 3. 源文件位于 storage/app/private/patterns/，不通过 web 目录直接暴露
 * 4. 每次下载写入订单日志，便于对账
 */
class PatternDownloadController extends BaseController
{
    /** 已支付及之后、且未退款完成的订单状态 */
    private const PAID_STATUSES = [1, 2, 3];

    public function download(Request $request, $productId)
    {
        $userId = (int) $request->user()->id;

        $product = Product::find($productId);
        if (!$product || (int) $product->is_virtual !== 1 || !$product->download_file) {
            return $this->error('该商品不支持在线下载', 404);
        }

        $query = Order::where('user_id', $userId)->whereIn('status', self::PAID_STATUSES);

        if ($request->filled('order_no')) {
            $query->where('order_no', $request->input('order_no'));
        }

        $order = $query->whereHas('items', function ($q) use ($productId) {
            $q->where('product_id', (int) $productId);
        })->orderByDesc('id')->first();

        if (!$order) {
            return $this->error('未找到包含该商品的已支付订单', 403);
        }

        $relative = ltrim(str_replace('\\', '/', (string) $product->download_file), '/');
        $path = storage_path('app/private/patterns/' . $relative);

        if (!is_file($path)) {
            return $this->error('源文件缺失，请联系客服处理', 410);
        }

        try {
            OrderLog::create([
                'order_id'      => $order->id,
                'order_no'      => $order->order_no,
                'action'        => 6,
                'action_name'   => '下载图案文件',
                'operator_type' => 'user',
                'operator_id'   => $userId,
                'remark'        => $product->name . ' / ' . $relative,
            ]);
        } catch (\Throwable $e) {
            // 日志失败不阻断交付
        }

        // 下载凭证：每次下载一条，后台可查（谁、哪一单、哪张图、什么时候、从哪来）
        try {
            DB::table('download_logs')->insert([
                'user_id'      => $userId,
                'account'      => (string) ($request->user()->email ?: $request->user()->mobile ?: $request->user()->account),
                'order_id'     => $order->id,
                'order_no'     => $order->order_no,
                'product_id'   => (int) $product->id,
                'product_name' => mb_substr((string) $product->name, 0, 190),
                'file_name'    => basename($path),
                'file_size'    => (int) @filesize($path),
                'ip'           => (string) $request->ip(),
                'ua'           => mb_substr((string) $request->userAgent(), 0, 250),
                'source'       => 'web',
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            // 凭证写入失败不阻断交付
        }

        $filename = basename($path);

        return response()->download($path, $filename, [
            'Content-Type'           => 'application/octet-stream',
            'Cache-Control'          => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
