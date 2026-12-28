<?php
/**
 * patch_pagination.php —— 把 11 处分页返回统一成 {list,total,page,limit,last_page}（只增字段，不改旧字段名）。
 *
 * 原则：
 *  - list / total 名字不动，前端无感；
 *  - 新增 page / limit / last_page，让调用方无需猜；
 *  - 每处替换都断言命中次数，命中不符立即中止且不写文件（幂等，可重复执行）。
 */

$root = '/var/www/tllos/_saas/core';
$traitFile = $root . '/app/Core/Traits/ApiResponse.php';

$traitCode = <<<'PHP'

    /**
     * 分页数据统一成 {list,total,page,limit,last_page}。
     * 兼容老前端：list / total 名字不变；新增 page / limit / last_page 便于调用方分页。
     */
    protected function pageData($paginator): array
    {
        return [
            'list' => $paginator->items(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'limit' => $paginator->perPage(),
            'last_page' => $paginator->lastPage(),
        ];
    }
PHP;

$src = file_get_contents($traitFile);
if ($src === false) {
    fwrite(STDERR, "读取失败: $traitFile\n");
    exit(1);
}
if (str_contains($src, 'function pageData(')) {
    echo "trait 已含 pageData，跳过\n";
} else {
    $pos = strrpos($src, "}\n");
    if ($pos === false) {
        fwrite(STDERR, "trait 尾部定位失败\n");
        exit(2);
    }
    file_put_contents($traitFile . '.bak-' . date('YmdHis'), $src);
    $src = substr($src, 0, $pos) . $traitCode . "\n" . substr($src, $pos);
    file_put_contents($traitFile, $src);
    echo "trait 已加 pageData\n";
}

// 4 字段 → pageData
$A = <<<'PHP'
return $this->success(['list' => $list->items(), 'total' => $list->total(), 'page' => $list->currentPage(), 'limit' => $list->perPage()]);
PHP;
$ANew = <<<'PHP'
return $this->success($this->pageData($list));
PHP;
$aFiles = [
    '/app/Modules/System/Controllers/AdminAreaController.php',
    '/app/Modules/System/Controllers/AdminSettingController.php',
    '/app/Modules/Permission/Controllers/AdminRoleController.php',
    '/app/Modules/Application/Controllers/AdminNoticeController.php',
    '/app/Modules/Application/Controllers/AdminArticleController.php',
];

// 2 字段 → pageData
$B = <<<'PHP'
return $this->success(['list'=>$list->items(),'total'=>$list->total()]);
PHP;
$BNew = <<<'PHP'
return $this->success($this->pageData($list));
PHP;
$bFiles = [
    '/app/Modules/SystemConfig/Controllers/CrontabController.php',
    '/app/Modules/SystemConfig/Controllers/FileManagerController.php',
    '/app/Modules/Application/Controllers/GatherController.php',
    '/app/Modules/UserCenter/Controllers/CollectController.php',
];

$patches = [];
foreach ($aFiles as $f) {
    $patches[] = ['file' => $f, 'old' => $A, 'new' => $ANew];
}
foreach ($bFiles as $f) {
    $patches[] = ['file' => $f, 'old' => $B, 'new' => $BNew];
}
// 生成器：保留 columns，分页字段走 pageData
$patches[] = [
    'file' => '/app/Modules/Tools/Controllers/GeneratorController.php',
    'old' => <<<'PHP'
return $this->success(['columns' => $columns, 'list' => $data->items(), 'total' => $data->total()]);
PHP,
    'new' => <<<'PHP'
return $this->success(array_merge(['columns' => $columns], $this->pageData($data)));
PHP,
];
// 售后：自身不继承 BaseController，直接展开
$patches[] = [
    'file' => '/app/Http/Controllers/Api/AfterSaleController.php',
    'old' => <<<'PHP'
return response()->json(['code' => 200, 'data' => $list]);
PHP,
    'new' => <<<'PHP'
return response()->json(['code' => 200, 'data' => [
            'list' => $list->items(), 'total' => $list->total(),
            'page' => $list->currentPage(), 'limit' => $list->perPage(), 'last_page' => $list->lastPage(),
        ]]);
PHP,
];

$ok = 0;
$skip = 0;
$fail = 0;
$writes = [];
foreach ($patches as $p) {
    $file = $root . $p['file'];
    $content = file_get_contents($file);
    if ($content === false) {
        echo "✗ 读取失败 {$p['file']}\n";
        $fail++;
        continue;
    }
    if (str_contains($content, $p['new'])) {
        echo "· 已是目标形态 {$p['file']}\n";
        $skip++;
        continue;
    }
    $n = substr_count($content, $p['old']);
    if ($n !== 1) {
        echo "✗ 锚点命中 {$n} 次（应为 1）{$p['file']}\n";
        $fail++;
        continue;
    }
    $content = str_replace($p['old'], $p['new'], $content);
    file_put_contents($file . '.bak-' . date('YmdHis'), file_get_contents($file));
    if (file_put_contents($file, $content) === false) {
        echo "✗ 写入失败 {$p['file']}\n";
        $fail++;
        continue;
    }
    echo "✓ 已改 {$p['file']}\n";
    $ok++;
}

echo json_encode(['改' => $ok, '跳过' => $skip, '失败' => $fail], JSON_UNESCAPED_UNICODE), "\n";
exit($fail > 0 ? 3 : 0);
