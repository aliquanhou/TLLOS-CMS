<?php

namespace App\Modules\Payment\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Payment\Services\GatewayRegistry;
use App\Modules\Payment\Support\SecretBox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 后台 · 收银台
 *
 * 收银台 ≠ 支付通道。收银台是一个板块，回答四件事：
 *   1. 今天收了多少、收得顺不顺（overview / daily）
 *   2. 每一笔钱从哪来（payments 流水）
 *   3. 有哪些通道可用、配置对不对（channels）
 *   4. 有没有该到没到的钱（待回调 / 对账差异）
 *
 * 路由挂在 app/Modules/Payment/Routes/admin.php，前缀 /api/v1/admin/cashier
 */
class AdminCashierController extends BaseController
{
    /** 收款概览 */
    public function overview()
    {
        $today = now()->startOfDay();
        $yesterday = now()->subDay()->startOfDay();

        $sum = function ($from, $to = null) {
            $q = DB::table('payments')->where('status', 1)->where('created_at', '>=', $from);
            if ($to) {
                $q->where('created_at', '<', $to);
            }
            $row = $q->selectRaw('count(*) as cnt, coalesce(sum(amount),0) as amount')->first();
            return ['count' => (int) ($row->cnt ?? 0), 'amount' => round((float) ($row->amount ?? 0), 2)];
        };

        $todayStat = $sum($today);
        $yesterdayStat = $sum($yesterday, $today);
        $monthStat = $sum(now()->startOfMonth());
        $totalStat = $sum(now()->subYears(50));

        // 待回调：已发起支付、10 分钟到 24 小时内仍未回调成功（真正可能掉单的窗口）
        $pending = $this->applyScope(DB::table('payments as p'), 'pending')->count();

        // 历史遗留：超过 24 小时仍是未支付状态，属于过期作废单，不算掉单
        $stale = $this->applyScope(DB::table('payments as p'), 'stale')->count();

        // 今日失败笔数
        $failedToday = DB::table('payments')
            ->whereIn('status', [-1, 2])
            ->where('created_at', '>=', $today)
            ->count();

        return $this->success([
            'today'     => $todayStat,
            'yesterday' => $yesterdayStat,
            'month'     => $monthStat,
            'total'     => $totalStat,
            'pending'   => $pending,
            'stale'     => $stale,
            'failed_today' => $failedToday,
            'channels'  => $this->channelStatus(),
        ]);
    }

    /** 支付流水 */
    public function payments(Request $request)
    {
        $q = DB::table('payments as p')
            ->leftJoin('orders as o', 'p.order_no', '=', 'o.order_no')
            ->leftJoin('users as u', 'p.user_id', '=', 'u.id')
            ->select(
                'p.id', 'p.payment_no', 'p.order_no', 'p.user_id', 'p.pay_type', 'p.provider',
                'p.amount', 'p.third_payment_no', 'p.status', 'p.pay_time', 'p.remark', 'p.created_at',
                'o.receiver_mobile', 'u.nickname'
            );

        $this->applyPaymentFilters($q, $request);

        $total = (clone $q)->count();
        $page  = max(1, (int) $request->input('page', 1));
        $limit = min(200, max(1, (int) $request->input('limit', 20)));

        $list = $q->orderBy('p.id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            'sum'   => round((float) $q->sum('p.amount'), 2),
        ]);
    }

    /**
     * 流水筛选条件（流水列表与导出共用）
     *
     * @param  \Illuminate\Database\Query\Builder  $q  必须已带 payments as p / orders as o 别名
     */
    protected function applyPaymentFilters($q, Request $request): void
    {
        if ($request->filled('scope') && $request->scope !== '') {
            $this->applyScope($q, (string) $request->scope);
        } elseif ($request->filled('status') && $request->status !== '') {
            $q->where('p.status', (int) $request->status);
        }
        if ($request->filled('pay_type')) {
            $q->where('p.pay_type', (int) $request->pay_type);
        }
        if ($request->filled('provider')) {
            $q->where('p.provider', $request->provider);
        }
        if ($request->filled('keyword')) {
            $kw = '%' . $request->keyword . '%';
            $q->where(function ($w) use ($kw) {
                $w->where('p.payment_no', 'like', $kw)
                    ->orWhere('p.order_no', 'like', $kw)
                    ->orWhere('p.third_payment_no', 'like', $kw)
                    ->orWhere('o.receiver_mobile', 'like', $kw);
            });
        }
        if ($request->filled('start_time')) {
            $q->where('p.created_at', '>=', $request->start_time);
        }
        if ($request->filled('end_time')) {
            $q->where('p.created_at', '<=', $request->end_time . ' 23:59:59');
        }
    }

    /** 按通道对比（默认近 30 天，已支付） */
    public function byChannel(Request $request)
    {
        $days = min(365, max(1, (int) $request->input('days', 30)));

        $rows = DB::table('payments')
            ->where('status', 1)
            ->where('created_at', '>=', now()->subDays($days)->startOfDay())
            ->selectRaw('coalesce(nullif(provider, ""), pay_type) as ch, count(*) as cnt, coalesce(sum(amount),0) as amount')
            ->groupBy('ch')
            ->get();

        $nameOf = function ($ch) {
            $s = strtolower(trim((string) $ch));
            if ($s === '') return '未知';
            if (str_contains($s, 'alipay') || $s === '2') return '支付宝';
            if (str_contains($s, 'wechat') || str_contains($s, 'wx') || $s === '1') return '微信支付';
            if ($s === '3' || $s === 'balance') return '余额支付';
            if ($s === '4' || $s === 'point') return '积分支付';
            return (string) $ch;
        };

        // 同一通道的不同写法合并成一行
        $merged = [];
        foreach ($rows as $r) {
            $name = $nameOf($r->ch);
            if (!isset($merged[$name])) {
                $merged[$name] = ['name' => $name, 'count' => 0, 'amount' => 0.0];
            }
            $merged[$name]['count'] += (int) $r->cnt;
            $merged[$name]['amount'] += (float) $r->amount;
        }

        $out = array_values($merged);
        usort($out, fn($a, $b) => $b['amount'] <=> $a['amount']);
        foreach ($out as &$o) {
            $o['amount'] = round($o['amount'], 2);
        }

        $totalAmount = array_sum(array_column($out, 'amount'));
        foreach ($out as &$o) {
            $o['percent'] = $totalAmount > 0 ? round($o['amount'] / $totalAmount * 100, 1) : 0;
        }

        return $this->success([
            'days'   => $days,
            'total'  => round($totalAmount, 2),
            'channels' => $out,
        ]);
    }

    /** 导出支付流水 CSV（按当前筛选） */
    public function exportPayments(Request $request)
    {
        $q = DB::table('payments as p')
            ->leftJoin('orders as o', 'p.order_no', '=', 'o.order_no')
            ->leftJoin('users as u', 'p.user_id', '=', 'u.id')
            ->select(
                'p.payment_no', 'p.order_no', 'p.user_id', 'p.pay_type', 'p.provider',
                'p.amount', 'p.third_payment_no', 'p.status', 'p.pay_time', 'p.created_at',
                'o.receiver_mobile', 'u.nickname'
            );

        $this->applyPaymentFilters($q, $request);

        $rows = $q->orderBy('p.id', 'desc')->limit(50000)->get();

        $esc = function ($v) {
            $v = (string) $v;
            if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'], true)) {
                $v = "'" . $v;
            }
            return '"' . str_replace('"', '""', $v) . '"';
        };

        $csv = "\xEF\xBB\xBF";
        $csv .= "支付单号,订单号,会员,手机号,金额,通道,状态,平台交易号,支付时间,创建时间\n";

        foreach ($rows as $r) {
            $statusText = (int) $r->status === 1 ? '已支付' : ((int) $r->status === 0 ? '待支付' : '失败');
            $channel = $r->provider ?: ((int) $r->pay_type === 2 ? '支付宝' : ((int) $r->pay_type === 1 ? '微信支付' : ''));
            $csv .= implode(',', [
                $esc($r->payment_no),
                $esc($r->order_no),
                $esc($r->nickname),
                $esc($r->receiver_mobile),
                $esc($r->amount),
                $esc($channel),
                $esc($statusText),
                $esc($r->third_payment_no),
                $esc($r->pay_time),
                $esc($r->created_at),
            ]) . "\n";
        }

        $filename = 'payments-' . date('YmdHis') . '.csv';

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /** 近 30 天收款趋势 + 按天对账 */
    public function daily(Request $request)
    {
        $days = min(90, max(7, (int) $request->input('days', 30)));

        $rows = DB::table('payments')
            ->where('status', 1)
            ->where('created_at', '>=', now()->subDays($days)->startOfDay())
            ->selectRaw('DATE(created_at) as d, count(*) as cnt, coalesce(sum(amount),0) as amount')
            ->groupBy('d')
            ->get()
            ->keyBy('d');

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = now()->subDays($i)->format('Y-m-d');
            $row = $rows[$d] ?? null;
            $out[] = [
                'date'   => $d,
                'count'  => (int) ($row->cnt ?? 0),
                'amount' => round((float) ($row->amount ?? 0), 2),
            ];
        }

        return $this->success($out);
    }

    /** 通道配置（私钥脱敏，只回是否已配置） */
    public function channels()
    {
        return $this->success($this->channelStatus(true));
    }

    /** 更新通道配置 */
    public function updateChannel(Request $request, $code)
    {
        $row = DB::table('pay_configs')->where('code', $code)->first();
        if (!$row) {
            return $this->error('通道不存在', 404);
        }

        $v = $request->validate([
            'name'   => 'sometimes|string|max:100',
            'status' => 'sometimes|integer|in:0,1',
            'config' => 'sometimes|array',
            'sort'   => 'sometimes|integer',
        ]);

        $patch = ['updated_at' => now()];

        if (isset($v['name'])) {
            $patch['name'] = $v['name'];
        }
        if (isset($v['status'])) {
            $patch['status'] = $v['status'];
        }
        if (isset($v['sort'])) {
            $patch['sort'] = $v['sort'];
        }
        if (isset($v['config'])) {
            $old = SecretBox::openConfig($row->config);
            // 空串表示「不修改」，避免前端回传空值把私钥清掉
            $secretKeys = [];
            foreach ((GatewayRegistry::get($code)['fields'] ?? []) as $f) {
                if (!empty($f['secret'])) {
                    $secretKeys[] = $f['key'];
                }
            }
            foreach ($v['config'] as $k => $val) {
                if ($val === '' || $val === null) {
                    continue;
                }
                $old[$k] = (in_array($k, $secretKeys, true) && is_string($val))
                    ? SecretBox::seal($val)
                    : $val;
            }
            $patch['config'] = json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        DB::table('pay_configs')->where('code', $code)->update($patch);

        return $this->success(null, '通道配置已保存');
    }

    /**
     * 口径统一的流水范围过滤
     *
     * overview 的计数与 payments 的明细必须共用这一段，
     * 否则「掉单 8 笔」点进去只有 3 条，运营会怀疑数据。
     *
     * @param  \Illuminate\Database\Query\Builder  $q  已带 payments as p 别名
     */
    protected function applyScope($q, string $scope)
    {
        switch ($scope) {
            case 'pending':
                // 已发起支付、10 分钟到 24 小时内仍未回调成功
                $q->where('p.status', 0)
                    ->where('p.created_at', '<', now()->subMinutes(10))
                    ->where('p.created_at', '>=', now()->subDay());
                break;
            case 'stale':
                // 超过 24 小时仍是未支付，过期作废
                $q->where('p.status', 0)
                    ->where('p.created_at', '<', now()->subDay());
                break;
            case 'failed':
                $q->whereIn('p.status', [-1, 2]);
                break;
            case 'paid':
                $q->where('p.status', 1);
                break;
            case 'unpaid':
                $q->where('p.status', 0);
                break;
            default:
                break;
        }

        return $q;
    }

    /**
     * 通道状态
     * @param bool $withDetail 是否返回脱敏后的关键字段
     */
    protected function channelStatus(bool $withDetail = false): array
    {
        $rows = DB::table('pay_configs')->orderBy('sort')->get();

        $out = [];
        foreach ($rows as $r) {
            $cfg = SecretBox::openConfig($r->config);

            $item = [
                'code'    => $r->code,
                'name'    => $r->name,
                'status'  => (int) $r->status,
                'enabled' => (int) $r->status === 1,
                'sandbox' => !empty($cfg['sandbox']),
                'sorted'  => (int) $r->sort,
            ];

            if ($withDetail) {
                $item['app_id']         = $cfg['app_id'] ?? ($cfg['appid'] ?? '');
                $item['has_private']    = !empty($cfg['merchant_private_key']) || !empty($cfg['private_key']);
                $item['has_public']     = !empty($cfg['alipay_public_key']) || !empty($cfg['public_key']);
                $item['notify_url']     = $cfg['notify_url'] ?? '';
                $item['return_url']     = $cfg['return_url'] ?? '';
                $item['gateway']        = $cfg['gateway'] ?? ($cfg['gateway_url'] ?? '');
                $item['updated_at']     = (string) $r->updated_at;
            }

            $out[] = $item;
        }

        return $out;
    }
}
