<?php

/**
 * hmi 模块自检（不依赖 Laravel，只要能跑 php 就行）。
 *
 * 为什么要有这个：模块要能装进任意一台 CMS 站点，装之前必须能回答四个问题——
 *   1. 清单认得出来吗（bundle.json / module.json 字段对不对）
 *   2. 路由指向的控制器方法真的存在吗
 *   3. 视图真的在吗
 *   4. 代码里 DB::table('x') 用到的表，迁移里真的建了吗
 *
 * 用法：php backend/modules/hmi/tools/verify.php
 * 退出码 0 = 全过，1 = 有错。
 */

$root = dirname(__DIR__);
$errors = [];
$warns = [];
$ok = [];

function rel(string $p, string $root): string
{
    return str_replace('\\', '/', substr($p, strlen($root) + 1));
}

// ---------------------------------------------------------------- 1. 清单
$bundleFile = $root . '/bundle.json';
$moduleFile = $root . '/HmiStation/module.json';

foreach ([$bundleFile, $moduleFile] as $f) {
    if (!is_file($f)) {
        $errors[] = '缺清单文件：' . $f;
        continue;
    }
    $j = json_decode((string) file_get_contents($f), true);
    if (!is_array($j)) {
        $errors[] = 'JSON 解析失败：' . rel($f, $root);
        continue;
    }
    $ok[] = '清单可解析：' . rel($f, $root);
}

$bundle = json_decode((string) @file_get_contents($bundleFile), true) ?: [];
$module = json_decode((string) @file_get_contents($moduleFile), true) ?: [];

foreach (['key', 'title', 'version', 'modules'] as $k) {
    if (!array_key_exists($k, $bundle)) {
        $errors[] = "bundle.json 缺字段 $k";
    }
}

if (!preg_match('/^[a-z][a-z0-9_]{2,30}$/', (string) ($bundle['key'] ?? ''))) {
    $errors[] = 'bundle.key 不符合 key_pattern：' . ($bundle['key'] ?? '(空)');
}

$declared = $bundle['modules'] ?? [];
// 磁盘上的模块目录 = 本包一级目录里带 module.json 的那些
$onDisk = [];
foreach (scandir($root) ?: [] as $n) {
    if ($n === '.' || $n === '..') {
        continue;
    }
    if (is_dir($root . '/' . $n) && is_file($root . '/' . $n . '/module.json')) {
        $onDisk[] = $n;
    }
}
sort($onDisk);
if ((array) $declared !== $onDisk) {
    // HmiStation 是唯一模块目录，声明必须与磁盘一致
    $warns[] = 'bundle.modules 与磁盘目录不一致：声明 ' . json_encode($declared) . '，磁盘 ' . json_encode($onDisk);
} else {
    $ok[] = '模块目录与 bundle.modules 一致：' . implode(',', $onDisk);
}

if (($module['bundle'] ?? '') !== ($bundle['key'] ?? '')) {
    $errors[] = 'module.json 的 bundle 字段没有指向本包 key';
}

// ---------------------------------------------------------------- 2. 路由 → 控制器方法
$mapNs = 'App\\Modules\\HmiStation\\';
$dirNs = $root . '/HmiStation/';

$routeFiles = glob($root . '/HmiStation/Routes/*.php') ?: [];
if (!$routeFiles) {
    $errors[] = 'Routes 目录下没有任何路由文件';
}

$targets = [];
foreach ($routeFiles as $rf) {
    $src = (string) file_get_contents($rf);
    // [Some::class, 'method'] 或 [\Fq\Class::class, 'method']
    if (preg_match_all('/\[\s*([\\\\A-Za-z0-9_]+)::class\s*,\s*[\'"]([A-Za-z0-9_]+)[\'"]\s*\]/', $src, $m, PREG_SET_ORDER)) {
        foreach ($m as $one) {
            $targets[] = ['file' => rel($rf, $root), 'class' => $one[1], 'method' => $one[2]];
        }
    }
}

// 把路由文件里 use 进来的短类名补全
$useMap = [];
foreach ($routeFiles as $rf) {
    $src = (string) file_get_contents($rf);
    if (preg_match_all('/^use\s+([\\\\A-Za-z0-9_]+);/m', $src, $m)) {
        foreach ($m[1] as $fq) {
            $short = substr($fq, (int) strrpos($fq, '\\') + 1);
            $useMap[$short] = $fq;
        }
    }
}

$loaded = [];
foreach ($targets as $t) {
    $fq = ltrim($t['class'], '\\');
    if (!str_contains($fq, '\\')) {
        $fq = $useMap[$fq] ?? $fq;
    }

    if (!str_starts_with($fq, $mapNs)) {
        $warns[] = "路由指向模块外的类：{$fq}（{$t['file']}）";
        continue;
    }

    $rel = substr($fq, strlen($mapNs));
    $file = $dirNs . str_replace('\\', '/', $rel) . '.php';

    if (!is_file($file)) {
        $errors[] = "类文件不存在：{$fq} → " . rel($file, $root);
        continue;
    }

    if (!isset($loaded[$file])) {
        try {
            require_once $file;
        } catch (\Throwable $e) {
            $errors[] = 'require 失败：' . rel($file, $root) . ' → ' . $e->getMessage();
            continue;
        }
        $loaded[$file] = true;
    }

    if (!class_exists($fq)) {
        $errors[] = "类名与文件不符（命名空间或类名写错）：{$fq}";
        continue;
    }

    if (!method_exists($fq, $t['method'])) {
        $errors[] = "方法不存在：{$fq}::{$t['method']}（{$t['file']}）";
        continue;
    }

    $ok[] = "路由目标存在：{$fq}::{$t['method']}";
}

// ---------------------------------------------------------------- 3. 视图
$viewDir = $root . '/HmiStation/resources/views';
$views = [];
foreach ($routeFiles as $rf) {
    $src = (string) file_get_contents($rf);
}
// 控制器里 view('hmi::xxx')
foreach (glob($dirNs . 'Controllers/*.php') ?: [] as $cf) {
    $src = (string) file_get_contents($cf);
    if (preg_match_all("/(?:view|page)\(\s*'hmi::([A-Za-z0-9_.\\-]+)'/", $src, $m)) {
        foreach ($m[1] as $v) {
            $views[$v] = true;
        }
    }
}
// 视图里 extends / include 的 hmi::xxx
foreach (glob($viewDir . '/*.blade.php') ?: [] as $vf) {
    $src = (string) file_get_contents($vf);
    if (preg_match_all("/@(?:extends|include)\(\s*'hmi::([A-Za-z0-9_.\\-]+)'/", $src, $m)) {
        foreach ($m[1] as $v) {
            $views[$v] = true;
        }
    }
}
foreach (array_keys($views) as $v) {
    $p = $viewDir . '/' . str_replace('.', '/', $v) . '.blade.php';
    if (!is_file($p)) {
        $errors[] = "视图不存在：hmi::$v → " . rel($p, $root);
    } else {
        $ok[] = "视图存在：hmi::$v";
    }
}

// ---------------------------------------------------------------- 4. 表：迁移 vs 代码
$migSql = '';
foreach (glob($root . '/migrations/*.php') ?: [] as $mf) {
    $migSql .= (string) file_get_contents($mf);
}
preg_match_all("/Schema::create\(\s*'([a-z0-9_]+)'/", $migSql, $m);
$created = $m[1] ?? [];

$used = [];
foreach (glob($dirNs . '{Controllers,Support,Http/Middleware}/*.php', GLOB_BRACE) ?: [] as $cf) {
    $src = (string) file_get_contents($cf);
    if (preg_match_all("/DB::table\(\s*'([a-z0-9_]+)'/", $src, $mm)) {
        foreach ($mm[1] as $tbl) {
            $used[$tbl] = true;
        }
    }
}
foreach (glob($dirNs . 'Controllers/*.php') ?: [] as $cf) {
    $src = (string) file_get_contents($cf);
    if (preg_match_all("/\['(hmi_[a-z0-9_]+)'/", $src, $mm)) {
        foreach ($mm[1] as $tbl) {
            $used[$tbl] = true;
        }
    }
}

foreach (array_keys($used) as $tbl) {
    if (!in_array($tbl, $created, true)) {
        $errors[] = "代码用到表 $tbl，但迁移里没建";
    } else {
        $ok[] = "表已建：$tbl";
    }
}

// ---------------------------------------------------------------- 输出
$green = "\033[32m";
$red = "\033[31m";
$yellow = "\033[33m";
$reset = "\033[0m";

echo "\n== hmi 模块自检 ==\n";
foreach ($ok as $line) {
    echo "  {$green}OK{$reset}   $line\n";
}
foreach ($warns as $line) {
    echo "  {$yellow}WARN{$reset} $line\n";
}
foreach ($errors as $line) {
    echo "  {$red}FAIL{$reset} $line\n";
}

printf("\n结果：通过 %d，警告 %d，失败 %d\n", count($ok), count($warns), count($errors));

exit($errors ? 1 : 0);
