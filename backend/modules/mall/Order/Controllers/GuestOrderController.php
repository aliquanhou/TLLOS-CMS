<?php

namespace App\Modules\Order\Controllers;

use App\Core\Controllers\BaseController;
use App\Models\User;
use App\Modules\Order\Models\Order;
use App\Modules\Order\Models\OrderItem;
use App\Modules\Order\Models\OrderLog;
use App\Modules\Product\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 下单即开通会员（账号 = 手机号或邮箱，密码用户自设）。
 *
 * 设计：
 * 1. 下单时必须填写「账号（手机号/邮箱）+ 登录密码」，一次就把账号密码都拿到，
 *    之后随时可用同一组账密登录会员中心重新下载，不会再出现「下了单却永远登不进来」的死号。
 * 2. 账号已存在时按密码校验：密码对 = 老会员再次下单；密码错 = 明确报错（防冒用他人账号下单）。
 * 3. 历史遗留的「无密码账号」（password_set=0）在本次下单时用输入密码补设，一并救活。
 * 4. 只允许虚拟商品（BMP 图案）；实物已下架，不接受含实物商品的订单。
 * 5. 事后仍可凭「订单号 + 账号」查询订单、下载文件，无需登录。
 */
class GuestOrderController extends BaseController
{
    private const PAID_STATUSES = [1, 2, 3];

    /** 建立订单（下单即注册：账号 + 密码必填） */
    public function store(Request $request)
    {
        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:99',
        ]);

        $account = trim((string) ($request->input('account') ?: $request->input('mobile', '')));
        $password = (string) $request->input('password', '');

        $isMobile = (bool) preg_match('/^1[3-9]\d{9}$/', $account);
        $isEmail = filter_var($account, FILTER_VALIDATE_EMAIL) !== false;

        if ($account === '') {
            return $this->error('请填写手机号或邮箱，作为登录账号');
        }
        if (!$isMobile && !$isEmail) {
            return $this->error('请填写正确的手机号或邮箱');
        }
        $pwLen = mb_strlen($password);
        if ($pwLen < 6 || $pwLen > 64) {
            return $this->error('请设置 6-64 位登录密码');
        }

        $items = $request->input('items');

        $productIds = collect($items)->pluck('product_id')->unique()->values()->all();
        $products = Product::whereIn('id', $productIds)->where('status', 1)->get()->keyBy('id');

        foreach ($items as $item) {
            $p = $products->get((int) $item['product_id']);
            if (!$p) return $this->error('有商品已下架，请刷新后重试');
            if ((int) $p->is_virtual !== 1) return $this->error('该商品不支持在线下单');
        }

        // 账号已存在 → 校验密码；不存在 → 用输入密码开通会员
        $field = $isMobile ? 'mobile' : 'email';
        $user = User::where($field, $account)->first();

        if (!$user) {
            // User 的 $fillable 只有 mobile/nickname/avatar/name/email/password，
            // account/status/level_id/password_set 等必须走 forceFill，否则被静默丢弃
            $user = new User();
            $user->forceFill([
                'mobile' => $isMobile ? $account : null,
                'email' => $isEmail ? $account : null,
                'account' => $account,
                'username' => $account,
                'nickname' => $isMobile ? '图案用户' . substr($account, -4) : strstr($account, '@', true),
                'password' => Hash::make($password),
                'password_set' => 1,
                'status' => 1,
                'level_id' => 1,
                'register_ip' => $request->ip(),
                'invite_code' => strtoupper(Str::random(8)),
            ])->save();
            $user->refresh();
        } else {
            if ((int) ($user->password_set ?? 0) === 1) {
                if (!Hash::check($password, (string) $user->password)) {
                    return $this->error('该账号已存在，密码不正确。请用原密码下单，或换一个手机号/邮箱', 401);
                }
            } else {
                // 历史无密码账号：本次输入的密码即成为该账号的登录密码
                $user->forceFill([
                    'password' => Hash::make($password),
                    'password_set' => 1,
                    'account' => $account,
                    'username' => $account,
                ])->save();
            }
        }

        if ((int) $user->status === 0 || (int) ($user->is_blacklisted ?? 0) === 1) {
            return $this->error('该账号已被停用，请联系客服', 403);
        }

        $contactMobile = $isMobile ? $account : (string) ($user->mobile ?? '');
        $orderNo = 'TLL' . date('YmdHis') . str_pad((string) rand(0, 9999), 4, '0', STR_PAD_LEFT);

        DB::beginTransaction();
        try {
            $totalAmount = '0.00';
            $orderItems = [];

            foreach ($items as $item) {
                $product = Product::where('id', $item['product_id'])->where('status', 1)->lockForUpdate()->first();
                if (!$product) throw new \Exception('商品已下架');

                $qty = (int) $item['quantity'];
                if ($product->stock < $qty) throw new \Exception("{$product->name} 库存不足");

                $subtotal = bcmul((string) $product->price, (string) $qty, 2);
                $totalAmount = bcadd($totalAmount, $subtotal, 2);

                $product->decrement('stock', $qty);
                // 销量不在下单时计，统一由 OrderPaidService::settle 在支付成功时累加（避免双计）

                $orderItems[] = [
                    'product_id' => $product->id,
                    'sku_id' => 0,
                    'product_name' => $product->name,
                    'product_image' => $product->main_image,
                    'sku_text' => '',
                    'price' => $product->price,
                    'market_price' => $product->market_price,
                    'cost_price' => $product->cost_price ?? 0,
                    'quantity' => $qty,
                    'total_amount' => $subtotal,
                    'pay_amount' => $subtotal,
                ];
            }

            $order = Order::create([
                'order_no' => $orderNo,
                'user_id' => $user->id,
                'agent_id' => 0,
                'merchant_id' => 0,
                'total_amount' => $totalAmount,
                'shipping_fee' => 0,
                'discount_amount' => 0,
                'coupon_amount' => 0,
                'points_amount' => 0,
                'pay_amount' => $totalAmount,
                'cost_amount' => 0,
                'commission' => 0,
                'merchant_amount' => $totalAmount,
                'pay_type' => 0,
                'order_type' => 1,
                'status' => 0,
                'receiver_name' => '图案下载用户',
                'receiver_mobile' => $contactMobile !== '' ? $contactMobile : '00000000000',
                'province_id' => 0,
                'city_id' => 0,
                'district_id' => 0,
                'province_name' => '虚拟商品',
                'city_name' => '虚拟商品',
                'district_name' => '虚拟商品',
                'receiver_address' => '虚拟商品无需配送',
                'user_remark' => (string) $request->input('remark', ''),
                'auto_cancel_at' => Carbon::now()->addMinutes(30),
            ]);

            foreach ($orderItems as &$row) {
                $row['order_id'] = $order->id;
                $row['order_no'] = $orderNo;
                $row['created_at'] = Carbon::now();
                $row['updated_at'] = Carbon::now();
            }
            unset($row);
            OrderItem::insert($orderItems);

            OrderLog::create([
                'order_id' => $order->id,
                'order_no' => $orderNo,
                'action' => 1,
                'action_name' => '创建订单',
                'operator_type' => 'guest',
                'operator_id' => $user->id,
                'remark' => '下单即开通（账号 ' . $this->maskAccount($account) . '）',
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->error($e->getMessage() ?: '下单失败，请稍后重试');
        }

        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        $token = $user->createToken('guest-checkout')->plainTextToken;

        return $this->success([
            'order_id' => $order->id,
            'order_no' => $orderNo,
            'pay_amount' => $totalAmount,
            'token' => $token,
            'account' => $account,
            'user' => [
                'id' => $user->id,
                'account' => $account,
                'mobile' => $user->mobile,
                'email' => $user->email,
                'nickname' => $user->nickname,
            ],
        ], '下单成功，账号已开通');
    }

    /** 凭订单号 + 账号查看订单（无需登录） */
    public function show(Request $request, $orderNo)
    {
        $account = trim((string) ($request->input('account') ?: $request->input('mobile', '')));
        if ($account === '') {
            return $this->error('请填写下单时使用的手机号或邮箱');
        }

        $order = Order::where('order_no', $orderNo)->first();
        if (!$order) return $this->error('订单不存在，请核对订单号', 404);
        if (!$this->accountMatches($order, $account)) {
            return $this->error('账号与订单不匹配', 403);
        }

        $items = OrderItem::where('order_id', $order->id)->get()->map(function ($it) use ($order) {
            $product = Product::find($it->product_id);
            return [
                'product_id' => $it->product_id,
                'name' => $it->product_name,
                'image' => $it->product_image,
                'price' => $it->price,
                'quantity' => $it->quantity,
                'is_virtual' => $product ? (int) $product->is_virtual : 0,
                'downloadable' => $product && (int) $product->is_virtual === 1
                    && in_array((int) $order->status, self::PAID_STATUSES, true)
                    && $product->download_file,
            ];
        });

        return $this->success([
            'order_no' => $order->order_no,
            'status' => (int) $order->status,
            'pay_amount' => $order->pay_amount,
            'created_at' => (string) $order->created_at,
            'pay_time' => (string) $order->pay_time,
            'items' => $items,
        ]);
    }

    /** 凭订单号 + 账号下载图案（无需登录） */
    public function download(Request $request, $productId)
    {
        $request->validate([
            'order_no' => 'required|string',
        ]);

        $account = trim((string) ($request->input('account') ?: $request->input('mobile', '')));
        if ($account === '') {
            return $this->error('请填写下单时使用的手机号或邮箱');
        }

        $product = Product::find($productId);
        if (!$product || (int) $product->is_virtual !== 1 || !$product->download_file) {
            return $this->error('该商品不支持在线下载', 404);
        }

        $order = Order::where('order_no', $request->input('order_no'))
            ->whereIn('status', self::PAID_STATUSES)
            ->first();
        if (!$order) return $this->error('未找到该订单号对应的已支付订单', 403);
        if (!$this->accountMatches($order, $account)) {
            return $this->error('账号与订单不匹配', 403);
        }

        $hasItem = OrderItem::where('order_id', $order->id)->where('product_id', (int) $productId)->exists();
        if (!$hasItem) return $this->error('该订单不包含此图案', 403);

        $relative = ltrim(str_replace('\\', '/', (string) $product->download_file), '/');
        $path = storage_path('app/private/patterns/' . $relative);
        if (!is_file($path)) return $this->error('源文件缺失，请联系客服处理', 410);

        try {
            OrderLog::create([
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'action' => 6,
                'action_name' => '下载图案文件（免登录）',
                'operator_type' => 'guest',
                'operator_id' => $order->user_id,
                'remark' => $product->name . ' / ' . $relative,
            ]);
        } catch (\Throwable $e) {
            // 日志失败不阻断交付
        }

        // 下载凭证（免登录通道）
        try {
            DB::table('download_logs')->insert([
                'user_id'      => (int) $order->user_id,
                'account'      => mb_substr($account, 0, 60),
                'order_id'     => $order->id,
                'order_no'     => $order->order_no,
                'product_id'   => (int) $product->id,
                'product_name' => mb_substr((string) $product->name, 0, 190),
                'file_name'    => basename($path),
                'file_size'    => (int) @filesize($path),
                'ip'           => (string) $request->ip(),
                'ua'           => mb_substr((string) $request->userAgent(), 0, 250),
                'source'       => 'guest',
                'created_at'   => now(),
            ]);
        } catch (\Throwable $e) {
            // 凭证写入失败不阻断交付
        }

        return response()->download($path, basename($path), [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** 账号（手机号或邮箱）是否与订单匹配 */
    private function accountMatches(Order $order, string $account): bool
    {
        if ($account === '') return false;
        if ((string) $order->receiver_mobile === $account) return true;

        $u = DB::table('users')->where('id', $order->user_id)->first();
        if (!$u) return false;

        return (string) $u->mobile === $account || (string) $u->email === $account || (string) $u->account === $account;
    }

    private function maskAccount(string $account): string
    {
        if (preg_match('/^1[3-9]\d{9}$/', $account)) {
            return substr($account, 0, 3) . '****' . substr($account, -4);
        }
        $at = strpos($account, '@');
        if ($at !== false && $at > 1) {
            return substr($account, 0, 1) . '***' . substr($account, $at);
        }
        return mb_substr($account, 0, 2) . '***';
    }
}
