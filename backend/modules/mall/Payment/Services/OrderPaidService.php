<?php

namespace App\Modules\Payment\Services;

use App\Services\PointService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 订单支付成功后的账务结算（幂等）
 *
 * 这是「支付成功」的唯一账务出口，任何支付通道成功都必须走这里。
 * 结算内容：
 *   1. 会员累计消费 users.total_consumption += 订单实付
 *   2. 消费积分（point_rules.type=order 且 points>0 才发）
 *   3. 会员等级按积分自动升级 + user_level_logs 留痕
 *   4. 商品销量 products.sales += 购买数量
 *   5. orders.settled_at 打标，保证同一订单只结算一次
 *
 * 幂等键：orders.settled_at
 * 可在事务中调用（Laravel 支持嵌套事务/保存点）。
 */
class OrderPaidService
{
    /**
     * @param  mixed  $order  Order 模型或订单 ID
     */
    public static function settle($order): array
    {
        $orderId = is_object($order) ? (int) $order->id : (int) $order;
        if ($orderId <= 0) {
            return ['success' => false, 'message' => '订单不存在'];
        }

        DB::beginTransaction();
        try {
            $row = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
            if (!$row) {
                DB::rollBack();
                return ['success' => false, 'message' => '订单不存在'];
            }

            // 幂等：已结算直接返回
            if (!empty($row->settled_at)) {
                DB::commit();
                return ['success' => true, 'skipped' => true, 'message' => '该订单已结算，跳过'];
            }

            // 只有真实已支付订单才结算；4=已取消/关闭
            if ((int) $row->status < 1 || (int) $row->status === 4) {
                DB::commit();
                return ['success' => false, 'message' => '订单未支付或已关闭，不结算'];
            }

            $amount = round((float) $row->pay_amount, 2);
            $userId = (int) $row->user_id;
            $result = [
                'success'       => true,
                'order_no'      => $row->order_no,
                'amount'        => $amount,
                'consumption'   => false,
                'points'        => 0,
                'level_up'      => null,
                'sales_updated' => 0,
            ];

            // 1. 会员累计消费（游客订单 user_id=0 不记账）
            if ($userId > 0 && $amount > 0) {
                DB::table('users')->where('id', $userId)->increment('total_consumption', $amount);
                $result['consumption'] = true;
            }

            // 2. 消费积分（1 元 = 1 积分，按下单实付算，不足 1 元不计）
            if ($userId > 0) {
                $rule = DB::table('point_rules')
                    ->where('type', 'order')
                    ->where('status', 1)
                    ->first();
                $earnPoints = (int) floor($amount);
                if ($rule && $earnPoints > 0) {
                    $grant = PointService::grantPoints($userId, 'order', $orderId, $earnPoints);
                    if (!empty($grant['success'])) {
                        $result['points'] = $earnPoints;
                    }
                }
            }

            // 3. 会员等级：按累计积分对照 user_levels.min_points，只升不降
            if ($userId > 0) {
                $result['level_up'] = self::upgradeLevel($userId, $row->order_no);
            }

            // 4. 商品销量
            $items = DB::table('order_items')->where('order_id', $orderId)->get();
            foreach ($items as $it) {
                $qty = (int) $it->quantity;
                if ((int) $it->product_id > 0 && $qty > 0) {
                    DB::table('products')->where('id', $it->product_id)->increment('sales', $qty);
                    $result['sales_updated']++;
                }
            }

            // 5. 打标
            DB::table('orders')->where('id', $orderId)->update([
                'settled_at' => now(),
                'updated_at' => now(),
            ]);

            DB::commit();

            Log::info('订单账务结算完成', $result + ['order_id' => $orderId, 'user_id' => $userId]);

            // 扩展点（G-03）：平台钩子。模块用 add_action('order.settled', fn($id,$row)=>...) 挂载，
            // 监听器异常已在 HookManager 内捕获，不影响结算主流程。
            do_action('order.settled', $orderId, $row);

            // 扩展点（G-03）：支付成功钩子（与下面的 OrderPaid 事件并存，二者都容错）
            do_action('order.paid', $orderId, $row, (float) $amount);

            // 扩展点（P-05）：订单支付成功事件。监听器抛异常不影响结算与支付返回。
            try {
                event(new \App\Events\OrderPaid(
                    $orderId,
                    (string) $row->order_no,
                    $userId,
                    (float) $amount,
                    (int) ($row->pay_type ?? 0)
                ));
            } catch (\Throwable $e) {
                Log::warning('OrderPaid 事件派发失败', [
                    'order_id' => $orderId,
                    'error'    => $e->getMessage(),
                ]);
            }

            // 6. 发货邮件：把图案附件发到买家绑定邮箱（客户自己长期存档）
            //    邮件失败不影响支付与订单；开关在 settings.send_pattern_on_paid
            if ($userId > 0) {
                try {
                    $switch = DB::table('settings')->where('name', 'send_pattern_on_paid')->value('value');
                    if ($switch === null || (string) $switch === '1' || $switch === '') {
                        \App\Jobs\SendPatternMailJob::dispatch($orderId);
                        $result['mail_queued'] = true;
                    }
                } catch (\Throwable $e) {
                    Log::warning('图案邮件入队失败', ['order_id' => $orderId, 'error' => $e->getMessage()]);
                }
            }

            return $result;
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('订单账务结算失败', [
                'order_id' => $orderId,
                'error'    => $e->getMessage(),
                'line'     => $e->getFile() . ':' . $e->getLine(),
            ]);
            return ['success' => false, 'message' => '结算异常：' . $e->getMessage()];
        }
    }

    /**
     * 按当前积分判定等级，只升不降
     */
    private static function upgradeLevel(int $userId, string $orderNo): ?array
    {
        $user = DB::table('users')->where('id', $userId)->first();
        if (!$user) {
            return null;
        }

        $points = (int) $user->points;

        $target = DB::table('user_levels')
            ->where('status', 1)
            ->where('min_points', '<=', $points)
            ->orderBy('min_points', 'desc')
            ->orderBy('level', 'desc')
            ->first();

        if (!$target) {
            return null;
        }

        $currentLevelId = (int) $user->level_id;
        if ($currentLevelId === (int) $target->id) {
            return null;
        }

        // 只升不降：当前等级 level 值更高时不降级
        if ($currentLevelId > 0) {
            $current = DB::table('user_levels')->where('id', $currentLevelId)->first();
            if ($current && (int) $current->level >= (int) $target->level) {
                return null;
            }
        }

        DB::table('users')->where('id', $userId)->update([
            'level_id'   => $target->id,
            'updated_at' => now(),
        ]);

        DB::table('user_level_logs')->insert([
            'user_id'       => $userId,
            'from_level_id' => $currentLevelId ?: null,
            'to_level_id'   => $target->id,
            'reason'        => '订单 ' . $orderNo . ' 消费累计升级',
            'operator_type' => 'system',
            'operator_id'   => 0,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        return [
            'from_level_id' => $currentLevelId ?: null,
            'to_level_id'   => $target->id,
            'to_level_name' => $target->name,
        ];
    }
}
