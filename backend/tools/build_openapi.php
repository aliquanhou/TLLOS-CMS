<?php
/**
 * 从 Laravel 路由表反向生成 OpenAPI 3.0 契约（只读代码，不改业务）。
 *
 * 诚实边界：path / method / 鉴权要求 / 分组 / 操作语义来自真实路由；
 * 请求体与响应体字段暂不编造，统一标注通用 Object，等待按控制器补 schema。
 *
 * 用法：php8.2 /root/build_openapi.php
 * 产物：
 *   /var/www/tllos/_saas/core/public/api/openapi.json   对外公开版（不含 admin / merchant / ceo）
 *   /var/www/tllos/_saas/core/storage/app/openapi-full.json  全量版（内部/后台用）
 */
// 默认按脚本位置推导：本地是 backend/，服务器上是 core/
$root = dirname(__DIR__);
$tenant = getenv('TLLOS_TENANT') ?: '';
foreach ($argv as $a) {
    if (str_starts_with($a, '--root=')) {
        $root = rtrim(substr($a, 7), '/');
    }
    if (str_starts_with($a, '--tenant=')) {
        $tenant = rtrim(substr($a, 9), '/');
    }
}
if ($tenant === '' || !is_dir($tenant)) {
    $tenant = dirname($root) . '/tenants/shop';
}

$raw = shell_exec('cd ' . escapeshellarg($tenant) . ' && php8.2 ' . escapeshellarg($root . '/artisan') . ' route:list --path=api --json 2>/dev/null');
$routes = json_decode((string) $raw, true) ?: [];
if (!$routes) {
    fwrite(STDERR, "路由表为空，生成中止\n");
    exit(1);
}

$VERB = [
    'index' => '列表', 'store' => '新建', 'show' => '详情', 'update' => '更新', 'destroy' => '删除',
    'list' => '列表', 'create' => '新建', 'edit' => '编辑', 'export' => '导出', 'import' => '导入',
    'sort' => '排序', 'status' => '状态变更', 'batch' => '批量操作', 'upload' => '上传',
    'login' => '登录', 'logout' => '退出', 'register' => '注册', 'notify' => '支付异步通知',
    'return' => '支付同步跳回', 'refund' => '退款', 'preview' => '预览', 'tree' => '树形结构',
    'options' => '选项', 'all' => '全部', 'count' => '计数', 'stats' => '统计', 'search' => '搜索',
    'apply' => '申请', 'withdraw' => '提现', 'sign' => '签署', 'pay' => '发起支付',
    'methods' => '可用方式', 'unlock' => '解锁', 'rebind' => '重新绑定',
];

$AREA_NAMES = [
    'admin' => '后台管理', 'merchant' => '商户端', 'user' => '会员中心',
    'auth' => '登录注册', 'public' => '公开内容', 'site' => '站点设置',
    'payment' => '支付', 'pay' => '支付', 'shop' => '商城',
];

$paths = [];
$tags = [];
$stat = ['total' => 0, 'auth' => 0, 'anon' => 0, 'dup' => 0];

foreach ($routes as $r) {
    $uri = trim((string) $r['uri'], '/');
    if (!str_starts_with($uri, 'api/')) {
        continue;
    }
    $path = '/' . $uri;
    // 统一成 OpenAPI 风格参数名
    $path = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '{$1}', $path);

    $methods = array_filter(array_map('trim', explode('|', strtoupper((string) $r['method']))));
    $methods = array_values(array_diff($methods, ['HEAD', 'OPTIONS']));
    if (!$methods) {
        continue;
    }

    $action = (string) ($r['action'] ?? '');
    [$cls, $fn] = array_pad(explode('@', $action), 2, '');
    $module = 'App';
    if (preg_match('/App\\\\Modules\\\\([^\\\\]+)\\\\/', $action, $m)) {
        $module = $m[1];
    }
    $controller = $cls ? substr((string) strrchr('\\' . $cls, '\\'), 1) : '';

    $seg = explode('/', trim($uri, '/'));
    $area = $seg[2] ?? 'shop';
    if (in_array($area, ['v1'], true)) {
        $area = $seg[3] ?? 'shop';
    }
    $domain = $seg[3] ?? $area;
    $areaLabel = $AREA_NAMES[$area] ?? $area;

    $mw = array_map('strval', (array) ($r['middleware'] ?? []));
    $needsAuth = false;
    foreach ($mw as $one) {
        if (stripos($one, 'sanctum') !== false || stripos($one, 'auth') !== false) {
            $needsAuth = true;
            break;
        }
    }
    $throttled = false;
    foreach ($mw as $one) {
        if (stripos($one, 'Throttle') !== false) {
            $throttled = true;
            break;
        }
    }

    $verb = $VERB[$fn] ?? $fn;
    $summary = trim(($verb !== '' ? $verb : '调用') . ' · ' . $controller);
    $store = $needsAuth ? 'auth' : 'anon';
    $stat['total']++;
    $stat[$store]++;

    foreach ($methods as $method) {
        $key = strtolower($method);
        if (isset($paths[$path][$key])) {
            $stat['dup']++;
            continue;
        }
        $opId = strtolower($method) . '_' . preg_replace('/[^a-zA-Z0-9]+/', '_', trim($path, '/'));
        $op = [
            'operationId' => $opId,
            'summary' => $summary,
            'tags' => [$areaLabel, $module],
            'security' => $needsAuth ? [['bearerAuth' => []]] : [],
            'responses' => [
                '200' => [
                    'description' => '成功',
                    'content' => [
                        'application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiResponse']],
                    ],
                ],
                '401' => ['$ref' => '#/components/responses/Unauthorized'],
            ],
            'x-module' => $module,
            'x-controller' => $controller,
            'x-handler' => $fn,
            'x-middleware' => $mw,
            'x-rate-limited' => $throttled,
            'x-schema-status' => 'pending',
        ];
        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $op['requestBody'] = [
                'required' => false,
                'content' => [
                    'application/json' => ['schema' => ['$ref' => '#/components/schemas/GenericPayload']],
                ],
            ];
        }
        $paths[$path][$key] = $op;
        $t1 = $areaLabel;
        $tags[$t1] = ['name' => $t1, 'description' => '接口区域：' . $t1];
        $t2 = $module;
        $tags[$t2] = ['name' => $t2, 'description' => '来源模块：' . $t2];
    }
}

ksort($paths);
ksort($tags);

$schemas = [
    'ApiResponse' => [
        'type' => 'object',
        'description' => '统一响应外壳；data 的内容随接口而定，字段定义待按控制器补齐（x-schema-status=pending）',
        'properties' => [
            'code' => ['type' => 'integer', 'example' => 0],
            'message' => ['type' => 'string', 'example' => 'ok'],
            'data' => ['nullable' => true, 'description' => '业务数据，结构见各接口说明'],
        ],
    ],
    'GenericPayload' => [
        'type' => 'object',
        'additionalProperties' => true,
        'description' => '请求体字段尚未逐个标注，以控制器校验规则为准',
    ],
];

$base = [
    'openapi' => '3.0.3',
    'info' => [
        'title' => 'TLLOS 租户站 API',
        'version' => '1.0.0',
        'description' => "本契约由路由表自动生成：path / method / 鉴权 / 分组 均为真实路由，请求与响应字段尚未逐个标注（x-schema-status=pending）。\n"
            . "鉴权：Bearer Token（Laravel Sanctum），管理端与会员端共用同一套令牌。",
    ],
    'servers' => [
        ['url' => 'https://shop.tllos.com', 'description' => '线上'],
        ['url' => 'http://127.0.0.1:8000', 'description' => '本地'],
    ],
    'tags' => array_values($tags),
    'components' => [
        'securitySchemes' => [
            'bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'Sanctum'],
        ],
        'schemas' => $schemas,
        'responses' => [
            'Unauthorized' => ['description' => '未登录或令牌失效'],
        ],
    ],
];

$full = $base;
$full['paths'] = $paths;

// 公开版：剔除后台、商户端、CEO 域，只留前台可见能力
$publicPaths = [];
foreach ($paths as $p => $ops) {
    if (preg_match('#/api/v1/(admin|merchant|ceo)/#', $p . '/')) {
        continue;
    }
    $publicPaths[$p] = $ops;
}
$public = $base;
$public['paths'] = $publicPaths;
$public['info']['title'] = 'TLLOS 商城开放 API（前台可见部分）';
$public['info']['description'] = "只包含前台/会员可见接口；后台与商户端接口不在此公开契约内。\n"
    . "本契约由路由表自动生成，字段标注仍在推进中（x-schema-status=pending）。";

$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
$fullFile = $tenant . '/storage/app/openapi-full.json';
$pubFile = $tenant . '/public/api/openapi.json';
@mkdir(dirname($pubFile), 0775, true);
file_put_contents($fullFile, json_encode($full, $flags) . "\n");
file_put_contents($pubFile, json_encode($public, $flags) . "\n");
@chmod($pubFile, 0644);

$fullOps = 0;
foreach ($paths as $p) {
    $fullOps += count($p);
}
$pubOps = 0;
foreach ($publicPaths as $p) {
    $pubOps += count($p);
}

echo json_encode([
    '路由条数' => $stat['total'],
    '全量操作数' => $fullOps,
    '公开版操作数' => $pubOps,
    '需鉴权' => $stat['auth'],
    '免鉴权' => $stat['anon'],
    '重复跳过' => $stat['dup'],
    '路径数' => count($paths),
    '公开路径数' => count($publicPaths),
    'tag数' => count($tags),
    '产物' => [$fullFile, $pubFile],
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";


