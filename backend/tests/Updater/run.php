<?php

/**
 * 升级器纯逻辑自测（不依赖 vendor / Laravel / 数据库）
 *
 *   php backend/tests/Updater/run.php
 *
 * 覆盖：版本闸、路径安全、文件计划、清单校验、互斥锁。
 * 这些是「写之前」的判断，错了会直接毁线上，所以单独能跑、能回归。
 */

require_once __DIR__ . '/../../app/Support/Updater/VersionGate.php';
require_once __DIR__ . '/../../app/Support/Updater/FilePlan.php';
require_once __DIR__ . '/../../app/Support/Updater/Manifest.php';
require_once __DIR__ . '/../../app/Support/Updater/UpdateLock.php';

use App\Support\Updater\FilePlan;
use App\Support\Updater\Manifest;
use App\Support\Updater\UpdateLock;
use App\Support\Updater\VersionGate;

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

function sha(string $s): string
{
    return hash('sha256', $s);
}

$tmpRoot = sys_get_temp_dir() . '/tllos-updater-test-' . getmypid();
@mkdir($tmpRoot . '/app/Http', 0755, true);
@mkdir($tmpRoot . '/storage', 0755, true);

try {
    // ── 1. VersionGate ──
    check('normalize 去 v', VersionGate::normalize(' v1.2.0 ') === '1.2.0');
    check('合法版本', VersionGate::isValid('1.2.0'));
    check('合法预发布', VersionGate::isValid('1.2.0-beta.1'));
    check('非法版本 1.2', !VersionGate::isValid('1.2'));
    check('非法版本 abc', !VersionGate::isValid('abc'));
    check('非法版本带斜杠', !VersionGate::isValid('1.2.0/../x'));

    check('比较 1.0<1.2', VersionGate::compare('1.0.0', '1.2.0') === -1);
    check('比较 1.2=1.2.0', VersionGate::compare('1.2', '1.2.0') === 0);
    check('升版判定', VersionGate::isUpgrade('1.1.0', '1.2.0'));
    check('同版不算升', !VersionGate::isUpgrade('1.2.0', '1.2.0'));
    check('降级判定', VersionGate::isDowngrade('1.2.0', '1.1.0'));

    check('stable 装 stable', VersionGate::channelAllowed('stable', 'stable'));
    check('stable 不许装 beta', !VersionGate::channelAllowed('stable', 'beta'));
    check('beta 可装 stable', VersionGate::channelAllowed('beta', 'stable'));
    check('dev 可装 beta', VersionGate::channelAllowed('dev', 'beta'));
    check('乱写渠道被拒', !VersionGate::channelAllowed('prod', 'stable'));

    check('PHP 8.2 满足 >=8.2', VersionGate::phpSatisfies('>=8.2', '8.2.9'));
    check('PHP 8.2 满足 8.2', VersionGate::phpSatisfies('8.2', '8.2.9'));
    check('PHP 8.1 不满足 >=8.2', !VersionGate::phpSatisfies('>=8.2', '8.1.27'));
    check('PHP 8.3 满足 ^8.2', VersionGate::phpSatisfies('^8.2', '8.3.1'));
    check('空约束视为不要求', VersionGate::phpSatisfies('', '8.0.0'));
    check('乱写约束拒掉', !VersionGate::phpSatisfies('>=abc', '8.2.9'));

    // ── 2. 路径安全 ──
    check('正常相对路径', FilePlan::isSafeRelative('app/Http/Kernel.php'));
    check('拒绝对路径', !FilePlan::isSafeRelative('/etc/passwd'));
    check('拒绝上跳', !FilePlan::isSafeRelative('app/../../etc/passwd'));
    check('拒绝中段上跳', !FilePlan::isSafeRelative('app/../.env'));
    check('拒绝反斜杠', !FilePlan::isSafeRelative('app\\Http\\Kernel.php'));
    check('拒绝盘符', !FilePlan::isSafeRelative('C:/windows/win.ini'));
    check('拒绝空段', !FilePlan::isSafeRelative('app//x.php'));
    check('拒绝结尾斜杠', !FilePlan::isSafeRelative('app/'));
    check('拒绝 null 字节', !FilePlan::isSafeRelative("app/a\0.php"));

    check('保护 .env', FilePlan::isProtected('.env'));
    check('保护 .env.local', FilePlan::isProtected('.env.local'));
    check('放行 .env.example', !FilePlan::isProtected('.env.example'));
    check('保护 version.json', FilePlan::isProtected('version.json'));
    check('保护 storage 下', FilePlan::isProtected('storage/app/x.json'));
    check('保护 uploads', FilePlan::isProtected('public/uploads/2026/a.jpg'));
    check('保护 .git', FilePlan::isProtected('.git/config'));
    check('保护备份后缀', FilePlan::isProtected('app/X.php.bak-20261226'));
    check('放行普通 php', !FilePlan::isProtected('app/Http/Kernel.php'));

    $resolved = FilePlan::resolve($tmpRoot, 'app/Http/Kernel.php');
    check('resolve 落在根内', str_starts_with($resolved, str_replace('\\', '/', $tmpRoot) . '/'));

    $threw = false;
    try {
        FilePlan::resolve($tmpRoot, 'app/../../../etc/passwd');
    } catch (\RuntimeException $e) {
        $threw = true;
    }
    check('resolve 拦截逃逸', $threw);

    // 现存目录符号链接不能把更新路径引出安装根目录。
    $outsideRoot = $tmpRoot . '-outside';
    @mkdir($outsideRoot, 0755, true);
    $linkCreated = @symlink($outsideRoot, $tmpRoot . '/linked');
    check('测试环境支持目录符号链接', $linkCreated);
    if ($linkCreated) {
        $symlinkThrew = false;
        try {
            FilePlan::resolve($tmpRoot, 'linked/escape.php');
        } catch (\RuntimeException $e) {
            $symlinkThrew = str_contains($e->getMessage(), '符号链接');
        }
        check('resolve 拒绝目录符号链接逃逸', $symlinkThrew);
        check('符号链接外部未创建目标文件', !file_exists($outsideRoot . '/escape.php'));
    }

    // ── 3. FilePlan::build ──
    file_put_contents($tmpRoot . '/app/Http/Kernel.php', 'old-kernel');
    file_put_contents($tmpRoot . '/app/Http/Same.php', 'same-content');

    $entries = [
        ['path' => 'app/Http/Kernel.php', 'sha256' => sha('new-kernel'), 'size' => 10],
        ['path' => 'app/Http/Same.php', 'sha256' => sha('same-content'), 'size' => 12],
        ['path' => 'app/New/File.php', 'sha256' => sha('brand-new'), 'size' => 9],
    ];
    $deletes = ['app/Gone.php', 'app/Http/Never.php'];

    $plan = FilePlan::build($entries, $deletes, $tmpRoot);
    check('计划无错误', $plan['errors'] === [], implode(' / ', $plan['errors']));
    check('新增 1 个', count($plan['create']) === 1);
    check('覆盖 1 个', count($plan['replace']) === 1);
    check('不变 1 个', count($plan['same']) === 1);
    check('删除 0 个（文件不存在）', count($plan['delete']) === 0);
    check('删除缺失记 2 个', count($plan['delete_missing']) === 2);
    check('有改动', FilePlan::hasChanges($plan));
    check('touched 路径数 2', count(FilePlan::touchedPaths($plan)) === 2, (string) count(FilePlan::touchedPaths($plan)));

    file_put_contents($tmpRoot . '/app/Gone.php', 'bye');
    $plan2 = FilePlan::build($entries, $deletes, $tmpRoot);
    check('真删除 1 个', count($plan2['delete']) === 1 && $plan2['delete'][0]['path'] === 'app/Gone.php');

    $bad = FilePlan::build([
        ['path' => '../etc/passwd', 'sha256' => sha('x'), 'size' => 1],
        ['path' => '.env', 'sha256' => sha('x'), 'size' => 1],
        ['path' => 'app/Http/Kernel.php', 'sha256' => 'not-a-hash', 'size' => 1],
        ['path' => 'app/Http/Kernel.php', 'sha256' => sha('x'), 'size' => 1],
        ['path' => 'app/Http/Kernel.php', 'sha256' => sha('y'), 'size' => 1],
    ], ['.env', '../x'], $tmpRoot);
    check('坏计划至少报 5 条错', count($bad['errors']) >= 5, implode(' / ', $bad['errors']));
    check('坏路径一个都没进计划', $bad['create'] === [] || !in_array('../etc/passwd', array_column($bad['create'], 'path'), true));

    // ── 4. Manifest 校验 ──
    $okManifest = [
        'version' => '1.2.0',
        'released' => '2026-12-31',
        'channel' => 'stable',
        'min_php' => '>=8.2',
        'requires' => '1.1.0',
        'files' => [['path' => 'app/Http/Kernel.php', 'sha256' => sha('new-kernel'), 'size' => 10]],
        'delete' => ['app/Old.php'],
        'migrations' => [['file' => '2026_12_31_000100_add_x.php', 'sha256' => sha('m')]],
    ];
    $m = Manifest::fromArray($okManifest);
    check('正常清单通过', $m->isValid(), implode(' / ', $m->errors));
    check('版本读取', $m->version() === '1.2.0');
    check('channel 默认', Manifest::fromArray(['version' => '1.2.0', 'files' => [['path' => 'a.php', 'sha256' => sha('a'), 'size' => 1]]])->channel() === 'stable');

    check('缺 version 被拒', !Manifest::fromArray(['files' => [['path' => 'a.php', 'sha256' => sha('a'), 'size' => 1]]])->isValid());
    check('空 files 被拒', !Manifest::fromArray(['version' => '1.2.0', 'files' => []])->isValid());
    check('坏 sha 被拒', !Manifest::fromArray(['version' => '1.2.0', 'files' => [['path' => 'a.php', 'sha256' => 'zz', 'size' => 1]]])->isValid());
    check('穿越路径被拒', !Manifest::fromArray(['version' => '1.2.0', 'files' => [['path' => '../../a.php', 'sha256' => sha('a'), 'size' => 1]]])->isValid());
    check('删 .env 被拒', !Manifest::fromArray([
        'version' => '1.2.0',
        'files' => [['path' => 'a.php', 'sha256' => sha('a'), 'size' => 1]],
        'delete' => ['.env'],
    ])->isValid());
    check('迁移名不合规被拒', !Manifest::fromArray([
        'version' => '1.2.0',
        'files' => [['path' => 'a.php', 'sha256' => sha('a'), 'size' => 1]],
        'migrations' => [['file' => 'x.php', 'sha256' => sha('m')]],
    ])->isValid());
    check('乱写渠道被拒', !Manifest::fromArray([
        'version' => '1.2.0',
        'channel' => 'prod',
        'files' => [['path' => 'a.php', 'sha256' => sha('a'), 'size' => 1]],
    ])->isValid());
    check('非 JSON 被拒', !Manifest::fromJson('{oops')->isValid());

    // ── 5. 互斥锁 ──
    $lockFile = $tmpRoot . '/updates/update.lock';
    $lock = new UpdateLock($lockFile, 1800);
    check('首次拿锁', $lock->acquire());
    check('二次拿锁被挡', !(new UpdateLock($lockFile, 1800))->acquire());
    check('持锁者有 pid', (int) ($lock->holder()['pid'] ?? 0) === getmypid());

    file_put_contents($lockFile, json_encode(['pid' => 999999, 'at' => date('c', time() - 4000), 'host' => gethostname() ?: '']));
    check('超时僵锁可接管', (new UpdateLock($lockFile, 1800))->acquire());

    $lock->release();
    check('释放后可再拿', (new UpdateLock($lockFile, 1800))->acquire());
    (new UpdateLock($lockFile, 1800))->release();
    check('释放后文件消失', !is_file($lockFile));
} finally {
    // 清场；先移除链接本身，绝不递归进入链接目标。
    if (is_link($tmpRoot . '/linked')) {
        @unlink($tmpRoot . '/linked');
    }
    if (is_dir($tmpRoot . '-outside')) {
        @rmdir($tmpRoot . '-outside');
    }
    // 清场
    if (is_dir($tmpRoot)) {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($tmpRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($tmpRoot);
    }
}

echo "\n通过 {$pass}，失败 {$fail}\n";
if ($fail > 0) {
    echo "失败项：\n";
    foreach ($failed as $f) {
        echo '  - ' . $f . "\n";
    }
    exit(1);
}
echo "全部通过\n";
exit(0);
