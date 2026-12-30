<?php
/**
 * 从 Laravel 路由表反向生成 OpenAPI 3.0 契约（只读代码，不改业务）。
 *
 * 诚实边界：
 *   - path / method / 鉴权 / 分组 / 操作语义来自真实路由；
 *   - 请求字段若能用 --schemas 提供（scan_rules.php 从 validate() 抽取），则写入真实 schema；
 *   - 没有校验规则的接口不编造字段，标 x-schema-status=pending；
 *   - 响应体字段尚未逐个标注，统一引用 ApiResponse 外壳。
 *
 * 用法：
 *   php8.2 build_openapi.php [--root=...] [--tenant=...] [--schemas=/root/schema-map.json] [--check]
 *   --check  只比对不落盘：生成的契约与线上文件一致则退出码 0，不一致退出码 1（供发版前检查用）
 *
 * 产物：
 *   <tenant>/public/api/openapi.json        对外公开版（不含 admin / merchant / ceo）
 *   <tenant>/storage/app/openapi-full.json  全量版（内部/后台用）
 */
// 默认按脚本位置推导：本地是 backend/，服务器上是 core/
$root = dirname(__DIR__);
$tenant = getenv('TLLOS_TENANT') ?: '';
$schemasFile = '';
$responsesFile = '';
$checkOnly = false;
foreach ($argv as $a) {
    if (str_starts_with($a, '--root=')) {
        $root = rtrim(substr($a, 7), '/');
    } elseif (str_starts_with($a, '--tenant=')) {
        $tenant = rtrim(substr($a, 9), '/');
    } elseif (str_starts_with($a, '--schemas=')) {
        $schemasFile = substr($a, 10);
    } elseif (str_starts_with($a, '--responses=')) {
        $responsesFile = substr($a, 12);
    } elseif ($a === '--check') {
        $checkOnly = true;
    }
}
if ($tenant === '' || !is_dir($tenant)) {
    $tenant = dirname($root) . '/tenants/shop';
}

$schemaMap = [];
if ($schemasFile !== '' && is_file($schemasFile)) {
    $schemaMap = json_decode((string) file_get_contents($schemasFile), true) ?: [];
}
$responseMap = [];
if ($responsesFile !== '' && is_file($responsesFile)) {
    $responseMap = json_decode((string) file_get_contents($responsesFile), true) ?: [];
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
$stat = ['total' => 0, 'auth' => 0, 'anon' => 0, 'dup' => 0, 'schema_ops' => 0, 'schema_fields' => 0, 'resp_ops' => 0, 'resp_fields' => 0];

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

    // 该控制器方法在代码里的校验规则（scan_rules.php 产物）与返回体字段（scan_response_schema.php 产物）
    $sa = $schemaMap[$action] ?? [];
    $rs = $responseMap[$action] ?? [];

    foreach ($methods as $method) {
        $key = strtolower($method);
        if (isset($paths[$path][$key])) {
            $stat['dup']++;
            continue;
        }
        $opId = strtolower($method) . '_' . preg_replace('/[^a-zA-Z0-9]+/', '_', trim($path, '/'));
        $responses = [
            '200' => [
                'description' => '成功',
                'content' => [
                    'application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiResponse']],
                ],
            ],
        ];
        if ($needsAuth) {
            $responses['401'] = ['$ref' => '#/components/responses/Unauthorized'];
        }
        if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $responses['422'] = ['$ref' => '#/components/responses/ValidationFailed'];
        }
        if (str_contains($path, '{')) {
            $responses['404'] = ['$ref' => '#/components/responses/NotFound'];
        }
        $op = [
            'operationId' => $opId,
            'summary' => $summary,
            'tags' => [$areaLabel, $module],
            'security' => $needsAuth ? [['bearerAuth' => []]] : [],
            'responses' => $responses,
            'x-module' => $module,
            'x-controller' => $controller,
            'x-handler' => $fn,
            'x-middleware' => $mw,
            'x-rate-limited' => $throttled,
            'x-schema-status' => 'pending',
        ];

        if ($sa) {
            $props = [];
            $required = [];
            foreach ($sa as $field => $def) {
                $props[$field] = $def['schema'] ?? ['type' => 'string'];
                if (!empty($def['rules'])) {
                    $props[$field]['description'] = '校验规则：' . $def['rules'];
                }
                if (!empty($def['required'])) {
                    $required[] = $field;
                }
            }
            if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                $obj = ['type' => 'object', 'properties' => $props];
                if ($required) {
                    $obj['required'] = $required;
                }
                $op['requestBody'] = [
                    'required' => (bool) $required,
                    'content' => ['application/json' => ['schema' => $obj]],
                ];
            } else {
                $params = [];
                foreach ($sa as $field => $def) {
                    $params[] = [
                        'name' => $field,
                        'in' => 'query',
                        'required' => (bool) ($def['required'] ?? false),
                        'schema' => $def['schema'] ?? ['type' => 'string'],
                        'description' => $def['rules'] ?? '',
                    ];
                }
                $op['parameters'] = $params;
            }
            $stat['schema_ops']++;
            $stat['schema_fields'] += count($sa);
        } elseif (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $op['requestBody'] = [
                'required' => false,
                'content' => [
                    'application/json' => ['schema' => ['$ref' => '#/components/schemas/GenericPayload']],
                ],
            ];
        }

        // 响应字段：只写代码里真实出现的数组字面量键，类型拿不准的记 unknown
        $hasResp = false;
        if (!empty($rs['literal'])) {
            $hasResp = true;
            $op['x-response-fields'] = $rs['literal'];
            $op['x-response-branches'] = (int) ($rs['calls'] ?? 0);
            if (!empty($rs['dynamic'])) {
                $op['x-response-dynamic'] = true;
            }
            $stat['resp_ops']++;
            $stat['resp_fields'] += count($rs['literal']);
        }

        if ($sa && $hasResp) {
            $op['x-schema-status'] = 'request+response-partial';
        } elseif ($sa) {
            $op['x-schema-status'] = 'request-only';
        } elseif ($hasResp) {
            $op['x-schema-status'] = 'response-partial';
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
        'required' => ['code', 'message'],
        'description' => '租户站统一响应壳（来自 app/Core/Traits/ApiResponse）：code 与 HTTP 状态一致，成功为 200；message 为提示文案；data 为业务数据（分页接口的 data 为 PagedData）；timestamp 为服务器时间戳。',
        'properties' => [
            'code' => ['type' => 'integer', 'example' => 200],
            'message' => ['type' => 'string', 'example' => 'success'],
            'data' => ['nullable' => true, 'description' => '业务数据；分页接口为 PagedData'],
            'timestamp' => ['type' => 'integer', 'example' => 1798402746],
        ],
    ],
    'PagedData' => [
        'type' => 'object',
        'description' => '分页接口的 data 结构（BaseController::pageData 统一产出）',
        'properties' => [
            'list' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
            'total' => ['type' => 'integer'],
            'page' => ['type' => 'integer', 'description' => '当前页码'],
            'limit' => ['type' => 'integer', 'description' => '每页条数'],
            'last_page' => ['type' => 'integer', 'description' => '末页页码'],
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
        'description' => "本契约由路由表自动生成：path / method / 鉴权 / 分组 均为真实路由；"
            . "x-schema-status 取值 request-only / response-partial / request+response-partial / pending："
            . "请求字段来自控制器 validate() 规则，响应字段（x-response-fields）只写代码里真实出现的数组字面量键，"
            . "直接返回模型/变量的接口记 x-response-dynamic，不猜结构。\n"
            . "响应统一为 {code,message,data,timestamp}，分页数据在 data 内为 {list,total,page,limit,last_page}；错误码与 HTTP 状态一致（401/403/404/422/429）。\n"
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
            'Unauthorized' => [
                'description' => '未登录或令牌失效（code=401）',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiResponse']]],
            ],
            'Forbidden' => [
                'description' => '无权限（code=403）',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiResponse']]],
            ],
            'NotFound' => [
                'description' => '资源或接口不存在（code=404），API 一律返回 JSON',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiResponse']]],
            ],
            'ValidationFailed' => [
                'description' => '参数校验失败（code=422），errors 为字段级错误',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiResponse']]],
            ],
            'TooManyRequests' => [
                'description' => '触发限流（code=429），Retry-After 为建议重试秒数',
                'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/ApiResponse']]],
            ],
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
    . "本契约由路由表自动生成；请求字段以控制器 validate() 规则为准。";

$flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT;
$fullFile = $tenant . '/storage/app/openapi-full.json';
$pubFile = $tenant . '/public/api/openapi.json';

$fullJson = json_encode($full, $flags) . "\n";
$pubJson = json_encode($public, $flags) . "\n";

$fullOps = 0;
foreach ($paths as $p) {
    $fullOps += count($p);
}
$pubOps = 0;
foreach ($publicPaths as $p) {
    $pubOps += count($p);
}

if ($checkOnly) {
    $okFull = is_file($fullFile) && file_get_contents($fullFile) === $fullJson;
    $okPub = is_file($pubFile) && file_get_contents($pubFile) === $pubJson;
    $ok = $okFull && $okPub;
    echo json_encode([
        'check' => $ok ? 'ok' : 'stale',
        '全量契约一致' => $okFull,
        '公开契约一致' => $okPub,
        '提示' => $ok ? '契约与代码一致' : '契约已过期：重跑 build_openapi.php',
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
    exit($ok ? 0 : 1);
}

@mkdir(dirname($pubFile), 0775, true);
file_put_contents($fullFile, $fullJson);
file_put_contents($pubFile, $pubJson);
@chmod($pubFile, 0644);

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
    '请求字段已标操作数' => $stat['schema_ops'],
    '请求字段已标字段数' => $stat['schema_fields'],
    '响应字段已标操作数' => $stat['resp_ops'],
    '响应字段已标字段数' => $stat['resp_fields'],
    '产物' => [$fullFile, $pubFile],
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
