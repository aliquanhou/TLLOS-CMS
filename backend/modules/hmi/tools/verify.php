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
    // 非 hmi_ 前缀的是宿主表（admins / admin_roles 这类），模块不建也不该建，只确认它属于已知依赖
    if (!str_starts_with($tbl, 'hmi_')) {
        if (in_array($tbl, ['admins', 'admin_roles'], true)) {
            $ok[] = '依赖宿主表：' . $tbl;
        } else {
            $warns[] = '引用了不在已知清单里的宿主表：' . $tbl;
        }
        continue;
    }

    if (!in_array($tbl, $created, true)) {
        $errors[] = '代码用到表 ' . $tbl . '，但迁移里没建';
    } else {
        $ok[] = '表已建：' . $tbl;
    }
}

// ---------------------------------------------------------------- 5. 处置白名单（不许有自由输入）
$rcFile = $dirNs . 'Support/RcCommands.php';
if (!is_file($rcFile)) {
    $errors[] = '缺远程处置白名单：Support/RcCommands.php';
} else {
    $rsrc = (string) file_get_contents($rcFile);

    // 白名单必须与 261 需求书一致，多一个少一个都要报。
    // 前 10 条是 §6 的处置按钮，最后一条是 W3-7 两边对账用的只读查询。
    $want = [
        'GET safety', 'GET prot', 'GET prot.log 8', 'GET jd.loop', 'GET rpm', 'GET jcq.check',
        'CMD prot.clr', 'CMD motor stop', 'CMD safety.sync', 'CMD reboot',
        'GET rc.log 10',
    ];
    $have = [];
    foreach ($want as $w) {
        if (str_contains($rsrc, "'" . $w . "' =>")) {
            $have[] = $w;
        } else {
            $errors[] = "白名单缺命令：$w";
        }
    }
    if (count($have) === count($want)) {
        $ok[] = '处置白名单 11 条齐全（10 处置按钮 + 1 对账查询）';
    }

    // 危险命令必须有带机号的确认文案，且以"确认？"收尾
    $dangerCount = substr_count($rsrc, "'danger' => true");
    $ok[] = "写命令 {$dangerCount} 条标记为危险（页面二次确认）";
    if ($dangerCount < 4) {
        $errors[] = "写命令少于 4 条，实际 {$dangerCount}";
    }
    foreach ([['CMD prot.clr', '清故障'], ['CMD motor stop', '停机'], ['CMD safety.sync', '推入同步'], ['CMD reboot', '重启 HMI']] as [$cmd, $label]) {
        if (!preg_match("/'" . preg_quote($cmd, '/') . "' => \[(.*?)\n        \],/s", $rsrc, $m)) {
            $errors[] = "白名单里找不到 $cmd 的定义";
            continue;
        }
        $block = $m[1];
        if (!str_contains($block, '{machine}')) {
            $errors[] = "$cmd 的确认文案没带机号占位 {machine}";
        }
        if (!str_contains($block, '确认？')) {
            $errors[] = "$cmd 的确认文案没有以“确认？”收尾";
        }
        if (str_contains($block, "'confirm' => null")) {
            $errors[] = "$cmd 是写命令，但 confirm 为 null";
        } else {
            $ok[] = "写命令确认文案可用：$label";
        }
    }

    // 页面必须只出按钮，不能有让用户自己敲命令的输入框
    $devView = $viewDir . '/device.blade.php';
    if (is_file($devView)) {
        $vsrc = (string) file_get_contents($devView);
        if (preg_match('/<input[^>]+name=["\']verb["\']/i', $vsrc)) {
            $errors[] = 'device.blade.php 里出现了 name="verb" 的输入框——处置命令必须只能点按钮';
        } else {
            $ok[] = 'device.blade.php 无命令输入框（只能点固定按钮）';
        }
    }
}

// ---------------------------------------------------------------- 6. 后台命令与调度对得上
$cmdDir = $dirNs . 'Commands';
$sigs = [];
foreach (glob($cmdDir . '/*.php') ?: [] as $cf) {
    $src = (string) file_get_contents($cf);
    if (preg_match('/\$signature\s*=\s*[\'"]([^\'"]+)[\'"]/', $src, $m)) {
        $sigs[] = $m[1];
    } else {
        $errors[] = '命令类没有 $signature：' . rel($cf, $root);
    }
}
if ($sigs) {
    $ok[] = '模块命令：' . implode('、', $sigs);
}

$schedFile = $dirNs . 'Routes/schedule.php';
if (!is_file($schedFile)) {
    $errors[] = '缺 Routes/schedule.php（定时任务不会生效）';
} else {
    preg_match_all("/['\"]hmi:([a-z]+)/", (string) file_get_contents($schedFile), $m);
    $names = array_unique($m[0] ?? []);
    // $signature 形如 "hmi:prune {--dry}"，比较时只取命令名
    $cmdNames = array_map(fn ($s) => explode(' ', trim($s))[0], $sigs);
    foreach ($names as $n) {
        $n = trim($n, "'\"");
        if (!in_array($n, $cmdNames, true)) {
            $errors[] = "schedule.php 引用了不存在的命令：$n";
        }
    }
    $ok[] = '调度引用的命令都存在：' . implode('、', array_map(fn ($x) => trim($x, "'\""), $names));
}

// ---------------------------------------------------------------- 7. 契约条款守门
// 这些点错了不会报错，只会让验收命令对不上号，所以单独拿正则盯住。
$intake = (string) @file_get_contents($dirNs . 'Controllers/IntakeController.php');
$act = (string) @file_get_contents($dirNs . 'Controllers/ActionController.php');
$auth = (string) @file_get_contents($dirNs . 'Http/Middleware/HmiAuth.php');
$prune = (string) @file_get_contents($dirNs . 'Commands/Prune.php');
$guest = (string) @file_get_contents($dirNs . 'Routes/guest.php');
$webRoutes = (string) @file_get_contents($dirNs . 'Routes/web.php');
$snap = (string) @file_get_contents($dirNs . 'Support/SnapshotService.php');

$guards = [
    ['W1-1 错 key 回 403（§10 第 2 条）', (bool) preg_match("/say\(403,\s*'bad key'\)/", $intake)],
    // 真机固件只发 X-HMI-Key 头、body 无 key：只认 body 会让每一台真机都 422
    ['W1-1 认 X-HMI-Key 请求头（固件形态）', str_contains($intake, "header('X-HMI-Key')")],
    ['W1-1 坏 JSON 回 400', (bool) preg_match("/say\(400,\s*'bad json'\)/", $intake)],
    ['W1-1 超 4KB 回 413', (bool) preg_match('/say\(413,/', $intake)],
    ['W1-6 单 IP 限流 20 req/s 回 429', str_contains($intake, 'RATE_PER_SEC') && str_contains($intake, 'overRate')],
    ['W1-7 不支持的 v 只留证不回 5xx', str_contains($intake, 'unsupported-v')],
    ['W1-2 报警 5 分钟去重窗口', str_contains($intake, 'DEDUP_MINUTES')],
    ['W3-6 每机每分钟限 5 次处置', str_contains($act, 'PER_MINUTE')],
    ['W4-6 同命令 5 秒内合并（防误触）', str_contains($act, 'MERGE_SECONDS')],
    ['W4-3 两级权限 canOperate', str_contains($auth, 'function canOperate')],
    ['W4-3 无权限也留审计', str_contains($act, '权限不足')],
    ['W5-1 /metrics 端点存在', str_contains($guest, 'hmi/metrics') && str_contains($intake, 'function metrics')],
    ['W5-5 报警保留期可配（默认 90 天）', str_contains($prune, '--alarm-days=90')],
    ['W5-5 未处理报警不删', str_contains($prune, "'handled', true")],
    ['W3-1 连接失败重连一次', str_contains((string) @file_get_contents($dirNs . 'Support/RcClient.php'), '已重连 1 次')],
    // 固件 push.url 只填 host:port 时会自动补 /hmi/alarm：站点必须有这条 POST 别名，
    // 否则现场按默认填法一条也发不进来（实测 405）。
    ['W1-1 /hmi/alarm 别名存在且摘 CSRF', str_contains($webRoutes, "Route::post('alarm'") && str_contains($webRoutes, 'withoutMiddleware')],
    // 现场三种报文格式并存，统一按 = 切会把 nd.cfg/nd.actpat 全读成空
    ['W1-3 快照解析按 obj 分流三格式', str_contains($snap, 'parseFull') && str_contains($snap, "'pair'") && str_contains($snap, "'kv'")],
    ['W1-3 mig "无迁移" 去引号', str_contains($snap, 'function unquote')],
    ['W1-3 规模以 nd.cfg 为准', str_contains($snap, 'function size') && str_contains($snap, "'nd.cfg'")],
];

foreach ($guards as [$label, $pass]) {
    if ($pass) {
        $ok[] = '契约守门：' . $label;
    } else {
        $errors[] = '契约守门未过：' . $label;
    }
}

// ---------------------------------------------------------------- 8. 部署漂移检测
// 单源原则：模块只有 E:\TLLOS-CMS 一份权威源，线上目录是部署产物。
// 部署时随包生成 manifest.sha256（tools/make-manifest.php），线上任何文件被改动、
// 缺失或多出来，这里立刻 FAIL —— 不用等下一次事故才发现"线上跟本地对不上"。
$manifestFile = $root . '/manifest.sha256';
if (!is_file($manifestFile)) {
    $warns[] = '缺 manifest.sha256：本次跳过部署漂移检测（在源仓库跑 php tools/make-manifest.php 生成）';
} else {
    $want = [];
    foreach (preg_split('/\R/', (string) file_get_contents($manifestFile)) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $parts = preg_split('/\s{2,}/', trim($line), 2);
        if (count($parts) === 2) {
            $want[$parts[1]] = $parts[0];
        }
    }
    $drift = [];
    $seen = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        if ($rel === 'manifest.sha256') {
            continue;
        }
        $seen[$rel] = true;
        if (!isset($want[$rel])) {
            $drift[] = '多出来 ' . $rel;
        } elseif ($want[$rel] !== hash_file('sha256', $f->getPathname())) {
            $drift[] = '被改过 ' . $rel;
        }
    }
    foreach ($want as $rel => $_) {
        if (!isset($seen[$rel])) {
            $drift[] = '缺失 ' . $rel;
        }
    }
    if ($drift) {
        foreach (array_slice($drift, 0, 8) as $d) {
            $errors[] = '部署漂移：' . $d;
        }
        if (count($drift) > 8) {
            $errors[] = '部署漂移：另有 ' . (count($drift) - 8) . ' 处（共 ' . count($drift) . ' 处）';
        }
        $errors[] = '代码不是从单源部署的，别再往下查功能——先让线上回到源仓库那一版';
    } else {
        $ok[] = '部署漂移检测：' . count($want) . ' 个文件与单源 manifest 一致';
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
