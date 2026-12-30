<?php
/**
 * scan_response_schema.php —— 静态抽取控制器返回体的字段（只认数组字面量）。
 *
 * 目的：响应字段没法凭空写，只能从代码里真实出现的 `success(['a'=>..., 'b'=>...])`
 * 或 `response()->json([...])` 抽。抽不到的（`success($order)` 这类直接吐模型/变量的）
 * 如实记为 dynamic，不猜结构。
 *
 * 用法：php8.2 scan_response_schema.php [--root=/var/www/tllos/_saas/core] [--out=/root/response-schema-map.json]
 *
 * 产物：{ "Ns\\Class@method": { "literal": {"字段": "类型提示"}, "dynamic": true, "calls": 3 } }
 */

$root = '/var/www/tllos/_saas/core';
$out = '/root/response-schema-map.json';
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--root=')) {
        $root = rtrim(substr($a, 7), '/');
    } elseif (str_starts_with($a, '--out=')) {
        $out = substr($a, 6);
    }
}

function readBalancedStr(string $src, int $start): ?array
{
    $open = $src[$start];
    $pairs = ['[' => ']', '(' => ')', '{' => '}'];
    if (!isset($pairs[$open])) {
        return null;
    }
    $close = $pairs[$open];
    $len = strlen($src);
    $depth = 0;
    $i = $start;
    while ($i < $len) {
        $c = $src[$i];
        if ($c === "'" || $c === '"') {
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

function splitTopLevel(string $body): array
{
    $parts = [];
    $buf = '';
    $depth = 0;
    $len = strlen($body);
    $i = 0;
    while ($i < $len) {
        $c = $body[$i];
        if ($c === "'" || $c === '"') {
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

function guessType(string $value): string
{
    $v = trim($value);
    if ($v === '') {
        return 'unknown';
    }
    if ($v[0] === "'" || $v[0] === '"') {
        return 'string';
    }
    if ($v[0] === '[') {
        return 'array';
    }
    if ($v === 'true' || $v === 'false') {
        return 'boolean';
    }
    if ($v === 'null') {
        return 'null';
    }
    if (preg_match('/^-?\d+$/', $v)) {
        return 'integer';
    }
    if (preg_match('/^-?\d+\.\d+$/', $v)) {
        return 'number';
    }
    if ($v[0] === '$') {
        return 'unknown';
    }
    return 'unknown';
}

function unquoteStr(string $s): string
{
    $s = trim($s);
    if ($s !== '' && ($s[0] === "'" || $s[0] === '"')) {
        return substr($s, 1, -1);
    }
    return $s;
}

function methodAt(string $src, int $pos): ?string
{
    $head = substr($src, 0, $pos);
    if (preg_match_all('/function\s+([A-Za-z_]\w*)\s*\(/', $head, $m)) {
        return end($m[1]);
    }
    return null;
}

$files = [];
foreach ([$root . '/app', $root . '/modules'] as $d) {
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
$stat = ['files' => 0, 'calls' => 0, 'literal_actions' => 0, 'dynamic_only' => 0];

foreach ($files as $file) {
    $src = @file_get_contents($file);
    if ($src === false) {
        continue;
    }
    $hasSuccess = str_contains($src, '->success(') || str_contains($src, 'response()->json(');
    if (!$hasSuccess) {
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

    $needles = ['->success(', '->error(', 'response()->json('];
    $positions = [];
    foreach ($needles as $needle) {
        $off = 0;
        while (($p = strpos($src, $needle, $off)) !== false) {
            $positions[$p] = $needle;
            $off = $p + strlen($needle);
        }
    }
    ksort($positions);

    foreach ($positions as $p => $needle) {
        $method = methodAt($src, $p);
        if ($method === null) {
            continue;
        }
        $argStart = $p + strlen($needle);
        // 跳过空白，第一个参数若是 [ 则解析
        $i = $argStart;
        $len = strlen($src);
        while ($i < $len && ctype_space($src[$i])) {
            $i++;
        }
        $key = ($ns !== '' ? $ns . '\\' : '') . $cls . '@' . $method;
        if (!isset($map[$key])) {
            $map[$key] = ['literal' => [], 'dynamic' => false, 'calls' => 0];
        }
        $map[$key]['calls']++;
        $stat['calls']++;

        if ($i < $len && $src[$i] === '[') {
            $rb = readBalancedStr($src, $i);
            if ($rb === null) {
                continue;
            }
            [$body, ] = $rb;
            foreach (splitTopLevel($body) as $part) {
                $raw = explode('=>', $part, 2);
                if (count($raw) < 2) {
                    continue;
                }
                $k = unquoteStr($raw[0]);
                if ($k === '' || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $k)) {
                    continue;
                }
                $t = guessType($raw[1]);
                if (!isset($map[$key]['literal'][$k])) {
                    $map[$key]['literal'][$k] = $t;
                } elseif ($map[$key]['literal'][$k] !== $t) {
                    // 同一字段不同类型，降级为 unknown
                    $map[$key]['literal'][$k] = 'unknown';
                }
            }
        } else {
            // 直接返回变量 / null / 模型
            $map[$key]['dynamic'] = true;
        }
    }
}

ksort($map);
foreach ($map as $k => $v) {
    if ($v['literal'] !== []) {
        $stat['literal_actions']++;
    } elseif ($v['dynamic']) {
        $stat['dynamic_only']++;
    }
}

$stat['actions'] = count($map);
file_put_contents($out, json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");

echo json_encode(['产物' => $out] + $stat, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
