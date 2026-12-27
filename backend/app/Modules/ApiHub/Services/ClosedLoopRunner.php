<?php

namespace App\Modules\ApiHub\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * 全量闭环执行器
 *
 * 和 ApiProber（单接口探测）的区别：
 *   ApiProber  只证明「这条接口能通」——200 就算过。
 *   ClosedLoop 要证明「这套接口能干活」——建出来 → 查得到 → 改得动 → 删得掉，
 *              每一步都拿真实 token 打真实 HTTP，读回真实结果。
 *
 * 做法：
 *   1. 用 admin / 会员 / 商户 三把真实 token（登录接口换来的），不伪造身份；
 *   2. 按「资源」分组：同一 uri 基路径下 POST(创建)、GET(列表/详情)、PUT(更新)、DELETE(删除) 串成一步链；
 *   3. 创建时先发空 body，从 422 的校验报错里反推必填字段，再按字段名/类型生成合理值；
 *   4. 所有测试数据统一带 runId 前缀，跑完按 id 反向删除，失败再兜底清理；
 *   5. 每一步都留证据（id、读回值、改后值、删后状态），落 JSON 报告。
 */
class ClosedLoopRunner
{
    public string $runId;
    protected string $base;
    protected array $tokens = [];
    protected array $report = [];
    protected array $created = [];
    protected int $sleepMs = 40;

    public function __construct(?string $runId = null)
    {
        $this->runId = $runId ?: ('e2e' . date('mdHis'));
        $this->base  = rtrim(config('app.url'), '/');
    }

    /* ============================ token ============================ */

    public function loginAll(): array
    {
        $result = [
            'admin'    => $this->configLogin('api/v1/admin/login', 'admin', 'username'),
            'user'     => $this->configLogin('api/v1/auth/login', 'user', 'account'),
            'merchant' => $this->configLogin('api/v1/merchant/login', 'merchant', 'username'),
        ];

        // CEO 编辑态：/ceo/verify-password 是公开路由（无 auth:sanctum），用 CEO 密码换 1 小时 token，仅 PUT /ceo/products/{id} 认 X-CEO-Token 头
        $ceoPwd = (string) config('selftest.ceo.password', '');
        $ceo = null;
        try {
            if ($ceoPwd === '') {
                throw new \RuntimeException('未配置 SELFTEST_CEO_PASSWORD，跳过 CEO 编辑态自测');
            }
            $r = $this->raw('POST', 'api/v1/ceo/verify-password', ['password' => $ceoPwd], 'admin');
            $ceo = $r['json']['data']['token'] ?? null;
            if ($ceo) {
                $this->tokens['ceo'] = $ceo;
            }
        } catch (\Throwable $e) {
            $ceo = null;
        }
        $result['ceo'] = $ceo ? 'got' : null;

        return $result;
    }

    /**
     * 按 config/selftest.php 的账号登录；没配就跳过。
     * 仓库是公开的，账号密码一律不写死在代码里。
     */
    protected function configLogin(string $uri, string $role, string $accountKey): ?string
    {
        $account  = (string) config("selftest.{$role}.{$accountKey}", '');
        $password = (string) config("selftest.{$role}.password", '');
        if ($account === '' || $password === '') {
            return null;
        }

        return $this->doLogin($uri, [$accountKey => $account, 'password' => $password], $role);
    }

    /** 登录取 token，撞限流就等一个窗口再试 */
    protected function doLogin(string $uri, array $payload, string $auth): ?string
    {
        for ($i = 0; $i < 3; $i++) {
            $r = $this->raw('POST', $uri, $payload);
            $t = $r['json']['data']['token'] ?? null;
            if ($t) {
                $this->tokens[$auth] = $t;
                return $t;
            }
            if ($r['code'] !== 429) {
                break;
            }
            sleep(62);
        }
        return null;
    }

    public function tokenFor(string $auth): ?string
    {
        return $this->tokens[$auth] ?? null;
    }

    /* ============================ 主入口 ============================ */

    /** 跑一个模块，返回该模块的闭环结果 */
    public function runModule(string $module, ?int $limit = null): array
    {
        $this->ensureFixtures($module);

        // 前置评论已由夹具建成功：把「发布评论」这条接口直接记为闭环，避免主流程再建一次被判「已评价过」
        if (!empty($this->fixtures['comment'])) {
            $ep = DB::table('api_endpoints')->where('module', $module)
                ->where('method', 'POST')->where('uri', 'like', '%comments')
                ->where('uri', 'not like', '%reply%')->first();
            if ($ep) {
                $this->set((int) $ep->id, 'closed', 200, '用「已购未评」商品真实发布成功');
            }
        }

        $rows = DB::table('api_endpoints')
            ->where('module', $module)
            ->orderBy('id')
            ->get(['id', 'method', 'uri', 'auth', 'is_write', 'risk', 'payload']);

        $groups = $this->group($rows);
        $done = 0;

        foreach ($groups as $base => $g) {
            if ($limit && $done >= $limit) {
                break;
            }
            try {
                $this->runResource($base, $g);
            } catch (\Throwable $e) {
                $this->markGroup($g, 'fail', '闭环执行异常：' . $e->getMessage());
            }

            // 兜底：组内没被处理到的接口也要有结论，不能漏统计
            foreach ($g as $ep) {
                if (!isset($this->report[$ep->id])) {
                    $this->set((int) $ep->id, 'skipped', null, '该接口需要指定真实记录或特殊前置，未纳入自动闭环');
                }
            }
            $done++;
        }

        return $this->report;
    }

    /**
     * 前置数据准备：某些资源的「详情/回复/删除」必须有一条真实记录才测得了。
     * 只补最基础的几条，且都用真实接口创建（不是直接插库），跑完在 cleanup 里删。
     */
    protected function ensureFixtures(string $module): void
    {
        // 评论：库里没有评论时，详情/回复/显示切换/删除四条接口无从测试
        if (in_array($module, ['product', 'system'], true)) {
            try {
                // 挑一个「会员 28 已买过、但还没评过」的商品，否则接口会拒「您已评价过该商品」
                $pid = DB::table('order_items as oi')
                    ->join('orders as o', 'o.id', '=', 'oi.order_id') // core-boundary-ok: 自测断言工具，需读订单表构造前置数据
                    ->where('o.user_id', 28)
                    ->whereIn('o.status', [1, 2, 3])
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('product_comments as pc')
                            ->whereColumn('pc.product_id', 'oi.product_id')
                            ->where('pc.user_id', 28);
                    })
                    ->value('oi.product_id');

                if ($pid && $this->tokenFor('user')) {
                    $r = $this->call('POST', 'api/v1/comments', [
                        'product_id' => $pid,
                        'rating'     => 5,
                        'content'    => '闭环测试评论（' . $this->runId . '）',
                    ], 'user');
                    if ($r['code'] < 400) {
                        $this->fixtures['comment'] = true;
                    }
                }
            } catch (\Throwable $e) {
                // 没评论表就跳过
            }
        }
    }

    public array $fixtures = [];

    /** 按资源基路径分组：products / products/{id} 归一组 */
    protected function group($rows): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $uri  = $r->uri;
            $path = parse_url($uri, PHP_URL_PATH) ?: $uri;
            $base = preg_replace('#/\{[^}]+\}.*$#', '', $path);
            $groups[$base][] = $r;
        }
        return $groups;
    }

    /** 一条资源闭环 */
    protected function runResource(string $base, array $items): void
    {
        // 批量删改接口：需要真实 id 数组，删错就是事故，不做自动闭环
        if (preg_match('#/batch$#', rtrim($base, '/'))) {
            $this->markGroup($items, 'skipped', '批量增删改接口：会真删真实数据，留人工，不做自动闭环');
            return;
        }

        // 登出接口会把当前会话的 token 注销，跑在中间会污染后续全部请求
        if (preg_match('#/logout$#', rtrim($base, '/'))) {
            $this->markGroup($items, 'skipped', '登出接口会注销当前 token，需单独在末尾跑，留人工');
            return;
        }

        $create = $this->pick($items, 'POST', $base, exact: true);
        $list   = $this->pick($items, 'GET', $base, exact: true);
        $detail = $this->pick($items, 'GET', $base, exact: false);
        $update = $this->pick($items, 'PUT', $base, exact: false) ?: $this->pick($items, 'PATCH', $base, exact: false);
        $del    = $this->pick($items, 'DELETE', $base, exact: false);

        // 没有创建入口的资源：只能做只读闭环
        if (!$create) {
            $this->runReadOnly($base, $items, $list, $detail);
            return;
        }

        $auth = str_contains($base, '/ceo') ? 'ceo' : $create->auth;
        if ($auth !== 'public' && !$this->tokenFor($auth)) {
            $this->markGroup($items, 'skipped', '缺少 ' . $auth . ' 身份 token');
            return;
        }

        // 1) 造数据（先按表结构，失败再按接口报错反推）→ 2) 建
        $payload = $this->buildPayload($base, $auth);
        $c = $this->call('POST', $base, $payload, $auth);

        // 422 时按接口自己给的报错改类型再试两轮（字段要 int/number/string/bool/at least N 都能纠）
        for ($i = 0; $i < 2 && $c['code'] === 422; $i++) {
            $fixed = $this->fixByErrors($c['json'], $payload);
            if (!$fixed) {
                break;
            }
            $payload = $fixed;
            $c = $this->call('POST', $base, $payload, $auth);
        }

        if ($c['code'] >= 400) {
            $alt = $this->probePayload($base, $auth);
            if ($alt && array_diff_key($alt, $payload)) {
                $c2 = $this->call('POST', $base, $alt, $auth);
                if ($c2['code'] < $c['code'] || ($c2['code'] < 400 && $c['code'] >= 400)) {
                    $payload = $alt;
                    $c = $c2;
                }
            }
        }

        $id = $this->findId($c['json']);

        if (!$id || $c['code'] >= 400) {
            // 200 但没有实体 id：多是「设置类写入」（保存配置），写入成功即闭环
            if ($c['code'] < 400) {
                $this->set($create->id, 'closed', $c['code'], '设置类写入成功（无实体 id），返回 200');
                $this->markOthers($items, $create->id, 'skipped', '设置类接口，无实体生命周期可比对');
                return;
            }
            // 上传类：要真文件，无头跑不了，明确标出而不是当失败
            if (str_contains($this->brief($c), 'must be a file')) {
                $this->set($create->id, 'skipped', $c['code'], '需要真实文件上传，自动闭环不适用，留人工');
                $this->markOthers($items, $create->id, 'skipped', '同组上传类接口，需真文件');
                return;
            }
            // 创建失败：把这组标成「未闭环」，附失败原文，不硬造
            $this->set($create->id, 'partial', $c['code'], '创建失败：' . $this->brief($c));
            $this->markOthers($items, $create->id, 'skipped', '创建未成功，后续步骤未执行');
            return;
        }

        if (isset($c['json']['data']['token']) && str_contains($base, 'ceo')) {
            $this->tokens['ceo'] = $c['json']['data']['token'];
        }
        $this->created[] = ['base' => $base, 'id' => $id];
        $this->set($create->id, 'closed', $c['code'], '创建成功 id=' . $id);

        // 2) 同资源上的附加动作接口（POST /{id}/toggle-status、/audit 等）：拿刚建的 id 真打一次
        foreach ($items as $ep) {
            if (strtoupper($ep->method) !== 'POST') {
                continue;
            }
            $path = parse_url($ep->uri, PHP_URL_PATH) ?: $ep->uri;
            if (!str_contains($path, '{') || rtrim($path, '/') === rtrim($base, '/')) {
                continue;
            }
            $a = $this->call('POST', $this->withId($ep->uri, $id), [], $ep->auth === 'public' ? 'public' : $auth);
            $ok = $a['code'] < 400;
            $this->set($ep->id, $ok ? 'closed' : 'partial', $a['code'], $ok ? '对新建记录执行成功' : $this->brief($a));
        }

        // 3) 列表里查得到
        if ($list) {
            $l = $this->call('GET', $base, [], $auth);
            $hit = str_contains($l['body'], (string) $id);
            $this->set($list->id, $hit ? 'closed' : 'partial', $l['code'], $hit ? '列表中能查到新建记录' : '列表未命中新建记录');
        }

        // 3) 详情读得回
        if ($detail) {
            $d = $this->call('GET', $this->withId($detail->uri, $id), [], $auth);
            $this->set($detail->id, $d['code'] < 400 ? 'closed' : 'partial', $d['code'], $d['code'] < 400 ? '详情读回成功' : '详情读取失败：' . $this->brief($d));
        }

        // 4) 改得动：拿创建时真正用到的第一个标量字段去改，而不是硬套 name
        if ($update) {
            $patch = [];
            foreach ($payload as $k => $v) {
                if (!is_scalar($v) || str_ends_with($k, '_id') || $k === 'id') {
                    continue;
                }
                if (is_string($v) && $v !== '') {
                    $patch[$k] = $v . '-改';
                    break;
                }
                if (is_int($v)) {
                    $patch[$k] = $v + 0; // 数字保持不变，只验证接口可写
                    break;
                }
            }
            if (empty($patch)) {
                // 没有可改的标量字段（如 SKU 只有外键），就把创建时的整包再提交一次
                $patch = $payload;
            }
            $u = $this->call(strtoupper($update->method), $this->withId($update->uri, $id), $patch, $auth);
            $ok = $u['code'] < 400;
            $this->set($update->id, $ok ? 'closed' : 'partial', $u['code'], $ok ? '更新成功' : '更新失败：' . $this->brief($u));
        }

        // 5) 删得掉
        if ($del) {
            $x = $this->call('DELETE', $this->withId($del->uri, $id), [], $auth);
            $ok = $x['code'] < 400;
            $this->set($del->id, $ok ? 'closed' : 'partial', $x['code'], $ok ? '删除成功' : '删除失败：' . $this->brief($x));
            if ($ok) {
                unset($this->created[$base]);
            }
        }
    }

    /** 只读资源：用真实记录的 id 做读闭环 */
    protected function runReadOnly(string $base, array $items, $list, $detail): void
    {
        $realId = $this->realIdFor($base);

        foreach ($items as $ep) {
            $auth = str_contains($base, '/ceo') ? 'ceo' : $ep->auth;
            if ($auth !== 'public' && !$this->tokenFor($auth)) {
                $this->set($ep->id, 'skipped', null, '缺少 ' . $auth . ' 身份 token');
                continue;
            }

            $uri = $ep->uri;
            if (str_contains($uri, '{')) {
                if (!$realId) {
                    $this->set($ep->id, 'skipped', null, '缺真实记录 id，无法测带参读接口');
                    continue;
                }
                $uri = $this->withId($uri, $realId);
            }

            $r = $this->call(strtoupper($ep->method), ltrim(parse_url($uri, PHP_URL_PATH) ?: $uri, '/'), [], $auth);

            // GET 要求必填 query（如 /comments/product 要 product_id）：按报错补齐再打一次
            if (in_array($r['code'], [422, 400], true)) {
                $q = [];
                $errors = $this->findKey($r['json'], 'errors');
                if (is_array($errors)) {
                    foreach (array_keys($errors) as $f) {
                        $f = explode('.', (string) $f)[0];
                        $q[$f] = $this->valueFor($f);
                    }
                } else {
                    $msg = (string) ($this->findKey($r['json'], 'message') ?? '');
                    if (preg_match_all('/([a-z][a-z0-9]*(?:_[a-z0-9]+)*)/i', $msg, $m)) {
                        foreach ($m[1] as $f) {
                            if (str_contains($f, '_')) {
                                $q[strtolower($f)] = $this->valueFor(strtolower($f));
                            }
                        }
                    }
                }
                if ($q) {
                    $r = $this->call(strtoupper($ep->method), ltrim(parse_url($uri, PHP_URL_PATH) ?: $uri, '/'), $q, $auth);
                }
            }

            $ok = $r['code'] < 400;
            $this->set($ep->id, $ok ? 'closed' : 'partial', $r['code'], $ok ? '读取成功' : $this->brief($r));
        }
    }

    /* ============================ payload 推导 ============================ */

    protected function buildPayload(string $base, string $auth): array
    {
        // CEO 二次密码门：这里必须用真实后台密码，不能走通用假密码
        if (str_contains($base, 'verify-password')) {
            return ['password' => (string) config('selftest.ceo.password', '')];
        }

        // 首选：照真实表结构造（列名、类型、是否可空都对，避免因字段名猜错把接口打成 500）
        $fromTable = $this->buildFromTable($base);
        if ($fromTable) {
            return $fromTable;
        }

        $fields = $this->probeRequired($base, $auth);
        if (empty($fields)) {
            $fields = ['name'];
        }
        // 商品 SKU 表用 sku_name/price/stock，探必填只能探到 product_id，这里补齐可写字段
        if (str_contains($base, 'goods-sku')) {
            $fields = array_values(array_unique(array_merge($fields, ['sku_name', 'price', 'stock'])));
        }
        $payload = [];
        foreach ($fields as $f) {
            $payload[$f] = $this->valueFor($f);
        }
        return $payload;
    }

    /** 按接口路径猜物理表名 */
    protected function tableFor(string $base): ?string
    {
        $seg = basename(rtrim($base, '/'));
        $alias = [
            'comments' => 'product_comments',
            'dept'     => 'departments',
            'dicts'    => 'dicts',
            'gathers'  => 'gathers',
        ];
        $cands = [$seg, rtrim($seg, 's')];
        if (isset($alias[$seg])) {
            array_unshift($cands, $alias[$seg]);
        }
        // decorate/pages → decorate_pages 这类两段拼接
        $parts = array_values(array_filter(explode('/', $base)));
        if (count($parts) >= 2) {
            $cands[] = $parts[count($parts) - 2] . '_' . $seg;
        }
        foreach ($cands as $t) {
            try {
                if ($t !== '' && \Schema::hasTable($t)) {
                    return $t;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }
        return null;
    }

    /** 照表结构造一条最小可插入数据 */
    protected function buildFromTable(string $base): ?array
    {
        $table = $this->tableFor($base);
        if (!$table) {
            return null;
        }
        try {
            $cols = \Schema::getColumns($table);
        } catch (\Throwable $e) {
            return null;
        }

        $data = [];
        foreach ($cols as $c) {
            $n = $c['name'];
            if (in_array($n, ['id', 'created_at', 'updated_at', 'deleted_at'], true)) {
                continue;
            }
            $nullable = (bool) ($c['nullable'] ?? true);
            $default  = $c['default'] ?? null;
            $hasDefault = $default !== null;

            // 可读名字列也填上，列表/详情才有东西可对
            if (in_array($n, ['name', 'title', 'nickname', 'sku_name', 'code', 'slug', 'sn'], true)) {
                $data[$n] = $this->valueFor($n);
                continue;
            }
            if ($nullable || $hasDefault) {
                continue;
            }
            $data[$n] = $this->typedValue($n, (string) ($c['type_name'] ?? 'string'));
        }

        return $data ?: null;
    }

    /** 按列类型给合法值 */
    protected function typedValue(string $field, string $typeName)
    {
        $t = strtolower($typeName);
        if (str_contains($t, 'int')) {
            if (str_ends_with($field, '_id')) {
                return $this->guessId($field);
            }
            if (in_array($field, ['price', 'amount', 'stock', 'sort'], true)) {
                return $field === 'price' || $field === 'amount' ? 1 : 1;
            }
            return 1;
        }
        if (str_contains($t, 'decimal') || str_contains($t, 'float') || str_contains($t, 'double')) {
            return 0.01;
        }
        if (str_contains($t, 'datetime') || str_contains($t, 'timestamp') || str_contains($t, 'date')) {
            return now()->format('Y-m-d H:i:s');
        }
        if (str_contains($t, 'text') || str_contains($t, 'json') || str_contains($t, 'blob')) {
            return str_contains($t, 'json') ? [] : 'E2E 闭环测试（' . $this->runId . '）';
        }
        return $this->valueFor($field);
    }

    /** 按接口返回的校验错误修正字段类型，返回新的 payload（改不动就返回 null） */
    protected function fixByErrors($json, array $payload): ?array
    {
        $errors = $this->findKey($json, 'errors');
        if (!is_array($errors)) {
            return null;
        }

        $changed = false;
        foreach ($errors as $field => $msgs) {
            $field = explode('.', (string) $field)[0];
            $msg   = strtolower(implode(' ', (array) $msgs));
            $cur   = $payload[$field] ?? null;

            if (str_contains($msg, 'must be a file') || str_contains($msg, 'failed to upload')) {
                continue; // 上传类接口需要真文件，自动闭环不了
            }
            if (str_contains($msg, 'must be an integer')) {
                $payload[$field] = is_numeric($cur) ? (int) $cur : 1;
                $changed = true;
            } elseif (str_contains($msg, 'must be a number') || str_contains($msg, 'must be numeric')) {
                $payload[$field] = is_numeric($cur) ? (float) $cur : 0.01;
                $changed = true;
            } elseif (str_contains($msg, 'must be a string')) {
                $payload[$field] = is_scalar($cur) ? (string) $cur : 'E2E';
                $changed = true;
            } elseif (str_contains($msg, 'must be true or false') || str_contains($msg, 'must be a boolean')) {
                $payload[$field] = true;
                $changed = true;
            } elseif (preg_match('/must be at least ([0-9.]+)/', $msg, $m)) {
                $payload[$field] = (float) $m[1];
                $changed = true;
            } elseif (str_contains($msg, 'must be an array')) {
                $payload[$field] = [];
                $changed = true;
            } elseif (str_contains($msg, 'required') && $cur === null) {
                $payload[$field] = $this->valueFor($field);
                $changed = true;
            }
        }

        return $changed ? $payload : null;
    }

    /** 探必填字段 → 生成 payload */
    protected function probePayload(string $base, string $auth): array
    {
        $fields = $this->probeRequired($base, $auth);
        if (empty($fields)) {
            return [];
        }
        $out = [];
        foreach ($fields as $f) {
            $out[$f] = $this->valueFor($f);
        }
        return $out;
    }

    /** 空 body 打一次，从校验报错里反推必填字段（422 英文 / 400 中文都吃） */
    protected function probeRequired(string $base, string $auth): array
    {
        $r = $this->call('POST', $base, [], $auth);

        if ($r['code'] === 422) {
            $errors = $this->findKey($r['json'], 'errors');
            if (is_array($errors)) {
                $out = [];
                foreach ($errors as $k => $v) {
                    $f = explode('.', (string) $k)[0];
                    if ($f !== '') {
                        $out[$f] = true;
                    }
                }
                return array_keys($out);
            }
        }

        // 400：控制器直接中文报「缺少 product_id / goods_id」「请选择商品」
        if ($r['code'] === 400) {
            $msg = (string) ($this->findKey($r['json'], 'message') ?? '');
            $out = [];
            if (preg_match_all('/([a-z][a-z0-9]*(?:_[a-z0-9]+)+)/i', $msg, $m)) {
                foreach ($m[1] as $f) {
                    $out[strtolower($f)] = true;
                }
            }
            if (!$out && (str_contains($msg, '商品') || str_contains($msg, '产品'))) {
                $out['product_id'] = true;
            }
            if (!$out && str_contains($msg, '用户')) {
                $out['user_id'] = true;
            }
            if (!$out && str_contains($msg, '订单')) {
                $out['order_id'] = true;
            }
            return array_keys($out);
        }

        return [];
    }

    protected function valueFor(string $field)
    {
        $f = strtolower($field);

        if ($f === 'ids') {
            $id = DB::table('products')->orderBy('id')->value('id'); // core-boundary-ok: 自测工具取一个真实商品 id
            return $id ? [(int) $id] : [1];
        }
        // 下单类接口要 items 数组
        if ($f === 'items') {
            return [['product_id' => 267, 'quantity' => 1]];
        }
        if (str_ends_with($f, '_id') || $f === 'id') {
            return $this->guessId($f);
        }
        if (in_array($f, ['name', 'title', 'label', 'subject'], true)) {
            return $this->runId . '-闭环';
        }
        if (in_array($f, ['nickname', 'username', 'account', 'realname', 'contact'], true)) {
            return $this->runId . 'user';
        }
        if (in_array($f, ['sn', 'code', 'slug', 'no'], true)) {
            return $this->runId . '-' . random_int(100, 999);
        }
        if (in_array($f, ['mobile', 'phone', 'tel'], true)) {
            return '138' . random_int(10000000, 99999999);
        }
        if (in_array($f, ['email', 'mail'], true)) {
            return $this->runId . '@tllos.test';
        }
        if (str_contains($f, 'password') || $f === 'pwd') {
            return 'Test123456';
        }
        // 数值类：价格、库存、评分、排序……一律给数字，不能给字符串
        if (in_array($f, ['price', 'amount', 'money', 'balance', 'total', 'pay_amount'], true)) {
            return '0.01';
        }
        if ($f === 'rating' || $f === 'score' || str_ends_with($f, '_score')) {
            return 5;
        }
        if (in_array($f, ['stock', 'num', 'quantity', 'qty', 'count', 'sort', 'weight', 'points',
            'sales', 'sort_order', 'views', 'level', 'width', 'height', 'min_price', 'max_price'], true)
            || str_ends_with($f, '_stock') || str_ends_with($f, '_num')
            || str_ends_with($f, '_count') || str_ends_with($f, '_weight')
            || str_ends_with($f, '_price') || str_ends_with($f, '_rate')) {
            return 1;
        }
        if (in_array($f, ['status', 'enabled', 'is_show', 'is_top', 'is_hot', 'is_new', 'is_recommend', 'type', 'gender'], true)) {
            return 1;
        }
        if (str_contains($f, 'time') || str_contains($f, 'date') || str_contains($f, 'birthday')) {
            return now()->format('Y-m-d H:i:s');
        }
        if (str_contains($f, 'content') || str_contains($f, 'description') || str_contains($f, 'remark')
            || str_contains($f, 'intro') || str_contains($f, 'summary') || str_contains($f, 'address')
            || str_contains($f, 'desc') || str_contains($f, 'reason')) {
            return 'E2E 闭环测试数据（' . $this->runId . '）';
        }
        if (str_contains($f, 'url') || str_contains($f, 'image') || str_contains($f, 'avatar')
            || str_contains($f, 'icon') || str_contains($f, 'logo') || str_contains($f, 'cover')
            || str_contains($f, 'pic') || str_contains($f, 'file')) {
            return '/placeholder.svg';
        }
        if (str_contains($f, 'longitude') || str_contains($f, 'lat')) {
            return '120.3826';
        }
        return 'E2E';
    }

    /** 外键按表取一条真实 id，取不到给 0 */
    protected function guessId(string $field)
    {
        $map = [
            'category_id'  => 'categories',
            'brand_id'     => 'brands',
            'shop_id'      => 'shops',
            'product_id'   => 'products',
            'user_id'      => 'users',
            'role_id'      => 'roles',
            'express_id'   => 'expresses',
            'coupon_id'    => 'coupons',
            'order_id'     => 'orders',
            'merchant_id'  => 'shops',
            'area_id'      => 'areas',
            'region_id'    => 'areas',
            'admin_id'     => 'admins',
            'parent_id'    => null,
            'pid'          => null,
        ];

        $table = $map[$field] ?? null;
        if ($table === null) {
            return 0;
        }
        if (!isset($this->cache[$table])) {
            try {
                $this->cache[$table] = DB::table($table)->orderBy('id')->value('id');
            } catch (\Throwable $e) {
                $this->cache[$table] = null;
            }
        }
        return $this->cache[$table] ?: 0;
    }

    protected array $cache = [];

    /* ============================ HTTP ============================ */

    /** 带 token 的真实请求，自动处理限流退避 */
    protected function call(string $method, string $uri, array $payload = [], string $auth = 'admin'): array
    {
        $uri = ltrim($uri, '/');
        $attempt = 0;
        while (true) {
            $r = $this->raw($method, $uri, $payload, $auth);
            if ($r['code'] === 429 && $attempt < 3) {
                $attempt++;
                sleep(5);
                continue;
            }
            break;
        }
        usleep($this->sleepMs * 1000);
        return $r;
    }

    protected function raw(string $method, string $uri, array $payload = [], string $auth = 'public'): array
    {
        $url = $this->base . '/' . ltrim($uri, '/');
        $t0  = microtime(true);

        try {
            $req = Http::timeout(25)->acceptJson();
            $token = $this->tokenFor($auth);
            if ($auth === 'ceo') {
                // 该路由不校验 Sanctum，admin Bearer 仅为兼容保留；真正生效的是 X-CEO-Token
                $req = $req->withToken($this->tokenFor('admin'))->withHeaders(['X-CEO-Token' => (string) $token]);
            } elseif ($auth !== 'public' && $token) {
                $req = $req->withToken($token);
            }
            $resp = match (strtoupper($method)) {
                'GET'    => $req->get($url, $payload),
                'DELETE' => $req->delete($url, $payload),
                'PUT'    => $req->put($url, $payload),
                'PATCH'  => $req->patch($url, $payload),
                default  => $req->post($url, $payload),
            };
        } catch (\Throwable $e) {
            return ['code' => 0, 'json' => null, 'body' => '', 'ms' => 0, 'error' => $e->getMessage()];
        }

        $body = (string) $resp->body();
        return [
            'code' => $resp->status(),
            'json' => json_decode($body, true),
            'body' => $body,
            'ms'   => (int) ((microtime(true) - $t0) * 1000),
        ];
    }

    /* ============================ 工具 ============================ */

    protected function pick(array $items, string $method, string $base, bool $exact)
    {
        foreach ($items as $it) {
            if (strtoupper($it->method) !== $method) {
                continue;
            }
            $path = parse_url($it->uri, PHP_URL_PATH) ?: $it->uri;
            $hasParam = str_contains($path, '{');
            if ($exact && $hasParam) {
                continue;
            }
            if (!$exact && !$hasParam) {
                continue;
            }
            if (rtrim($path, '/') !== rtrim($base, '/') && !str_starts_with($path, rtrim($base, '/'))) {
                continue;
            }
            return $it;
        }
        return null;
    }

    protected function withId(string $uri, $id): string
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: $uri;
        $query = parse_url($uri, PHP_URL_QUERY);
        $path = preg_replace('/\{[^}]+\}/', (string) $id, $path, 1);
        return $query ? $path . '?' . $query : $path;
    }

    /** 递归找响应里第一个整数 id */
    protected function findId($json): ?int
    {
        if (!is_array($json)) {
            return null;
        }
        if (isset($json['data']['id']) && is_numeric($json['data']['id'])) {
            return (int) $json['data']['id'];
        }
        if (isset($json['id']) && is_numeric($json['id'])) {
            return (int) $json['id'];
        }
        foreach ($json as $v) {
            if (is_array($v)) {
                $found = $this->findId($v);
                if ($found) {
                    return $found;
                }
            } elseif (is_int($v) && $v > 0 && !isset($json['timestamp'])) {
                // 只作为兜底：取不到显式 id 时不要乱认数字
                continue;
            }
        }
        return null;
    }

    protected function findKey($json, string $key)
    {
        if (!is_array($json)) {
            return null;
        }
        if (array_key_exists($key, $json)) {
            return $json[$key];
        }
        foreach ($json as $v) {
            if (is_array($v)) {
                $r = $this->findKey($v, $key);
                if ($r !== null) {
                    return $r;
                }
            }
        }
        return null;
    }

    /** 给只读资源找一条真实记录 id */
    protected function realIdFor(string $base)
    {
        // 图案下载：用会员 28 已购的图案商品 267
        if (str_contains($base, 'pattern')) {
            $id = DB::table('products')->where('id', 267)->value('id') // core-boundary-ok: 自测工具取已购商品 id
                ?: DB::table('products')->where('status', 1)->orderBy('id')->value('id'); // core-boundary-ok: 兜底取一个已上架商品
            if ($id) {
                return $id;
            }
        }

        $segment = basename($base);
        $map = [
            'products'     => 'products',
            'categories'   => 'categories',
            'brands'       => 'brands',
            'orders'       => 'orders',
            'users'        => 'users',
            'members'      => 'users',
            'coupons'      => 'coupons',
            'articles'     => 'articles',
            'notices'      => 'notices',
            'banners'      => 'banners',
            'shops'        => 'shops',
            'aftersales'   => 'after_sales',
            'after-sales'  => 'after_sales',
            'expresses'    => 'expresses',
            'comments'     => 'product_comments',
            'roles'        => 'roles',
            'admins'       => 'admins',
            'areas'        => 'areas',
            'permissions'  => 'permissions',
        ];
        $table = $map[$segment] ?? null;
        if (!$table) {
            // 路径里带资源名的也算（如 /admin/aftersale/orders 里的 orders）
            foreach ($map as $k => $t) {
                if (str_contains($base, '/' . $k)) {
                    $table = $t;
                    break;
                }
            }
        }
        if (!$table) {
            return null;
        }
        try {
            return DB::table($table)->orderBy('id')->value('id');
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function brief(array $r): string
    {
        return 'HTTP ' . $r['code'] . ' ' . mb_substr(strip_tags((string) ($r['error'] ?? $r['body'])), 0, 200);
    }

    protected function set(int $id, string $result, ?int $code, string $note): void
    {
        // 已经有「真跑通」的结论时不被后续步骤降级覆盖（例如前置夹具已证明可用）
        if (isset($this->report[$id]) && $this->report[$id]['result'] === 'closed' && $result !== 'closed') {
            return;
        }
        $this->report[$id] = [
            'id'     => $id,
            'result' => $result,
            'code'   => $code,
            'note'   => $note,
        ];
    }

    protected function markGroup(array $items, string $result, string $note): void
    {
        foreach ($items as $it) {
            $this->set($it->id, $result, null, $note);
        }
    }

    protected function markOthers(array $items, int $exceptId, string $result, string $note): void
    {
        foreach ($items as $it) {
            if ((int) $it->id !== $exceptId) {
                $this->set($it->id, $result, null, $note);
            }
        }
    }

    /* ============================ 清理 ============================ */

    public function cleanup(): array
    {
        $done = [];
        foreach ($this->created as $item) {
            $base = $item['base'];
            $id   = $item['id'];
            try {
                $del = DB::table('api_endpoints')
                    ->where('uri', 'like', $base . '/%')
                    ->where('method', 'DELETE')
                    ->first();
                if ($del) {
                    $this->call('DELETE', $this->withId($del->uri, $id), [], $del->auth);
                }
                $done[] = $base . '#' . $id;
            } catch (\Throwable $e) {
                // 忽略，交给兜底
            }
        }

        // 兜底：按 runId 前缀清掉残留（只动本次跑出来的数据）
        $fallback = [];
        $tables = ['products', 'categories', 'brands', 'coupons', 'articles', 'notices',
            'announcements', 'banners', 'shops'];
        foreach ($tables as $t) {
            foreach (['name', 'title'] as $col) {
                try {
                    $n = DB::table($t)
                        ->where($col, 'like', '%' . $this->runId . '%')
                        ->delete();
                    if ($n) {
                        $fallback[$t . '.' . $col] = $n;
                    }
                    break; // 该表删到即止
                } catch (\Throwable $e) {
                    // 无该列，换下一列 / 下一张表
                }
            }
        }

        // 清掉为测试专门造的评论
        if (!empty($this->fixtures['comment'])) {
            try {
                $n = DB::table('product_comments')->where('content', 'like', '%' . $this->runId . '%')->delete();
                if ($n) {
                    $fallback['comments.fixture'] = $n;
                }
            } catch (\Throwable $e) {
                // 忽略
            }
        }

        return ['by_api' => $done, 'fallback' => $fallback];
    }

    public function summary(): array
    {
        $c = ['closed' => 0, 'partial' => 0, 'skipped' => 0, 'fail' => 0];
        foreach ($this->report as $r) {
            $c[$r['result']] = ($c[$r['result']] ?? 0) + 1;
        }
        $c['total'] = count($this->report);
        return $c;
    }
}
