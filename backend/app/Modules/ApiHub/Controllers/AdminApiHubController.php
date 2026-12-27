<?php

namespace App\Modules\ApiHub\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\ApiHub\Services\ApiProber;
use App\Modules\ApiHub\Services\ApiRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 后台 · API 总成
 *
 * 一句话职责：把整站接口摆成一张台账，能一键同步、能逐条实测、能记账销账。
 *
 * 路由前缀 /api/v1/admin/apihub
 */
class AdminApiHubController extends BaseController
{
    /** 从路由表同步台账 */
    public function sync(ApiRegistry $registry)
    {
        $stat = $registry->sync();
        return $this->success($stat, "已同步：新增 {$stat['added']} 条，更新 {$stat['updated']} 条，台账共 {$stat['total']} 条");
    }

    /** 台账列表 */
    public function index(Request $request)
    {
        $q = DB::table('api_endpoints');

        if ($request->filled('module') && $request->module !== 'all') {
            $q->where('module', $request->module);
        }
        if ($request->filled('status') && $request->status !== '') {
            $q->where('status', (int) $request->status);
        }
        if ($request->filled('auth')) {
            $q->where('auth', $request->auth);
        }
        if ($request->filled('risk')) {
            $q->where('risk', (int) $request->risk);
        }
        if ($request->filled('keyword')) {
            $kw = '%' . $request->keyword . '%';
            $q->where(function ($w) use ($kw) {
                $w->where('uri', 'like', $kw)
                    ->orWhere('name', 'like', $kw)
                    ->orWhere('controller', 'like', $kw)
                    ->orWhere('action', 'like', $kw);
            });
        }

        $total = (clone $q)->count();
        $page  = max(1, (int) $request->input('page', 1));
        $limit = min(300, max(1, (int) $request->input('limit', 50)));

        $list = $q->orderBy('module')->orderBy('uri')->orderBy('method')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        return $this->success([
            'list'  => $list,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
            'stats' => $this->statRows(),
        ]);
    }

    /** 覆盖率统计（总数 + 分组） */
    public function stats()
    {
        return $this->success($this->statRows());
    }

    protected function statRows(): array
    {
        $overall = DB::table('api_endpoints')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status=1 then 1 else 0 end) as passed')
            ->selectRaw('sum(case when status=2 then 1 else 0 end) as failed')
            ->selectRaw('sum(case when status=3 then 1 else 0 end) as skipped')
            ->selectRaw('sum(case when status=0 then 1 else 0 end) as untested')
            ->selectRaw("sum(case when level='need_data' then 1 else 0 end) as need_data")
            ->selectRaw("sum(case when level='need_auth' then 1 else 0 end) as need_auth")
            ->selectRaw("sum(case when level='blocked' then 1 else 0 end) as blocked")
            ->selectRaw('sum(case when is_write=0 then 1 else 0 end) as read_cnt')
            ->selectRaw('sum(case when is_write=1 then 1 else 0 end) as write_cnt')
            ->first();

        $total = (int) ($overall->total ?? 0);
        $passed = (int) ($overall->passed ?? 0);

        $byModule = DB::table('api_endpoints')
            ->select('module')
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when status=1 then 1 else 0 end) as passed')
            ->selectRaw('sum(case when status=2 then 1 else 0 end) as failed')
            ->selectRaw('sum(case when status=0 then 1 else 0 end) as untested')
            ->groupBy('module')
            ->orderByDesc('total')
            ->get();

        return [
            'total'    => $total,
            'passed'   => $passed,
            'failed'   => (int) ($overall->failed ?? 0),
            'skipped'  => (int) ($overall->skipped ?? 0),
            'untested' => (int) ($overall->untested ?? 0),
            'need_data' => (int) ($overall->need_data ?? 0),
            'need_auth' => (int) ($overall->need_auth ?? 0),
            'blocked'   => (int) ($overall->blocked ?? 0),
            'reads'     => (int) ($overall->read_cnt ?? 0),
            'writes'    => (int) ($overall->write_cnt ?? 0),
            'coverage' => $total > 0 ? round($passed / $total * 100, 1) : 0.0,
            'modules'  => $byModule,
        ];
    }

    /** 单条实测 */
    public function test(Request $request)
    {
        $request->validate([
            'id'          => 'required|integer',
            'allow_write' => 'sometimes|boolean',
            'confirm'     => 'sometimes|boolean',
            'payload'     => 'sometimes|nullable|array',
            'save_payload' => 'sometimes|boolean',
            'as_user'     => 'sometimes|nullable|integer',
            'as_role'     => 'sometimes|nullable|in:admin,user,merchant,ceo',
        ]);

        $ep = DB::table('api_endpoints')->where('id', $request->id)->first();
        if (!$ep) {
            return $this->error('台账里没有这条接口', 404);
        }

        // 危险接口（删除/退款/清空）默认不跑；必须显式带 confirm=true 才执行
        if ((int) $ep->risk === 2 && !$request->boolean('confirm', false)) {
            return $this->error('危险接口：请传 confirm=true 表示已确认要真实执行', 403);
        }

        // 退出登录类接口会吊销「当前这把 token」：不指定 as_user 时执行会把自己踢下线，
        // 后面所有探测全变 401。必须指定一个会员身份来测。
        if (str_contains($ep->uri, 'logout') && !$request->filled('as_user')) {
            return $this->error('退出登录接口会吊销当前 token，请指定 as_user 用会员身份测', 403);
        }

        $payload = $request->input('payload');
        if (is_array($payload) && $request->boolean('save_payload', false)) {
            DB::table('api_endpoints')->where('id', $ep->id)->update([
                'payload'    => $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
                'updated_at' => now(),
            ]);
        }

        // 会员态接口不能拿管理员 token 测：指定 as_user 时临时签发一个会员 token
        $auth = $this->resolveToken($request);
        $token = $auth['token'];

        $prober = new ApiProber($request->getSchemeAndHttpHost());
        $result = $prober->probe($ep, $token, (bool) $request->input('allow_write', false), is_array($payload) ? $payload : null, $request->boolean('confirm', false), $auth['headers']);
        $prober->record($ep->id, $ep->method, $ep->uri, $result);
        $this->dropTmpToken($auth['tmp_id'], $auth['ceo_tmp']);

        return $this->success([
            'ok'      => $result['ok'],
            'level'   => $result['level'] ?? null,
            'code'    => $result['code'],
            'ms'      => $result['ms'],
            'message' => $result['message'],
            'body'    => mb_substr($result['body'], 0, 2000),
        ], $result['ok'] ? '通过' : '未通过');
    }

    /**
     * 决定这次探测用谁的身份
     *
     * - as_user=会员id：现签一个会员 token
     * - as_role=merchant：取第一个已绑定店铺的用户，按商户态探 /merchant/* 接口
     * - as_role=ceo：开一条 1 小时有效的 CEO 会话，带 X-CEO-Token 探 CEO 编辑通道
     * - 其余：沿用当前管理员的 token
     *
     * 临时 token 与临时 CEO 会话探测结束必须回收，不许在库里堆。
     *
     * @return array{token:?string,tmp_id:?int,headers:array,ceo_tmp:?string,role:string}
     */
    protected function resolveToken(Request $request): array
    {
        $role = (string) $request->input('as_role', '');

        // 1) 明确指定会员 id
        $asUser = $request->input('as_user');
        if ($asUser) {
            $user = \App\Models\User::find((int) $asUser);
            if ($user) {
                $new = $user->createToken('apihub-probe-as-' . $asUser);
                return ['token' => $new->plainTextToken, 'tmp_id' => $new->accessToken->id, 'headers' => [], 'ceo_tmp' => null, 'role' => 'user'];
            }
        }

        // 2) 会员态：未指定 as_user 时自动取一个可用会员（优先内部测试号）
        if ($role === 'user' && !$asUser) {
            $probe = DB::table('users')
                ->whereNotNull('account')->where('account', '<>', '')
                ->orderByRaw("case when remark like '%测试%' then 0 else 1 end")
                ->orderBy('id')
                ->first();
            if ($probe) {
                $user = \App\Models\User::find($probe->id);
                if ($user) {
                    $new = $user->createToken('apihub-probe-member-' . $user->id);
                    return ['token' => $new->plainTextToken, 'tmp_id' => $new->accessToken->id, 'headers' => [], 'ceo_tmp' => null, 'role' => 'user'];
                }
            }
        }

        // 3) 商户态：走真实商户登录接口拿 token（最贴近客户实际路径），拿不到再退回绑店铺用户直签
        if ($role === 'merchant') {
            $cred = $this->probeMerchantCredential();
            if ($cred) {
                try {
                    $res = \Illuminate\Support\Facades\Http::timeout(10)->acceptJson()
                        ->post(rtrim((string) config('app.url'), '/') . '/api/v1/merchant/login', $cred);
                    $plain = (string) ($res->json('data.token') ?? '');
                    if ($plain !== '' && str_contains($plain, '|')) {
                        $id = (int) explode('|', $plain)[0];
                        return ['token' => $plain, 'tmp_id' => $id, 'headers' => [], 'ceo_tmp' => null, 'role' => 'merchant'];
                    }
                } catch (\Throwable $e) {
                    // 落到下面的直签
                }
            }
            $uid = (int) DB::table('shops')->orderBy('id')->value('user_id');
            $user = $uid ? \App\Models\User::find($uid) : null;
            if ($user) {
                $new = $user->createToken('apihub-probe-merchant-' . $uid);
                return ['token' => $new->plainTextToken, 'tmp_id' => $new->accessToken->id, 'headers' => [], 'ceo_tmp' => null, 'role' => 'merchant'];
            }
        }

        // 4) CEO 态：不存明文密码，直接开一条临时会话，探测完删掉
        if ($role === 'ceo') {
            $ceoToken = 'apihub-' . bin2hex(random_bytes(16));
            DB::table('ceo_edit_sessions')->insert([
                'token'      => $ceoToken,
                'expires_at' => now()->addHour(),
                'created_at' => now(),
            ]);
            return ['token' => $request->bearerToken(), 'tmp_id' => null, 'headers' => ['X-CEO-Token' => $ceoToken], 'ceo_tmp' => $ceoToken, 'role' => 'ceo'];
        }

        return ['token' => $request->bearerToken(), 'tmp_id' => null, 'headers' => [], 'ceo_tmp' => null, 'role' => 'admin'];
    }

    /** 探测用商户账号：优先取 settings 里的 apihub_probe_merchant（JSON），否则用内置测试商户 */
    protected function probeMerchantCredential(): ?array
    {
        $raw = DB::table('settings')->where('name', 'apihub_probe_merchant')->value('value');
        if ($raw) {
            $decoded = json_decode((string) $raw, true);
            if (is_array($decoded) && !empty($decoded['username']) && !empty($decoded['password'])) {
                return ['username' => (string) $decoded['username'], 'password' => (string) $decoded['password']];
            }
        }
        // 内置测试商户（后台可随时用 settings.apihub_probe_merchant 覆盖）
        return ['username' => '', 'password' => ''];
    }

    /** 探测结束后回收临时 token 与临时 CEO 会话 */
    protected function dropTmpToken(?int $id, ?string $ceoToken = null): void
    {
        if ($id) {
            DB::table('personal_access_tokens')->where('id', $id)->delete();
        }
        if ($ceoToken) {
            DB::table('ceo_edit_sessions')->where('token', $ceoToken)->delete();
        }
    }

    /**
     * 批量实测
     * 默认只跑「未验证 + GET + 低风险」的接口，最多 60 条，防止一次把服务器打满。
     */
    public function batch(Request $request)
    {
        $request->validate([
            'module'      => 'sometimes|nullable|string',
            'only_untested' => 'sometimes|boolean',
            'limit'       => 'sometimes|integer|min:1|max:200',
            'allow_write' => 'sometimes|boolean',
            'confirm'     => 'sometimes|boolean',
            'include_risk2' => 'sometimes|boolean',
            'as_user'     => 'sometimes|nullable|integer',
            'as_role'     => 'sometimes|nullable|in:admin,user,merchant,ceo',
            'auth'        => 'sometimes|nullable|in:admin,user,merchant,public',
            'concurrency' => 'sometimes|integer|min:1|max:20',
        ]);

        // 默认只跑非危险接口；只有显式 confirm + include_risk2 才碰删除/退款类
        $confirmed = $request->boolean('confirm', false);
        $q = DB::table('api_endpoints');
        if (!($confirmed && $request->boolean('include_risk2', false))) {
            $q->where('risk', '<', 2);
        }

        // 批量绝不碰「退出登录」：它会把当前这批请求用的 token 吊销，
        // 后面的接口就全变 401，等于自己把自己踢出局。
        $q->where('uri', 'not like', '%logout%');

        if ($request->filled('module') && $request->module !== 'all') {
            $q->where('module', $request->module);
        }
        if ($request->filled('auth')) {
            $q->where('auth', $request->auth);
        }
        if ($request->boolean('only_untested', true)) {
            $q->where('status', 0);
        }
        if (!$request->boolean('allow_write', false)) {
            $q->where('is_write', 0);
        }

        $limit = (int) $request->input('limit', 40);
        $rows = $q->orderBy('module')->orderBy('uri')->limit($limit)->get();

        $prober = new ApiProber($request->getSchemeAndHttpHost());
        $auth = $this->resolveToken($request);
        $token = $auth['token'];
        $allowWrite = $request->boolean('allow_write', false);
        $concurrency = (int) $request->input('concurrency', 3);

        $pass = 0;
        $fail = 0;
        $skip = 0;
        $details = [];

        // 并发探测：每批 concurrency 条同时发出，整批耗时从「条数 × 单条」降到「条数 ÷ 并发」
        $results = $prober->probeBatch($rows, $token, $allowWrite, $confirmed, $auth['headers'], $concurrency);

        foreach ($rows as $ep) {
            $result = $results[(int) $ep->id] ?? ['ok' => false, 'level' => 'failed', 'code' => null, 'ms' => 0, 'message' => '未执行', 'body' => ''];
            $prober->record($ep->id, $ep->method, $ep->uri, $result);

            $level = $result['level'] ?? 'failed';
            if ($level === 'passed') {
                $pass++;
            } elseif ($level === 'failed') {
                $fail++;
            } else {
                $skip++;
            }

            $details[] = [
                'id'      => $ep->id,
                'method'  => $ep->method,
                'uri'     => $ep->uri,
                'ok'      => $result['ok'],
                'level'   => $level,
                'code'    => $result['code'],
                'ms'      => $result['ms'],
                'message' => $result['message'],
            ];
        }

        $this->dropTmpToken($auth['tmp_id'], $auth['ceo_tmp']);

        return $this->success([
            'tested'      => count($rows),
            'passed'      => $pass,
            'failed'      => $fail,
            'skipped'     => $skip,
            'role'        => $auth['role'],
            'concurrency' => $concurrency,
            'details'     => $details,
        ], "实测 " . count($rows) . " 条：通过 {$pass}，报错 {$fail}，需人工 {$skip}");
    }

    /** 人工销账 / 备注 / 重置 */
    public function update(Request $request, $id)
    {
        $ep = DB::table('api_endpoints')->where('id', $id)->first();
        if (!$ep) {
            return $this->error('台账里没有这条接口', 404);
        }

        $v = $request->validate([
            'status'  => 'sometimes|integer|in:0,1,2,3',
            'level'   => 'sometimes|nullable|in:passed,failed,need_data,need_auth,throttled,blocked',
            'note'    => 'sometimes|nullable|string|max:255',
            'payload' => 'sometimes|nullable|string',
            'test_as' => 'sometimes|nullable|in:admin,user,merchant,public',
        ]);

        $v['updated_at'] = now();
        DB::table('api_endpoints')->where('id', $id)->update($v);

        return $this->success(null, '已更新');
    }

    /** 执行历史 */
    public function runs(Request $request)
    {
        $q = DB::table('api_test_runs');
        if ($request->filled('endpoint_id')) {
            $q->where('endpoint_id', $request->endpoint_id);
        }
        if ($request->filled('only_failed')) {
            $q->where('ok', 0);
        }

        $total = (clone $q)->count();
        $limit = min(200, max(1, (int) $request->input('limit', 30)));
        $page  = max(1, (int) $request->input('page', 1));

        $list = $q->orderBy('id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    /**
     * 闭环测试汇总（对外验收用）
     * GET /api/v1/admin/apihub/loop-summary?run_id=xxx
     */
    public function loopSummary(Request $request)
    {
        if (!\Schema::hasTable('api_loop_results')) {
            return $this->success(['run_id' => null, 'total' => 0, 'closed' => 0, 'partial' => 0, 'skipped' => 0, 'fail' => 0]);
        }

        $runId = $request->input('run_id');
        if (!$runId) {
            // 默认取「覆盖条数最多」的那一批，避免单模块小批次盖掉全量批次
            $runId = DB::table('api_loop_results')
                ->select('run_id')
                ->selectRaw('count(*) as c')
                ->groupBy('run_id')
                ->orderByDesc('c')
                ->orderByDesc('run_id')
                ->value('run_id');
        }

        $byResult = DB::table('api_loop_results')
            ->where('run_id', $runId)
            ->selectRaw('result, count(*) as c')
            ->groupBy('result')
            ->pluck('c', 'result');

        $byModule = DB::table('api_loop_results as l')
            ->leftJoin('api_endpoints as e', 'e.id', '=', 'l.endpoint_id')
            ->where('l.run_id', $runId)
            ->selectRaw('e.module as module, count(*) as total, sum(l.result = "closed") as closed, sum(l.result = "partial") as partial, sum(l.result = "skipped") as skipped')
            ->groupBy('e.module')
            ->orderByDesc('total')
            ->get();

        $runs = DB::table('api_loop_results')
            ->select('run_id')
            ->selectRaw('count(*) as total, min(created_at) as started_at')
            ->groupBy('run_id')
            ->orderByDesc('started_at')
            ->limit(10)
            ->get();

        $total = (int) $byResult->sum();
        $closed = (int) ($byResult['closed'] ?? 0);

        return $this->success([
            'run_id'           => $runId,
            'total'            => $total,
            'closed'           => $closed,
            'partial'          => (int) ($byResult['partial'] ?? 0),
            'skipped'          => (int) ($byResult['skipped'] ?? 0),
            'fail'             => (int) ($byResult['fail'] ?? 0),
            'closed_rate'      => $total > 0 ? round($closed / $total * 100, 2) : 0,
            'ledger_total'     => DB::table('api_endpoints')->count(),
            'by_module'        => $byModule,
            'recent_runs'      => $runs,
        ]);
    }

    /**
     * 闭环测试明细（对外验收用）
     * GET /api/v1/admin/apihub/loop-results?run_id=&result=&module=&keyword=&page=&limit=
     */
    public function loopResults(Request $request)
    {
        if (!\Schema::hasTable('api_loop_results')) {
            return $this->success(['list' => [], 'total' => 0, 'page' => 1, 'limit' => 20]);
        }

        $runId = $request->input('run_id');
        if (!$runId) {
            // 默认取「覆盖条数最多」的那一批，避免单模块小批次盖掉全量批次
            $runId = DB::table('api_loop_results')
                ->select('run_id')
                ->selectRaw('count(*) as c')
                ->groupBy('run_id')
                ->orderByDesc('c')
                ->orderByDesc('run_id')
                ->value('run_id');
        }

        $q = DB::table('api_loop_results as l')
            ->leftJoin('api_endpoints as e', 'e.id', '=', 'l.endpoint_id')
            ->where('l.run_id', $runId)
            ->select('l.id', 'l.run_id', 'l.endpoint_id', 'l.result', 'l.code', 'l.note', 'l.created_at',
                'e.module', 'e.method', 'e.uri', 'e.auth', 'e.is_write');

        if ($request->filled('result')) {
            $q->where('l.result', $request->input('result'));
        }
        if ($request->filled('module')) {
            $q->where('e.module', $request->input('module'));
        }
        if ($request->filled('keyword')) {
            $kw = $request->input('keyword');
            $q->where(function ($w) use ($kw) {
                $w->where('e.uri', 'like', '%' . $kw . '%')->orWhere('l.note', 'like', '%' . $kw . '%');
            });
        }

        $total = (clone $q)->count();
        $limit = min(500, max(1, (int) $request->input('limit', 50)));
        $page  = max(1, (int) $request->input('page', 1));

        $list = $q->orderByRaw("field(l.result,'fail','partial','skipped','closed')")
            ->orderBy('l.endpoint_id')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        return $this->success([
            'run_id' => $runId,
            'list'   => $list,
            'total'  => $total,
            'page'   => $page,
            'limit'  => $limit,
        ]);
    }

    /** 模块清单（供筛选下拉） */
    public function modules()
    {
        $rows = DB::table('api_endpoints')
            ->selectRaw('count(*) as total')
            ->groupBy('module')
            ->orderByDesc('total')
            ->get();

        return $this->success($rows);
    }
}
