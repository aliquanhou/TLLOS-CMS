<?php

/**
 * 升级器落地动作冒烟：用真 tar 包、真文件跑一遍「写 → 改坏 → 回滚」
 *
 *   php backend/tests/Updater/smoke-package.php
 *
 * 验的是包布局（manifest.json + files/ + migrations/）与 Applier 的实际字节行为，
 * 不依赖 Laravel，也不需要数据库。
 */

require_once __DIR__ . '/../../app/Support/Updater/VersionGate.php';
require_once __DIR__ . '/../../app/Support/Updater/FilePlan.php';
require_once __DIR__ . '/../../app/Support/Updater/Manifest.php';
require_once __DIR__ . '/../../app/Support/Updater/Applier.php';

use App\Support\Updater\Applier;
use App\Support\Updater\FilePlan;
use App\Support\Updater\Manifest;

$pass = 0;
$fail = 0;
$failed = [];

function check(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail, $failed;
    if ($cond) {
        $pass++;
        return;
    }
    $fail++;
    $failed[] = $name . ($detail !== '' ? ' — ' . $detail : '');
}

function put(string $file, string $content): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    file_put_contents($file, $content);
}

function rmTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

$base = sys_get_temp_dir() . '/tllos-smoke-' . getmypid();
rmTree($base);

$root = $base . '/install';
$stage = $base . '/stage';
$stage2 = $base . '/stage2';
$snap = $base . '/snap';
$pkg = $base . '/tllos-1.2.0.tar.gz';

try {
    // 1) 造一个「线上」：两个旧文件
    put($root . '/app/A.php', 'OLD-A');
    put($root . '/app/C.php', 'OLD-C');
    put($root . '/app/Keep.php', 'KEEP');

    // 2) 造更新包：manifest + files + migrations
    put($stage . '/files/app/A.php', 'NEW-A');
    put($stage . '/files/app/B/New.php', 'NEW-B');
    put($stage . '/migrations/2026_12_31_000100_add_x.php', "<?php\n// mig\n");

    $manifest = [
        'version' => '1.2.0',
        'released' => '2026-12-31',
        'channel' => 'stable',
        'min_php' => '>=8.2',
        'requires' => '1.1.0',
        'notes' => '冒烟用',
        'files' => [
            ['path' => 'app/A.php', 'sha256' => hash_file('sha256', $stage . '/files/app/A.php'), 'size' => 5],
            ['path' => 'app/B/New.php', 'sha256' => hash_file('sha256', $stage . '/files/app/B/New.php'), 'size' => 5],
        ],
        'delete' => ['app/C.php'],
        'migrations' => [
            ['file' => '2026_12_31_000100_add_x.php', 'sha256' => hash_file('sha256', $stage . '/migrations/2026_12_31_000100_add_x.php')],
        ],
    ];
    put($stage . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    // 3) 打真 tar 包并解到 stage2 —— 验的是线上真正会发生的解包路径
    exec(sprintf('tar czf %s -C %s . 2>&1', escapeshellarg($pkg), escapeshellarg($stage)), $o, $c);
    check('打包成功', $c === 0 && is_file($pkg), implode(' ', $o));

    mkdir($stage2, 0755, true);
    exec(sprintf('tar xzf %s -C %s 2>&1', escapeshellarg($pkg), escapeshellarg($stage2)), $o2, $c2);
    check('解包成功', $c2 === 0, implode(' ', $o2));
    check('解包后有 manifest', is_file($stage2 . '/manifest.json'));

    // 4) 读包内清单并校验
    $m = Manifest::fromJson((string) file_get_contents($stage2 . '/manifest.json'));
    check('清单合法', $m->isValid(), implode(' / ', $m->errors));
    check('版本 1.2.0', $m->version() === '1.2.0');
    check('迁移读到 1 个', count($m->migrations()) === 1);

    // 5) 出计划
    $plan = FilePlan::build($m->fileEntries(), $m->deleteEntries(), $root);
    check('计划无错', $plan['errors'] === [], implode(' / ', $plan['errors']));
    check('新增 1（B/New.php）', count($plan['create']) === 1);
    check('覆盖 1（A.php）', count($plan['replace']) === 1);
    check('删除 1（C.php）', count($plan['delete']) === 1);

    // 6) 先做快照（和命令里 createSnapshot 的产物同构）
    put($snap . '/files/app/A.php', (string) file_get_contents($root . '/app/A.php'));
    put($snap . '/files/app/C.php', (string) file_get_contents($root . '/app/C.php'));
    $ops = [];
    foreach (FilePlan::touchedPaths($plan) as $rel) {
        $f = $root . '/' . $rel;
        $ops[] = [
            'path' => $rel,
            'existed' => is_file($f),
            'sha256' => is_file($f) ? hash_file('sha256', $f) : '',
        ];
    }
    put($snap . '/state.json', json_encode(['ops' => $ops], JSON_UNESCAPED_UNICODE));

    // 7) 真写
    $n = Applier::applyWrites($root, $stage2, $plan);
    check('写入计数 3（2 写 + 1 删）', $n === 3, (string) $n);
    check('A 被覆盖', file_get_contents($root . '/app/A.php') === 'NEW-A');
    check('B 被新建', is_file($root . '/app/B/New.php'));
    check('C 被删除', !is_file($root . '/app/C.php'));
    check('未点名的 Keep 没被动', file_get_contents($root . '/app/Keep.php') === 'KEEP');

    // 8) 回滚
    $r = Applier::restoreFromSnapshot($root, $snap, FilePlan::touchedPaths($plan));
    check('回滚处理 3 个', $r === 3, (string) $r);
    check('A 回到旧字节', file_get_contents($root . '/app/A.php') === 'OLD-A');
    check('B 被撤掉', !is_file($root . '/app/B/New.php'));
    check('C 回来了', file_get_contents($root . '/app/C.php') === 'OLD-C');
    check('Keep 仍是原样', file_get_contents($root . '/app/Keep.php') === 'KEEP');

    // 9) 篡改包内容必须被拦：改了字节但清单没改
    put($stage2 . '/files/app/A.php', 'TAMPERED');
    $threw = '';
    try {
        Applier::applyWrites($root, $stage2, $plan);
    } catch (Throwable $e) {
        $threw = $e->getMessage();
    }
    check('内容被篡改时中止', str_contains($threw, 'sha256 不符'), $threw);
    check('被篡改后 A 仍是旧字节', file_get_contents($root . '/app/A.php') === 'OLD-A');

    // 10) 包里缺文件必须被拦
    @unlink($stage2 . '/files/app/B/New.php');
    $threw2 = '';
    try {
        Applier::applyWrites($root, $stage2, $plan);
    } catch (Throwable $e) {
        $threw2 = $e->getMessage();
    }
    check('包缺文件时中止', str_contains($threw2, '包里缺文件'), $threw2);
} finally {
    rmTree($base);
}

echo "\n通过 {$pass}，失败 {$fail}\n";
if ($fail > 0) {
    foreach ($failed as $f) {
        echo '  - ' . $f . "\n";
    }
    exit(1);
}
echo "全部通过\n";
exit(0);
