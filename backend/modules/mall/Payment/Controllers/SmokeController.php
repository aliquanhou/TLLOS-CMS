<?php

namespace App\Modules\Payment\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

/**
 * 烟雾弹测试台（后台专用）
 *
 * 有些链路必须"外部有人来敲门"才能闭环：
 *   - 微信/支付宝的支付回调（第三方发起）
 *   - 超时未支付自动关闭、发货到期自动确认收货（时间发起）
 * 测试阶段这些门永远敲不响，于是用这里主动点火，把链路跑通。
 *
 * 安全门：
 *   - 路由挂后台登录中间件
 *   - 所有写动作必须带 confirm=SMOKE
 *   - 每次点火写 smoke_runs（谁、点了什么、结果）
 *
 * 支付点火在 PaymentController::smokePay，这里管时间推进与留痕查询。
 */
class SmokeController extends BaseController
{
    /** 手动推进一次订单时间状态（等价于 cron 跑一次 shop:orders-tick） */
    public function tick(Request $request)
    {
        $v = $request->validate([
            'confirm' => 'required|string',
            'order'   => 'nullable|string|max:50',
            'limit'   => 'nullable|integer|min:1|max:1000',
            'dry_run' => 'nullable|boolean',
        ]);

        if ($v['confirm'] !== 'SMOKE') {
            return $this->error('烟雾弹需要 confirm=SMOKE 才会执行', 403);
        }

        $args = ['--limit' => $v['limit'] ?? 200];
        if (!empty($v['order'])) $args['--order'] = $v['order'];
        if (!empty($v['dry_run'])) $args['--dry-run'] = true;

        $this->record($request->user()->id ?? null, 'tick', $v['order'] ?? 'all', $args);

        $code = Artisan::call('shop:orders-tick', $args);
        $output = trim(Artisan::output());

        return $this->success([
            'exit_code' => $code,
            'output'    => $output,
        ], '已推进一次订单时间状态');
    }

    /** 烟雾弹执行记录（最近的先） */
    public function runs(Request $request)
    {
        if (!DB::getSchemaBuilder()->hasTable('smoke_runs')) {
            return $this->success(['list' => [], 'total' => 0, 'note' => 'smoke_runs 表未创建，先跑迁移']);
        }

        $page  = max(1, (int) $request->input('page', 1));
        $limit = min(100, max(1, (int) $request->input('limit', 20)));
        $action = $request->input('action');

        $q = DB::table('smoke_runs');
        if ($action) $q->where('action', $action);

        $total = (clone $q)->count();
        $list  = $q->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)->get();

        // 按动作汇总，方便一眼看出各链路点火过几次
        $summary = DB::table('smoke_runs')
            ->selectRaw('action, count(*) as times, max(created_at) as last_at')
            ->groupBy('action')
            ->orderByDesc('times')
            ->get();

        return $this->success([
            'list'    => $list,
            'total'   => $total,
            'page'    => $page,
            'limit'   => $limit,
            'summary' => $summary,
        ]);
    }

    protected function record(?int $operatorId, string $action, string $target, array $payload = [], string $result = 'ok', ?string $message = null)
    {
        try {
            DB::table('smoke_runs')->insert([
                'action'      => $action,
                'target'      => $target,
                'payload'     => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'result'      => $result,
                'message'     => $message,
                'operator_id' => $operatorId,
                'created_at'  => Carbon::now(),
                'updated_at'  => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('smoke_runs 写入失败', [
                'action' => $action, 'target' => $target, 'error' => $e->getMessage(),
            ]);
        }
    }
}
