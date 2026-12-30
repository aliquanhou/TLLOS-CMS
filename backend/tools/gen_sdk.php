<?php
/**
 * gen_sdk.php —— 从 OpenAPI 契约生成 PHP / JavaScript 客户端（单文件，无依赖）。
 *
 * 生成的东西全部来自契约本身：路径、方法、鉴权、请求字段都在契约里，
 * 不额外编造接口。生成结果仅供调用方复用，不改变服务端行为。
 *
 * 用法：
 *   php8.2 gen_sdk.php <openapi.json> [输出目录]
 * 产物：
 *   <输出目录>/tllos-api.php   PHP 客户端（curl，无依赖）
 *   <输出目录>/tllos-api.js    JS 客户端（fetch，ES module）
 *   <输出目录>/README.md       用法与接口清单
 */

$src = $argv[1] ?? '';
if ($src === '' || !is_file($src)) {
    fwrite(STDERR, "用法: php8.2 gen_sdk.php <openapi.json> [outDir]\n");
    exit(1);
}
$outDir = $argv[2] ?? dirname($src) . '/sdk';
@mkdir($outDir, 0775, true);

$api = json_decode((string) file_get_contents($src), true);
if (!is_array($api) || empty($api['paths'])) {
    fwrite(STDERR, "契约文件无效或没有 paths\n");
    exit(1);
}
$title = $api['info']['title'] ?? 'TLLOS API';
$version = $api['info']['version'] ?? '1.0.0';
$server = $api['servers'][0]['url'] ?? 'https://app.tllos.com';

$verbList = ['get', 'post', 'put', 'patch', 'delete', 'head', 'options'];

/**
 * 把 "/api/v1/orders/{id}" 变成 PHP 表达式
 * "'/api/v1/orders/' . rawurlencode((string) $id)"。
 * 不在字符串字面量里塞引号，因此不会出现引号错配。
 */
function sdkPhpPathExpr(string $path): string
{
    $parts = preg_split('/(\{[a-zA-Z_][a-zA-Z0-9_]*\})/', $path, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) {
        return var_export($path, true);
    }
    $exprs = [];
    foreach ($parts as $seg) {
        if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/', $seg, $m)) {
            $exprs[] = 'rawurlencode((string) $' . $m[1] . ')';
        } elseif ($seg !== '') {
            $exprs[] = var_export($seg, true);
        }
    }
    return $exprs ? implode(' . ', $exprs) : var_export($path, true);
}

$ops = [];
foreach ($api['paths'] as $path => $methods) {
    foreach ($methods as $m => $op) {
        if (!in_array(strtolower($m), $verbList, true) || !is_array($op)) {
            continue;
        }
        $id = (string) ($op['operationId'] ?? (strtolower($m) . '_' . preg_replace('/[^a-zA-Z0-9]+/', '_', trim($path, '/'))));
        $fields = [];
        $bodyFields = $op['requestBody']['content']['application/json']['schema']['properties'] ?? [];
        foreach (array_keys($bodyFields) as $f) {
            $fields[] = $f;
        }
        foreach (($op['parameters'] ?? []) as $p) {
            if (isset($p['name'])) {
                $fields[] = $p['name'];
            }
        }
        $ops[] = [
            'id' => $id,
            'fn' => lcfirst(str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $id)))),
            'method' => strtoupper($m),
            'path' => $path,
            'summary' => (string) ($op['summary'] ?? ''),
            'auth' => !empty($op['security']),
            'fields' => array_values(array_unique($fields)),
            'schema' => (string) ($op['x-schema-status'] ?? 'pending'),
        ];
    }
}
usort($ops, fn ($a, $b) => strcmp($a['id'], $b['id']));

$generated = date('Y-m-d H:i:s');
$selfPath = basename($src);

// ---------------- PHP ----------------
$php = [];
$php[] = '<?php';
$php[] = '/**';
$php[] = " * {$title} —— PHP 客户端（由 gen_sdk.php 自动生成，请勿手改）";
$php[] = ' *';
$php[] = " * 契约来源：{$selfPath}  版本：{$version}  生成时间：{$generated}";
$php[] = ' * 依赖：PHP 8 + curl 扩展';
$php[] = ' *';
$php[] = ' * 用法：';
$php[] = ' *   $api = new TllosApiClient(\'' . $server . '\', $token);';
$php[] = ' *   $res = $api->call(\'GET\', \'/api/v1/tenants\', [\'per_page\' => 10]);';
$php[] = ' *   $res = $api->post_api_v1_tenants([], [\'name\' => \'新站点\']);   // 命名方法';
$php[] = ' */';
$php[] = 'class TllosApiClient';
$php[] = '{';
$php[] = '    private string $baseUrl;';
$php[] = '    private ?string $token;';
$php[] = '    private int $timeout;';
$php[] = '    /** @var array<string,mixed> 最近一次响应（含 status / body / headers） */';
$php[] = '    public array $last = [];';
$php[] = '';
$php[] = '    public function __construct(string $baseUrl, ?string $token = null, int $timeout = 30)';
$php[] = '    {';
$php[] = '        $this->baseUrl = rtrim($baseUrl, \'/\');';
$php[] = '        $this->token = $token;';
$php[] = '        $this->timeout = $timeout;';
$php[] = '    }';
$php[] = '';
$php[] = '    public function withToken(?string $token): self';
$php[] = '    {';
$php[] = '        $clone = clone $this;';
$php[] = '        $clone->token = $token;';
$php[] = '        return $clone;';
$php[] = '    }';
$php[] = '';
$php[] = '    /**';
$php[] = '     * 发一个请求并解析 JSON。';
$php[] = '     * @param array<string,mixed> $query  查询串参数（null 值会被丢弃）';
$php[] = '     * @param mixed               $body   数组按 JSON 发送；字符串原样发送';
$php[] = '     * @param array<string,mixed> $headers 额外请求头';
$php[] = '     * @return array<string,mixed> 解码后的响应体';
$php[] = '     * @throws TllosApiException 网络失败或 HTTP >= 400';
$php[] = '     */';
$php[] = '    public function call(string $method, string $path, array $query = [], $body = null, array $headers = []): array';
$php[] = '    {';
$php[] = '        [$status, $raw, $resHeaders] = $this->callRaw($method, $path, $query, $body, $headers);';
$php[] = '        $data = $raw === \'\' ? [] : json_decode($raw, true);';
$php[] = '        $this->last = [\'status\' => $status, \'body\' => $data, \'raw\' => $raw, \'headers\' => $resHeaders];';
$php[] = '        if ($status >= 400) {';
$php[] = '            $err = is_array($data) && isset($data[\'error\']) ? $data[\'error\'] : [];';
$php[] = '            throw new TllosApiException(';
$php[] = '                (string) ($err[\'message\'] ?? (\'HTTP \' . $status)),';
$php[] = '                (string) ($err[\'code\'] ?? \'http_error\'),';
$php[] = '                $status,';
$php[] = '                is_array($data) ? $data : []';
$php[] = '            );';
$php[] = '        }';
$php[] = '        return is_array($data) ? $data : [\'raw\' => $raw];';
$php[] = '    }';
$php[] = '';
$php[] = '    /** @return array{0:int,1:string,2:array<string,string>} */
    public function callRaw(string $method, string $path, array $query = [], $body = null, array $headers = []): array';
$php[] = '    {';
$php[] = '        $url = $this->baseUrl . $path;';
$php[] = '        $query = array_filter($query, fn ($v) => $v !== null);';
$php[] = '        if ($query) {';
$php[] = '            $url .= (str_contains($url, \'?\') ? \'&\' : \'?\') . http_build_query($query);';
$php[] = '        }';
$php[] = '        $ch = curl_init($url);';
$php[] = '        $h = [\'Accept: application/json\'];';
$php[] = '        if ($this->token !== null && $this->token !== \'\') {';
$php[] = '            $h[] = \'Authorization: Bearer \' . $this->token;';
$php[] = '        }';
$php[] = '        $payload = null;';
$php[] = '        if ($body !== null) {';
$php[] = '            if (is_string($body)) {';
$php[] = '                $payload = $body;';
$php[] = '            } else {';
$php[] = '                $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);';
$php[] = '                $h[] = \'Content-Type: application/json\';';
$php[] = '            }';
$php[] = '        }';
$php[] = '        foreach ($headers as $k => $v) {';
$php[] = '            $h[] = $k . \': \' . $v;';
$php[] = '        }';
$php[] = '        curl_setopt_array($ch, [';
$php[] = '            CURLOPT_CUSTOMREQUEST => strtoupper($method),';
$php[] = '            CURLOPT_RETURNTRANSFER => true,';
$php[] = '            CURLOPT_HTTPHEADER => $h,';
$php[] = '            CURLOPT_TIMEOUT => $this->timeout,';
$php[] = '            CURLOPT_HEADER => true,';
$php[] = '        ]);';
$php[] = '        if ($payload !== null) {';
$php[] = '            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);';
$php[] = '        }';
$php[] = '        $resp = curl_exec($ch);';
$php[] = '        if ($resp === false) {';
$php[] = '            $msg = curl_error($ch);';
$php[] = '            curl_close($ch);';
$php[] = '            throw new TllosApiException(\'网络错误：\' . $msg, \'network_error\', 0, []);';
$php[] = '        }';
$php[] = '        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);';
$php[] = '        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);';
$php[] = '        curl_close($ch);';
$php[] = '        $rawHeaders = substr((string) $resp, 0, $headerSize);';
$php[] = '        $rawBody = substr((string) $resp, $headerSize);';
$php[] = '        $parsed = [];';
$php[] = '        foreach (preg_split("/\\r\\n/", $rawHeaders) ?: [] as $line) {';
$php[] = '            if (str_contains($line, \':\')) {';
$php[] = '                [$k, $v] = explode(\':\', $line, 2);';
$php[] = '                $parsed[strtolower(trim($k))] = trim($v);';
$php[] = '            }';
$php[] = '        }';
$php[] = '        return [$status, $rawBody, $parsed];';
$php[] = '    }';
$php[] = '';
$php[] = '    /** 全部操作的静态清单：id => [method, path, auth, 请求字段] */';
$php[] = '    public static function operations(): array';
$php[] = '    {';
$php[] = '        return [';
foreach ($ops as $op) {
    $php[] = '            ' . var_export($op['id'], true) . ' => ['
        . var_export($op['method'], true) . ', ' . var_export($op['path'], true) . ', '
        . ($op['auth'] ? 'true' : 'false') . ', ' . var_export($op['fields'], true) . '],';
}
$php[] = '        ];';
$php[] = '    }';
$php[] = '';
foreach ($ops as $op) {
    $path = $op['path'];
    $sigParts = [];
    if (preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $path, $mm)) {
        foreach ($mm[1] as $pname) {
            $sigParts[] = 'string $' . $pname;
        }
    }
    $sigParts[] = 'array $query = []';
    $sigParts[] = 'array $body = []';
    $sig = implode(', ', $sigParts);
    // 路径按 {占位} 切成字面量与 rawurlencode() 拼接，避免在字符串字面量里塞引号（曾是 bug：双引号包住单引号拼接，URL 变成字面量）
    $expr = sdkPhpPathExpr($path);
    $note = trim($op['summary']) !== '' ? $op['summary'] : $op['id'];
    $php[] = '';
    $php[] = '    /** ' . str_replace('*/', '* /', $note) . ' */';
    $php[] = '    public function ' . $op['fn'] . '(' . $sig . '): array';
    $php[] = '    {';
    $php[] = '        return $this->call(' . var_export($op['method'], true) . ', ' . $expr . ', $query, '
        . (in_array($op['method'], ['POST', 'PUT', 'PATCH', 'DELETE'], true) ? '$body' : 'null') . ');';
    $php[] = '    }';
}
$php[] = '}';
$php[] = '';
$php[] = 'class TllosApiException extends RuntimeException';
$php[] = '{';
$php[] = '    public string $errorCode;';
$php[] = '    public int $httpStatus;';
$php[] = '    public array $payload;';
$php[] = '';
$php[] = '    public function __construct(string $message, string $errorCode, int $httpStatus, array $payload)';
$php[] = '    {';
$php[] = '        parent::__construct($message, $httpStatus);';
$php[] = '        $this->errorCode = $errorCode;';
$php[] = '        $this->httpStatus = $httpStatus;';
$php[] = '        $this->payload = $payload;';
$php[] = '    }';
$php[] = '}';
$php[] = '';
file_put_contents($outDir . '/tllos-api.php', implode("\n", $php));

// ---------------- JS ----------------
$js = [];
$js[] = '/**';
$js[] = " * {$title} —— JavaScript 客户端（由 gen_sdk.php 自动生成，请勿手改）";
$js[] = " * 契约来源：{$selfPath}  版本：{$version}  生成时间：{$generated}";
$js[] = ' *';
$js[] = ' * 用法：';
$js[] = " *   import { TllosApi } from './tllos-api.js';";
$js[] = " *   const api = new TllosApi('{$server}', token);";
$js[] = " *   const res = await api.call('GET', '/api/v1/tenants', { query: { per_page: 10 } });";
$js[] = ' */';
$js[] = 'export class TllosApiError extends Error {';
$js[] = '  constructor(message, code, status, payload) {';
$js[] = '    super(message);';
$js[] = '    this.name = \'TllosApiError\';';
$js[] = '    this.code = code;';
$js[] = '    this.status = status;';
$js[] = '    this.payload = payload;';
$js[] = '  }';
$js[] = '}';
$js[] = '';
$js[] = 'export class TllosApi {';
$js[] = '  constructor(baseUrl, token = null, timeoutMs = 30000) {';
$js[] = '    this.baseUrl = baseUrl.replace(/\\/$/, \'\');';
$js[] = '    this.token = token;';
$js[] = '    this.timeoutMs = timeoutMs;';
$js[] = '    this.last = null;';
$js[] = '  }';
$js[] = '';
$js[] = '  static operations() {';
$js[] = '    return {';
foreach ($ops as $op) {
    $js[] = '      ' . var_export($op['id'], true) . ': {'
        . ' method: ' . var_export($op['method'], true) . ', path: ' . var_export($op['path'], true)
        . ', auth: ' . ($op['auth'] ? 'true' : 'false')
        . ', fields: ' . json_encode($op['fields'], JSON_UNESCAPED_UNICODE) . ' },';
}
$js[] = '    };';
$js[] = '  }';
$js[] = '';
$js[] = '  async call(method, path, { query = null, body = null, headers = {} } = {}) {';
$js[] = '    let url = this.baseUrl + path;';
$js[] = '    if (query) {';
$js[] = '      const qs = Object.entries(query)';
$js[] = '        .filter(([, v]) => v !== undefined && v !== null)';
$js[] = '        .map(([k, v]) => encodeURIComponent(k) + \'=\' + encodeURIComponent(v))';
$js[] = '        .join(\'&\');';
$js[] = '      if (qs) url += (url.includes(\'?\') ? \'&\' : \'?\') + qs;';
$js[] = '    }';
$js[] = '    const h = { Accept: \'application/json\', ...headers };';
$js[] = '    if (this.token) h.Authorization = \'Bearer \' + this.token;';
$js[] = '    const init = { method: method.toUpperCase(), headers: h };';
$js[] = '    if (body !== null && body !== undefined) {';
$js[] = '      h[\'Content-Type\'] = h[\'Content-Type\'] || \'application/json\';';
$js[] = '      init.body = typeof body === \'string\' ? body : JSON.stringify(body);';
$js[] = '    }';
$js[] = '    const controller = new AbortController();';
$js[] = '    const timer = setTimeout(() => controller.abort(), this.timeoutMs);';
$js[] = '    init.signal = controller.signal;';
$js[] = '    let resp;';
$js[] = '    try {';
$js[] = '      resp = await fetch(url, init);';
$js[] = '    } catch (e) {';
$js[] = '      throw new TllosApiError(\'网络错误：\' + e.message, \'network_error\', 0, null);';
$js[] = '    } finally {';
$js[] = '      clearTimeout(timer);';
$js[] = '    }';
$js[] = '    const text = await resp.text();';
$js[] = '    let data = null;';
$js[] = '    try { data = text ? JSON.parse(text) : null; } catch { data = { raw: text }; }';
$js[] = '    this.last = { status: resp.status, body: data };';
$js[] = '    if (!resp.ok) {';
$js[] = '      const err = (data && data.error) || {};';
$js[] = '      throw new TllosApiError(err.message || \'HTTP \' + resp.status, err.code || \'http_error\', resp.status, data);';
$js[] = '    }';
$js[] = '    return data;';
$js[] = '  }';
$js[] = '';
foreach ($ops as $op) {
    $path = $op['path'];
    $argNames = [];
    if (preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $path, $mm)) {
        $argNames = $mm[1];
    }
    $replaced = $path;
    foreach ($argNames as $pname) {
        $replaced = str_replace('{' . $pname . '}', '${encodeURIComponent(' . $pname . ')}', $replaced);
    }
    $args = $argNames;
    $args[] = 'opts = {}';
    $note = trim($op['summary']) !== '' ? $op['summary'] : $op['id'];
    $js[] = '';
    $js[] = '  /** ' . str_replace('*/', '* /', $note) . ' */';
    $js[] = '  ' . $op['fn'] . '(' . implode(', ', $args) . ') {';
    if ($argNames) {
        $js[] = '    return this.call(' . var_export($op['method'], true) . ', `' . $replaced . '`, opts);';
    } else {
        $js[] = '    return this.call(' . var_export($op['method'], true) . ', ' . var_export($path, true) . ', opts);';
    }
    $js[] = '  }';
}
$js[] = '}';
$js[] = '';
file_put_contents($outDir . '/tllos-api.js', implode("\n", $js));

// ---------------- README ----------------
$lines = [];
$lines[] = '# ' . $title . ' 客户端 SDK';
$lines[] = '';
$lines[] = "- 版本：{$version}";
$lines[] = "- 生成时间：{$generated}";
$lines[] = "- 契约来源：`{$selfPath}`";
$lines[] = "- 操作数：**" . count($ops) . "**";
$lines[] = '';
$lines[] = '## PHP';
$lines[] = '';
$lines[] = '```php';
$lines[] = "require __DIR__ . '/tllos-api.php';";
$lines[] = "\$api = new TllosApiClient('{$server}', \$token);";
$lines[] = "\$res = \$api->call('GET', '/api/v1/tenants', ['per_page' => 10]);";
$lines[] = '```';
$lines[] = '';
$lines[] = '## JavaScript';
$lines[] = '';
$lines[] = '```js';
$lines[] = "import { TllosApi } from './tllos-api.js';";
$lines[] = "const api = new TllosApi('{$server}', token);";
$lines[] = "const res = await api.call('GET', '/api/v1/tenants', { query: { per_page: 10 } });";
$lines[] = '```';
$lines[] = '';
$lines[] = '## 说明';
$lines[] = '';
$lines[] = '- 两个客户端都只做三件事：拼 URL、带 Bearer 令牌、解析 JSON；不含业务逻辑。';
$lines[] = '- 每个接口同时提供通用 `call(method, path, ...)` 与命名方法（由 operationId 生成）。';
$lines[] = '- `operations()` 返回全部接口清单（方法、路径、是否鉴权、请求字段），可用于自检与文档。';
$lines[] = '- 出错统一抛异常：PHP 为 `TllosApiException`，JS 为 `TllosApiError`，带 `code` / `status` / `payload`。';
$lines[] = '- 客户端由契约生成；服务端接口变更后重跑 `gen_sdk.php` 即可，不要手改生成物。';
$lines[] = '';
file_put_contents($outDir . '/README.md', implode("\n", $lines));

echo json_encode([
    '操作数' => count($ops),
    '产物' => [
        $outDir . '/tllos-api.php',
        $outDir . '/tllos-api.js',
        $outDir . '/README.md',
    ],
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
