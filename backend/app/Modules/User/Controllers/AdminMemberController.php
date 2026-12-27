<?php

namespace App\Modules\User\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 后台 · 会员中心
 *
 * 与旧的 AdminUserController 的区别：
 *  - 旧的是「通用用户 CRUD」，只读写 users 表；
 *  - 这里是「会员板块」，把会员当成资产来管：来源、消费、登录轨迹、备注标签、处置动作。
 *
 * 路由挂在 app/Modules/User/Routes/admin.php，前缀 /api/v1/admin/members
 */
class AdminMemberController extends BaseController
{
    /** 会员列表 */
    public function index(Request $request)
    {
        $q = DB::table('users as u')
            ->leftJoin('user_levels as l', 'u.level_id', '=', 'l.id')
            ->select(
                'u.id', 'u.nickname', 'u.avatar', 'u.mobile', 'u.email', 'u.account',
                'u.level_id', 'u.status', 'u.is_blacklisted', 'u.balance', 'u.points',
                'u.total_consumption', 'u.invite_code', 'u.register_ip', 'u.source',
                'u.remark', 'u.tags', 'u.created_at', 'u.last_login_at',
                'l.name as level_name'
            );

        $this->applyFilters($q, $request);

        $total = (clone $q)->count();
        $page  = max(1, (int) $request->input('page', 1));
        $limit = min(200, max(1, (int) $request->input('limit', 20)));

        $list = $q->orderBy('u.id', 'desc')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        return $this->success([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            'stats' => $this->stats(),
        ]);
    }

    /**
     * 会员列表筛选条件（列表与导出共用，保证导出的就是看到的）
     *
     * @param  \Illuminate\Database\Query\Builder  $q  必须已带 users as u / user_levels as l 别名
     */
    protected function applyFilters($q, Request $request): void
    {
        if ($request->filled('keyword')) {
            $kw = '%' . $request->keyword . '%';
            $q->where(function ($w) use ($kw) {
                $w->where('u.nickname', 'like', $kw)
                    ->orWhere('u.mobile', 'like', $kw)
                    ->orWhere('u.email', 'like', $kw)
                    ->orWhere('u.account', 'like', $kw);
            });
        }
        if ($request->filled('status') && $request->status !== '') {
            $q->where('u.status', (int) $request->status);
        }
        if ($request->filled('level_id')) {
            $q->where('u.level_id', (int) $request->level_id);
        }
        if ($request->filled('has_mobile')) {
            $request->has_mobile == 1
                ? $q->whereNotNull('u.mobile')->where('u.mobile', '<>', '')
                : $q->where(function ($w) { $w->whereNull('u.mobile')->orWhere('u.mobile', ''); });
        }
        if ($request->filled('tags')) {
            $q->where('u.tags', 'like', '%' . $request->tags . '%');
        }
        if ($request->filled('has_email')) {
            $request->has_email == 1
                ? $q->whereNotNull('u.email')->where('u.email', '<>', '')
                : $q->where(function ($w) { $w->whereNull('u.email')->orWhere('u.email', ''); });
        }
        if ($request->filled('paid')) {
            $request->paid == 1
                ? $q->where('u.total_consumption', '>', 0)
                : $q->where('u.total_consumption', '<=', 0);
        }
        if ($request->filled('start_time')) {
            $q->where('u.created_at', '>=', $request->start_time);
        }
        if ($request->filled('end_time')) {
            $q->where('u.created_at', '<=', $request->end_time . ' 23:59:59');
        }
    }

    /**
     * 导出会员 CSV（按当前筛选，最多 5 万条）
     *
     * 加 UTF-8 BOM，否则 Excel 打开中文是乱码。
     */
    public function export(Request $request)
    {
        $q = DB::table('users as u')
            ->leftJoin('user_levels as l', 'u.level_id', '=', 'l.id')
            ->select(
                'u.id', 'u.nickname', 'u.mobile', 'u.email', 'u.account',
                'u.balance', 'u.points', 'u.total_consumption', 'u.status', 'u.is_blacklisted',
                'u.tags', 'u.remark', 'u.register_ip', 'u.created_at', 'u.last_login_at',
                'l.name as level_name'
            );

        $this->applyFilters($q, $request);

        $rows = $q->orderBy('u.id', 'desc')->limit(50000)->get();

        $csv = "\xEF\xBB\xBF";
        $csv .= "ID,昵称,手机号,邮箱,登录账号,等级,累计消费,积分,余额,状态,黑名单,标签,备注,注册IP,注册时间,最近登录\n";

        $esc = function ($v) {
            $v = (string) $v;
            // 防 CSV 公式注入：Excel 会把 = + - @ 开头的单元格当公式执行
            if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'], true)) {
                $v = "'" . $v;
            }
            return '"' . str_replace('"', '""', $v) . '"';
        };

        foreach ($rows as $r) {
            $csv .= implode(',', [
                $r->id,
                $esc($r->nickname),
                $esc($r->mobile),
                $esc($r->email),
                $esc($r->account),
                $esc($r->level_name ?: '普通会员'),
                $esc($r->total_consumption),
                $esc($r->points),
                $esc($r->balance),
                $esc((int) $r->status === 1 ? '正常' : '停用'),
                $esc((int) $r->is_blacklisted === 1 ? '是' : '否'),
                $esc($r->tags),
                $esc($r->remark),
                $esc($r->register_ip),
                $esc($r->created_at),
                $esc($r->last_login_at),
            ]) . "\n";
        }

        $filename = 'members-' . date('YmdHis') . '.csv';

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store',
        ]);
    }

    /** 会员总览统计 */
    public function stats()
    {
        return [
            'total'        => DB::table('users')->count(),
            'today_new'    => DB::table('users')->whereDate('created_at', date('Y-m-d'))->count(),
            'week_new'     => DB::table('users')->where('created_at', '>=', now()->subDays(7))->count(),
            'active'       => DB::table('users')->where('status', 1)->count(),
            'disabled'     => DB::table('users')->where('status', 0)->count(),
            'blacklisted'  => DB::table('users')->where('is_blacklisted', 1)->count(),
            'with_mobile'  => DB::table('users')->whereNotNull('mobile')->where('mobile', '<>', '')->count(),
            'with_email'   => DB::table('users')->whereNotNull('email')->count(),
            'paid_users'   => DB::table('users')->where('total_consumption', '>', 0)->count(),
            'total_income' => round((float) DB::table('users')->sum('total_consumption'), 2),
            'login_7d'     => DB::table('user_login_logs')
                ->where('result', 'success')
                ->where('created_at', '>=', now()->subDays(7))
                ->distinct()
                ->count('user_id'),
            // 等级分布，页面直接画占比条，不用再拉一次列表
            'level_dist'   => DB::table('users as u')
                ->leftJoin('user_levels as l', 'u.level_id', '=', 'l.id')
                ->selectRaw('coalesce(l.name, "普通会员") as name, count(*) as cnt')
                ->groupBy('l.id', 'l.name')
                ->orderByDesc('cnt')
                ->get(),
        ];
    }

    /** 会员详情 */
    public function show($id)
    {
        $user = DB::table('users as u')
            ->leftJoin('user_levels as l', 'u.level_id', '=', 'l.id')
            ->select('u.*', 'l.name as level_name')
            ->where('u.id', $id)
            ->first();

        if (!$user) {
            return $this->error('会员不存在', 404);
        }

        $orderAgg = DB::table('orders')
            ->where('user_id', $id)
            ->selectRaw('count(*) as cnt, coalesce(sum(total_amount),0) as amount')
            ->first();

        $paidAgg = DB::table('orders')
            ->where('user_id', $id)
            ->whereIn('status', [2, 3, 4])
            ->selectRaw('count(*) as cnt, coalesce(sum(total_amount),0) as amount')
            ->first();

        $orders = DB::table('orders')
            ->where('user_id', $id)
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get(['id', 'order_no', 'total_amount', 'status', 'created_at', 'pay_time']);

        $logins = DB::table('user_login_logs')
            ->where('user_id', $id)
            ->orWhere('account', $user->mobile)
            ->orderBy('id', 'desc')
            ->limit(15)
            ->get();

        $lastPayments = DB::table('payments')
            ->whereIn('order_no', DB::table('orders')->where('user_id', $id)->pluck('order_no'))
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get();

        return $this->success([
            'user'          => $user,
            'order_count'   => (int) ($orderAgg->cnt ?? 0),
            'order_amount'  => round((float) ($orderAgg->amount ?? 0), 2),
            'paid_count'    => (int) ($paidAgg->cnt ?? 0),
            'paid_amount'   => round((float) ($paidAgg->amount ?? 0), 2),
            'orders'        => $orders,
            'logins'        => $logins,
            'payments'      => $lastPayments,
            'patterns_bought' => $this->patternCount($id),
        ]);
    }

    /** 该会员买过的图案数量 */
    protected function patternCount($userId): int
    {
        try {
            return (int) DB::table('order_items as i')
                ->join('orders as o', 'i.order_id', '=', 'o.id')
                ->where('o.user_id', $userId)
                ->whereIn('o.status', [2, 3, 4])
                ->distinct()
                ->count('i.product_id');
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** 修改会员资料（备注 / 标签 / 等级 / 昵称 / 状态） */
    public function update($id, Request $request)
    {
        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return $this->error('会员不存在', 404);
        }

        $v = $request->validate([
            'nickname'       => 'sometimes|nullable|string|max:50',
            'remark'         => 'sometimes|nullable|string|max:255',
            'tags'           => 'sometimes|nullable|string|max:255',
            'level_id'       => 'sometimes|integer|min:0',
            'status'         => 'sometimes|integer|in:0,1',
            'is_blacklisted' => 'sometimes|integer|in:0,1',
        ]);

        if (empty($v)) {
            return $this->error('没有需要更新的字段', 422);
        }

        $v['updated_at'] = now();
        DB::table('users')->where('id', $id)->update($v);

        return $this->success(null, '已保存');
    }

    /** 停用 / 启用 / 拉黑 / 解黑 */
    public function status($id, Request $request)
    {
        $request->validate([
            'action' => 'required|string|in:enable,disable,blacklist,unblacklist',
        ]);

        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return $this->error('会员不存在', 404);
        }

        $patch = ['updated_at' => now()];
        switch ($request->action) {
            case 'enable':
                $patch['status'] = 1;
                break;
            case 'disable':
                $patch['status'] = 0;
                break;
            case 'blacklist':
                $patch['is_blacklisted'] = 1;
                $patch['status'] = 0;
                break;
            case 'unblacklist':
                $patch['is_blacklisted'] = 0;
                $patch['status'] = 1;
                break;
        }

        DB::table('users')->where('id', $id)->update($patch);

        // 停用/拉黑时踢掉所有登录态，避免已登录会话继续下单
        if (($patch['status'] ?? 1) === 0) {
            try {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', 'App\\Models\\User')
                    ->where('tokenable_id', $id)
                    ->delete();
            } catch (\Throwable $e) {
                // 表不存在时忽略
            }
        }

        return $this->success(['status' => $patch['status'] ?? $user->status], '已处理');
    }

    /** 管理员重置会员密码（会员忘记密码时的人工通道） */
    public function resetPassword($id, Request $request)
    {
        $request->validate(['password' => 'required|string|min:6|max:64']);

        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return $this->error('会员不存在', 404);
        }

        DB::table('users')->where('id', $id)->update([
            'password'   => Hash::make($request->password),
            'updated_at' => now(),
        ]);

        try {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', 'App\\Models\\User')
                ->where('tokenable_id', $id)
                ->delete();
        } catch (\Throwable $e) {
        }

        return $this->success(null, '密码已重置，该会员需重新登录');
    }

    /** 登录轨迹（分页） */
    public function logins($id, Request $request)
    {
        $user = DB::table('users')->where('id', $id)->first();
        if (!$user) {
            return $this->error('会员不存在', 404);
        }

        $limit = min(200, max(1, (int) $request->input('limit', 20)));
        $page  = max(1, (int) $request->input('page', 1));

        $q = DB::table('user_login_logs')
            ->where(function ($w) use ($user) {
                $w->where('user_id', $user->id);
                if (!empty($user->mobile)) {
                    $w->orWhere('account', $user->mobile);
                }
                if (!empty($user->email)) {
                    $w->orWhere('account', $user->email);
                }
            });

        $total = (clone $q)->count();
        $list = $q->orderBy('id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    /** 近 30 天新增会员曲线 */
    public function trend(Request $request)
    {
        $days = min(90, max(7, (int) $request->input('days', 30)));

        $rows = DB::table('users')
            ->where('created_at', '>=', now()->subDays($days)->startOfDay())
            ->selectRaw('DATE(created_at) as d, count(*) as c')
            ->groupBy('d')
            ->pluck('c', 'd');

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = now()->subDays($i)->format('Y-m-d');
            $out[] = ['date' => $d, 'count' => (int) ($rows[$d] ?? 0)];
        }

        return $this->success($out);
    }

    /**
     * 全局登录日志（跨会员）
     *
     * 支撑两件事：
     *   1. 运营查「谁在频繁试密码 / 谁一个 IP 挂了多个号」
     *   2. 会员反馈「登不上」时按手机号或 IP 反查
     *
     * 附带回 risk 汇总，页面上直接看异常，不用自己数。
     */
    public function loginLogs(Request $request)
    {
        $limit = min(200, max(1, (int) $request->input('limit', 20)));
        $page  = max(1, (int) $request->input('page', 1));

        $q = DB::table('user_login_logs as g')
            ->leftJoin('users as u', 'g.user_id', '=', 'u.id')
            ->select('g.*', 'u.nickname', 'u.status as user_status', 'u.is_blacklisted');

        if ($request->filled('keyword')) {
            $kw = '%' . $request->keyword . '%';
            $q->where(function ($w) use ($kw) {
                $w->where('g.account', 'like', $kw)
                    ->orWhere('g.ip', 'like', $kw)
                    ->orWhere('u.nickname', 'like', $kw);
            });
        }
        if ($request->filled('result') && $request->result !== '') {
            $q->where('g.result', $request->result);
        }
        if ($request->filled('channel') && $request->channel !== '') {
            $q->where('g.channel', $request->channel);
        }
        if ($request->filled('ip')) {
            $q->where('g.ip', $request->ip);
        }
        if ($request->filled('start_time')) {
            $q->where('g.created_at', '>=', $request->start_time);
        }
        if ($request->filled('end_time')) {
            $q->where('g.created_at', '<=', $request->end_time . ' 23:59:59');
        }

        $total = (clone $q)->count();
        $list = $q->orderBy('g.id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            'risk'  => $this->loginRisk(),
        ]);
    }

    /**
     * 登录风控汇总（近 24 小时）
     *
     * - fail_24h：失败/拦截/限频总次数
     * - top_accounts：失败次数最多的账号（同一账号被反复试）
     * - top_ips：挂在同一 IP 下的不同账号数（批量注册/撞库特征）
     */
    protected function loginRisk(): array
    {
        $since = now()->subDay();

        $fail = DB::table('user_login_logs')
            ->whereIn('result', ['fail', 'blocked', 'throttled'])
            ->where('created_at', '>=', $since)
            ->count();

        $topAccounts = DB::table('user_login_logs')
            ->whereIn('result', ['fail', 'blocked', 'throttled'])
            ->where('created_at', '>=', $since)
            ->selectRaw('account, count(*) as times, max(created_at) as last_at')
            ->groupBy('account')
            ->orderByDesc('times')
            ->limit(10)
            ->get();

        $topIps = DB::table('user_login_logs')
            ->where('created_at', '>=', $since)
            ->selectRaw('ip, count(distinct account) as accounts, count(*) as times')
            ->whereNotNull('ip')
            ->where('ip', '<>', '')
            ->groupBy('ip')
            ->havingRaw('count(distinct account) > 1')
            ->orderByDesc('accounts')
            ->limit(10)
            ->get();

        return [
            'fail_24h'     => $fail,
            'top_accounts' => $topAccounts,
            'top_ips'      => $topIps,
        ];
    }

    /**
     * 给会员发站内通知（后台 → 会员中心）
     *
     * body:
     *  - title / content   必填
     *  - type              默认 admin
     *  - user_ids          显式指定会员（优先）
     *  - all=1             按当前列表筛选条件群发（复用 applyFilters，与列表口径一致）
     *  - dry_run=1         只报命中人数，不落库
     */
    public function notify(Request $request)
    {
        $request->validate([
            'title'   => 'required|string|max:100',
            'content' => 'required|string|max:1000',
            'type'    => 'nullable|string|max:20',
        ]);

        $q = DB::table('users as u')->where('u.status', 1);
        $ids = $request->input('user_ids');

        if (is_array($ids) && count($ids)) {
            $q->whereIn('u.id', array_map('intval', $ids));
        } elseif ($request->boolean('all')) {
            $this->applyFilters($q, $request);
        } else {
            return $this->error('请选择接收会员，或指定 all=1 按筛选群发');
        }

        $targets = $q->pluck('u.id')->all();
        if (!$targets) {
            return $this->error('当前条件下没有匹配的会员', 404);
        }

        if ($request->boolean('dry_run')) {
            return $this->success(['count' => count($targets), 'preview_ids' => array_slice($targets, 0, 20)]);
        }

        $now  = now();
        $type = $request->input('type', 'admin');
        $rows = [];
        foreach ($targets as $uid) {
            $rows[] = [
                'user_id'    => $uid,
                'title'      => $request->title,
                'content'    => $request->content,
                'type'       => $type,
                'is_read'    => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $sent = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('user_notifications')->insert($chunk);
            $sent += count($chunk);
        }

        return $this->success(['sent' => $sent], '已向 ' . $sent . ' 位会员发送消息');
    }

    /** 某会员的站内通知记录（后台查看送达与已读情况） */
    public function notifications($id, Request $request)
    {
        $page  = max(1, (int) $request->input('page', 1));
        $limit = min(100, max(1, (int) $request->input('limit', 20)));

        $q = DB::table('user_notifications')->where('user_id', (int) $id);
        $total  = (clone $q)->count();
        $unread = (clone $q)->where('is_read', 0)->count();
        $list   = $q->orderByDesc('id')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success([
            'list'         => $list,
            'total'        => $total,
            'unread_count' => $unread,
            'page'         => $page,
            'limit'        => $limit,
        ]);
    }
}
