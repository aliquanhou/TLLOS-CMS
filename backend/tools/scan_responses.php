<?php
/**
 * scan_responses.php —— 租户站响应形态与分页写法盘点（只读，启发式统计）。
 *
 * 目的：在动响应壳之前先拿到真实分布，避免「凭感觉说统一」。
 * 统计口径是正则启发式，结论用于排优先级，不作为逐行审计依据。
 *
 * 用法：php8.2 scan_responses.php [--root=/var/www/tllos/_saas/core] [--out=/root/response-scan.json]
 */

$root = '/var/www/tllos/_saas/core';
$out = '/root/response-scan.json';
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--root=')) {
        $root = rtrim(substr($a, 7), '/');
    } elseif (str_starts_with($a, '--out=')) {
        $out = substr($a, 6);
    }
}

$dirs = [$root . '/app'];
$files = [];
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

$res = [
    '扫描文件数' => count($files),
    '控制器文件数' => 0,
    // 成功壳
    '旧壳_code0' => 0,
    '旧壳_msg字段' => 0,
    'data_包裹' => 0,
    // 错误
    'abort调用' => 0,
    'abort状态码' => [],
    'json带状态码' => 0,
    'json状态码' => [],
    '抛ValidationException' => 0,
    '抛HttpException' => 0,
    // 分页
    'paginate' => 0,
    'simplePaginate' => 0,
    'per_page参数' => 0,
    // 统一封装
    '统一响应helper' => 0,
    '控制器列表' => [],
];
$perFile = [];

foreach ($files as $file) {
    $src = @file_get_contents($file);
    if ($src === false) {
        continue;
    }
    $rel = str_replace($root . '/', '', $file);
    $isController = str_contains($rel, 'Controller.php');
    if ($isController) {
        $res['控制器文件数']++;
    }

    $hit = [];

    // 旧壳：'code' => 0 / 'code'=>200
    $c0 = preg_match_all('/[\'"]code[\'"]\s*=>\s*(0|200)\b/', $src);
    $cm = preg_match_all('/[\'"]msg[\'"]\s*=>/', $src);
    $dn = preg_match_all('/[\'"]data[\'"]\s*=>/', $src);
    if ($c0) {
        $res['旧壳_code0'] += $c0;
        $hit[] = "code0×$c0";
    }
    if ($cm) {
        $res['旧壳_msg字段'] += $cm;
    }
    if ($dn) {
        $res['data_包裹'] += $dn;
    }

    // abort(4xx)
    if (preg_match_all('/abort\(\s*(\d{3})/', $src, $m)) {
        $res['abort调用'] += count($m[1]);
        foreach ($m[1] as $code) {
            $res['abort状态码'][$code] = ($res['abort状态码'][$code] ?? 0) + 1;
        }
        $hit[] = 'abort×' . count($m[1]);
    }

    // response()->json(..., status)
    if (preg_match_all('/response\(\)\s*->\s*json\([^;]*?,\s*(\d{3})\s*\)/s', $src, $m)) {
        $res['json带状态码'] += count($m[1]);
        foreach ($m[1] as $code) {
            $res['json状态码'][$code] = ($res['json状态码'][$code] ?? 0) + 1;
        }
        $hit[] = 'json状态×' . count($m[1]);
    }

    if (preg_match_all('/ValidationException/', $src)) {
        $res['抛ValidationException'] += preg_match_all('/throw\s+new\s+ValidationException/', $src);
    }
    if (preg_match_all('/throw\s+new\s+HttpException/', $src)) {
        $res['抛HttpException'] += preg_match_all('/throw\s+new\s+HttpException/', $src);
    }

    if (preg_match_all('/->paginate\(/', $src)) {
        $res['paginate'] += preg_match_all('/->paginate\(/', $src);
        $hit[] = 'paginate';
    }
    if (preg_match_all('/->simplePaginate\(/', $src)) {
        $res['simplePaginate'] += preg_match_all('/->simplePaginate\(/', $src);
    }
    if (preg_match_all('/[\'"]per_page[\'"]/', $src)) {
        $res['per_page参数'] += preg_match_all('/[\'"]per_page[\'"]/', $src);
    }

    if (preg_match_all('/(ApiResponse|apiResponse|respond\(|success\(|fail\()/', $src, $m)) {
        $res['统一响应helper'] += count($m[1]);
    }

    if ($hit) {
        $perFile[$rel] = $hit;
    }
}

arsort($res['abort状态码']);
arsort($res['json状态码']);
ksort($perFile);
$res['改动最集中的文件'] = array_slice($perFile, 0, 25, true);

$json = json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents($out, $json . "\n");

echo json_encode([
    '产物' => $out,
    '扫描文件数' => $res['扫描文件数'],
    '控制器文件数' => $res['控制器文件数'],
    '旧壳 code=>0 出现次数' => $res['旧壳_code0'],
    'abort 调用' => $res['abort调用'],
    'abort 状态码分布' => $res['abort状态码'],
    'response()->json 带状态码' => $res['json带状态码'],
    'json 状态码分布' => $res['json状态码'],
    'paginate' => $res['paginate'],
    'simplePaginate' => $res['simplePaginate'],
    'per_page 参数出现' => $res['per_page参数'],
    '统一响应 helper' => $res['统一响应helper'],
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
