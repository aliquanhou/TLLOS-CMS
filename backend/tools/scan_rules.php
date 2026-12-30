<?php
/**
 * scan_rules.php —— 静态扫描控制器里的 validate() 规则，产出「请求字段 schema」映射。
 *
 * 目的：让 OpenAPI 契约里的请求字段有真实来源（来自代码里的校验规则），而不是编造。
 * 只读代码，不改业务；输出 JSON 供 build_openapi.php --schemas= 合并。
 *
 * 覆盖范围（能识别的写法）：
 *   $request->validate([...])
 *   $this->validate($request, [...])
 *   数组值支持两种：'required|string|max:50' 与 ['required','string']
 * 边界：字段规则写成变量 / Rule:: 对象 / 动态拼接的，无法静态确定，跳过并在统计里报数。
 *
 * 用法：
 *   php8.2 scan_rules.php [--root=/var/www/tllos/_saas/core] [--out=/root/schema-map.json]
 */

$root = '/var/www/tllos/_saas/core';
$out = '/root/schema-map.json';
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--root=')) {
        $root = rtrim(substr($a, 7), '/');
    } elseif (str_starts_with($a, '--out=')) {
        $out = substr($a, 6);
    }
}

const Q = "'";

function findArrayStart(string $src, int $pos): ?int
{
    $len = strlen($src);
    $lim = min($len, $pos + 400);
    $i = $pos;
    while ($i < $lim) {
        $c = $src[$i];
        if ($c === ' ' || $c === "\n" || $c === "\r" || $c === "\t" || $c === ',') {
            $i++;
            continue;
        }
        if ($c === '$') {
            $i++;
            while ($i < $lim && (ctype_alnum($src[$i]) || $src[$i] === '_' || $src[$i] === '>' || $src[$i] === '-')) {
                $i++;
            }
            continue;
        }
        return $c === '[' ? $i : null;
    }
    return null;
}

/** 从 $start（指向开括号）读到配对的闭括号，返回 [内部文本, 闭括号后一位] */
function readBalanced(string $src, int $start): ?array
{
    $open = $src[$start];
    $close = [ '[' => ']', '(' => ')', '{' => '}' ][$open] ?? null;
    if ($close === null) {
        return null;
    }
    $len = strlen($src);
    $depth = 0;
    $i = $start;
    while ($i < $len) {
        $c = $src[$i];
        if ($c === Q || $c === '"') {
            $q = $c;
            $i++;
            while ($i < $len) {
                if ($src[$i] === '\\') {
                    $i += 2;
                    continue;
                }
                if ($src[$i] === $q) {
                    $i++;
                    break;
                }
                $i++;
            }
            continue;
        }
        if ($c === $open) {
            $depth++;
        } elseif ($c === $close) {
            $depth--;
            if ($depth === 0) {
                return [substr($src, $start + 1, $i - $start - 1), $i + 1];
            }
        }
        $i++;
    }
    return null;
}

/** 按顶层逗号切分 */
function splitTop(string $body): array
{
    $parts = [];
    $buf = '';
    $depth = 0;
    $len = strlen($body);
    $i = 0;
    while ($i < $len) {
        $c = $body[$i];
        if ($c === Q || $c === '"') {
            $q = $c;
            $buf .= $c;
            $i++;
            while ($i < $len) {
                $buf .= $body[$i];
                if ($body[$i] === '\\' && $i + 1 < $len) {
                    $buf .= $body[$i + 1];
                    $i += 2;
                    continue;
                }
                if ($body[$i] === $q) {
                    $i++;
                    break;
                }
                $i++;
            }
            continue;
        }
        if ($c === '[' || $c === '(' || $c === '{') {
            $depth++;
            $buf .= $c;
            $i++;
            continue;
        }
        if ($c === ']' || $c === ')' || $c === '}') {
            $depth--;
            $buf .= $c;
            $i++;
            continue;
        }
        if ($c === ',' && $depth === 0) {
            $parts[] = $buf;
            $buf = '';
            $i++;
            continue;
        }
        $buf .= $c;
        $i++;
    }
    if (trim($buf) !== '') {
        $parts[] = $buf;
    }
    return $parts;
}

function unquote(string $s): string
{
    $s = trim($s);
    if ($s !== '' && ($s[0] === Q || $s[0] === '"')) {
        return substr($s, 1, -1);
    }
    return $s;
}

/** 规则串 → JSON Schema 片段 */
function rulesToSchema(string $rules): array
{
    $list = array_filter(array_map('trim', explode('|', $rules)), fn ($x) => $x !== '');
    $type = 'string';
    foreach ($list as $r) {
        if (in_array($r, ['integer', 'int', 'digits', 'digits_between'], true)) {
            $type = 'integer';
            break;
        }
        if (in_array($r, ['numeric', 'decimal'], true)) {
            $type = 'number';
            break;
        }
        if (in_array($r, ['boolean', 'bool'], true)) {
            $type = 'boolean';
            break;
        }
        if ($r === 'array') {
            $type = 'array';
            break;
        }
    }
    $schema = ['type' => $type];
    $required = false;
    $nullable = false;
    foreach ($list as $r) {
        if ($r === 'required') {
            $required = true;
            continue;
        }
        if ($r === 'nullable' || $r === 'sometimes') {
            $nullable = true;
            continue;
        }
        if (in_array($r, ['file', 'image'], true)) {
            $schema['type'] = 'string';
            $schema['format'] = 'binary';
            continue;
        }
        if ($r === 'email') {
            $schema['format'] = 'email';
            continue;
        }
        if (in_array($r, ['date', 'date_format'], true)) {
            $schema['format'] = 'date';
            continue;
        }
        if (in_array($r, ['url', 'active_url'], true)) {
            $schema['format'] = 'uri';
            continue;
        }
        if (str_starts_with($r, 'in:')) {
            $vals = explode(',', substr($r, 3));
            $schema['enum'] = array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, $vals);
            continue;
        }
        if (preg_match('/^max:(\d+)$/', $r, $m)) {
            if ($type === 'integer' || $type === 'number') {
                $schema['maximum'] = (int) $m[1];
            } else {
                $schema['maxLength'] = (int) $m[1];
            }
            continue;
        }
        if (preg_match('/^min:(\d+)$/', $r, $m)) {
            if ($type === 'integer' || $type === 'number') {
                $schema['minimum'] = (int) $m[1];
            } else {
                $schema['minLength'] = (int) $m[1];
            }
            continue;
        }
        if (preg_match('/^between:(\d+),(\d+)$/', $r, $m)) {
            if ($type === 'integer' || $type === 'number') {
                $schema['minimum'] = (int) $m[1];
                $schema['maximum'] = (int) $m[2];
            } else {
                $schema['minLength'] = (int) $m[1];
                $schema['maxLength'] = (int) $m[2];
            }
            continue;
        }
        if (preg_match('/^size:(\d+)$/', $r, $m)) {
            if ($type === 'integer' || $type === 'number') {
                $schema['minimum'] = $schema['maximum'] = (int) $m[1];
            } else {
                $schema['minLength'] = $schema['maxLength'] = (int) $m[1];
            }
            continue;
        }
        if (str_starts_with($r, 'exists:')) {
            $schema['x-exists'] = substr($r, 7);
            continue;
        }
        if (str_starts_with($r, 'unique:')) {
            $schema['x-unique'] = substr($r, 7);
            continue;
        }
    }
    return [
        'rules' => $rules,
        'required' => $required && !$nullable,
        'schema' => $schema,
    ];
}

/** 解析规则数组文本 → [field => ...] */
function parseRulesArray(string $body): array
{
    $fields = [];
    foreach (splitTop($body) as $part) {
        $raw = explode("\x01", str_replace('=>', "\x01", $part), 2);
        if (count($raw) < 2) {
            continue;
        }
        $key = unquote($raw[0]);
        if ($key === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_.*]*$/', $key)) {
            continue;
        }
        $val = trim($raw[1]);
        $rules = '';
        if ($val !== '' && ($val[0] === Q || $val[0] === '"')) {
            $rules = unquote($val);
        } elseif ($val !== '' && $val[0] === '[') {
            $inner = readBalanced($val, 0);
            if ($inner !== null) {
                $rules = implode('|', array_map('unquote', array_filter(splitTop($inner[0]), 'trim')));
            }
        }
        if ($rules === '') {
            continue;
        }
        $fields[$key] = rulesToSchema($rules);
    }
    return $fields;
}

function findMethodName(string $src, int $pos): ?string
{
    $head = substr($src, 0, $pos);
    if (preg_match_all('/function\s+([A-Za-z_]\w*)\s*\(/', $head, $m)) {
        return end($m[1]);
    }
    return null;
}

$files = [];
$dirs = [$root . '/app', $root . '/modules'];
foreach ($dirs as $d) {
    if (!is_dir($d)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->getExtension() === 'php') {
            $files[] = $f->getPathname();
        }
    }
}
sort($files);

$map = [];
$stat = ['files' => 0, 'actions' => 0, 'fields' => 0, 'skipped' => 0];

foreach ($files as $file) {
    $src = @file_get_contents($file);
    if ($src === false || strpos($src, 'validate(') === false) {
        continue;
    }
    $stat['files']++;
    $ns = '';
    if (preg_match('/^namespace\s+([^;]+);/m', $src, $nm)) {
        $ns = trim($nm[1]);
    }
    $cls = '';
    if (preg_match('/^(?:final\s+|abstract\s+)?class\s+(\w+)/m', $src, $cm)) {
        $cls = $cm[1];
    }
    if ($cls === '') {
        continue;
    }
    $off = 0;
    while (($p = strpos($src, '->validate(', $off)) !== false) {
        $start = $p + strlen('->validate(');
        $arrPos = findArrayStart($src, $start);
        if ($arrPos === null) {
            $stat['skipped']++;
            $off = $start;
            continue;
        }
        $rb = readBalanced($src, $arrPos);
        if ($rb === null) {
            $stat['skipped']++;
            $off = $arrPos + 1;
            continue;
        }
        [$body, $end] = $rb;
        $method = findMethodName($src, $p);
        $fields = parseRulesArray($body);
        if ($method !== null && $fields) {
            $key = ($ns !== '' ? $ns . '\\' : '') . $cls . '@' . $method;
            $map[$key] = isset($map[$key]) ? array_merge($map[$key], $fields) : $fields;
        } elseif ($method === null) {
            $stat['skipped']++;
        }
        $off = $end;
    }
}

ksort($map);
$stat['actions'] = count($map);
foreach ($map as $fields) {
    $stat['fields'] += count($fields);
}

$json = json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (@file_put_contents($out, $json . "\n") === false) {
    fwrite(STDERR, "写入失败: $out\n");
    exit(1);
}
echo json_encode(['产物' => $out] + $stat, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
