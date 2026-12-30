<?php

/**
 * 生成 manifest.sha256 —— 模块的"单源指纹"。
 *
 * 为什么要它：模块只有 E:\TLLOS-CMS 一份权威源，线上目录是部署产物。
 * 但生产目录不在任何仓库里，谁改了一行没人知道。把源仓库的逐文件 sha256 随包发到线上，
 * verify.php 每次运行都会比对：被改、缺失、多出来，一律 FAIL。
 *
 * 用法：
 *   cd backend/modules/hmi && php tools/make-manifest.php
 *   （改完代码就必须重跑一次，否则 verify 会报漂移——这正是目的）
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$rows = [];

$it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);

foreach ($it as $f) {
    /** @var SplFileInfo $f */
    if (!$f->isFile()) {
        continue;
    }
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    if ($rel === 'manifest.sha256') {
        continue;
    }
    $rows[$rel] = hash_file('sha256', $f->getPathname());
}

ksort($rows);

$lines = [];
foreach ($rows as $rel => $hash) {
    $lines[] = $hash . '  ' . $rel;
}

$target = $root . '/manifest.sha256';
file_put_contents($target, implode("\n", $lines) . "\n");

printf("manifest.sha256：%d 个文件 -> %s\n", count($rows), $target);
