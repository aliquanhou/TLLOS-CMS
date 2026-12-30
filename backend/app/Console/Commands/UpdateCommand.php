<?php

namespace App\Console\Commands;

use App\Support\Updater\Applier;
use App\Support\Updater\FilePlan;
use App\Support\Updater\Manifest;
use App\Support\Updater\UpdateLock;
use App\Support\Updater\VersionGate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * tllos:update —— 五步升级器（V-03）
 *
 *   1 检查   有没有新版、这一版能不能从我现在这版升（--check）
 *   2 下载   取包、验 sha256（--download）
 *   3 计划   包内 manifest 与本地树比对，出「新增/覆盖/删除/不变」清单（--plan）
 *   4 应用   预检 → 快照（库+被改的文件）→ 解包校验 → 原子写 → 迁移 → 记账（--apply --force）
 *   5 回滚   按快照恢复到升级前，库可选（--rollback[=快照]）
 *
 * 设计边界：
 *   - 永远不整站 tar 覆盖。只写清单里点名的文件，其余一个字节不动；
 *   - .env / storage / uploads / database.sqlite 受保护，包里写了也拒收；
 *   - 写之前一定先有快照，快照不成就中止，不赌；
 *   - 迁移失败或写入异常，自动按快照回滚代码，并把现场留在 snapshots 里。
 *
 * 清单（外层，站点上那份 JSON）：
 *   {"version":"1.2.0","released":"…","channel":"stable","url":"…","sha256":"…","notes":"…"}
 * 包内 manifest.json 才是权威：files[] 带每个文件的 sha256，delete[] 要删的，
 * migrations[] 要跑的，另有 min_php / requires 两道版本闸。
 */
class UpdateCommand extends Command
{
    protected $signature = 'tllos:update
        {--check : 检查是否有新版本，并说明能不能从当前版本直接升}
        {--download : 下载并校验更新包}
        {--plan : 生成升级计划（只读，不写线上）}
        {--apply : 按计划升级（必须同时给 --force，否则只预演）}
        {--rollback= : 回滚到指定快照 ID；省略参数值时回滚最近一次}
        {--manifest= : 外层清单地址，省略则读 setting「更新清单地址」}
        {--package= : 本地更新包路径，给了就不再下载}
        {--no-db : 快照与回滚都不带数据库}
        {--force : 真的动手（--apply 缺它只预演）}';

    protected $description = '检查 / 下载 / 出计划 / 应用 / 回滚，五步升级器';

    /** 需要三倍包体积的余量：包 + 解包 + 快照 */
    private const DISK_FACTOR = 3;

    private const DISK_FLOOR = 52428800; // 50MB

    public function handle(): int
    {
        if ($this->rollbackRequested()) {
            return $this->doRollback((string) ($this->option('rollback') ?? ''));
        }

        $local = $this->localVersion();
        $this->line('当前版本：' . ($local['version'] ?: '未知')
            . '（' . ($local['released'] ?: '—') . '，' . ($local['channel'] ?: '—') . '）');

        // --plan / --apply 可以完全离线跑：包自带 manifest
        $pkg = (string) ($this->option('package') ?: '');
        $remote = null;

        if ($pkg === '') {
            $remote = $this->fetchRemoteManifest();
            if ($remote === null) {
                return $this->option('check') ? self::SUCCESS : self::FAILURE;
            }
            $this->line('远端版本：' . ($remote['version'] ?? '?')
                . '（' . ($remote['released'] ?? '—') . '，' . ($remote['channel'] ?? '—') . '）');

            $verdict = $this->judgeRemote($local, $remote);
            if ($verdict['status'] === 'latest') {
                $this->info('已是最新版本，没有可升的东西。');
                return self::SUCCESS;
            }
            if ($verdict['status'] === 'blocked') {
                foreach ($verdict['reasons'] as $r) {
                    $this->error($r);
                }

                return self::FAILURE;
            }

            $this->info('发现新版本：' . $remote['version']);
            if (!empty($remote['notes'])) {
                $this->line('更新说明：' . $remote['notes']);
            }

            if ($this->option('check') && !$this->option('download') && !$this->option('plan') && !$this->option('apply')) {
                $this->newLine();
                $this->line('下一步：--download 取包，--plan 看会改哪些文件，--apply --force 真升。');
                return self::SUCCESS;
            }

            $wantPackage = $this->option('download') || $this->option('plan') || $this->option('apply');
            if ($wantPackage) {
                $pkg = $this->downloadPackage($remote);
                if ($pkg === '') {
                    return self::FAILURE;
                }
            }
        }

        if ($pkg === '' || !is_file($pkg)) {
            $this->error('没有可用的更新包：' . ($pkg ?: '(未指定)'));
            return self::FAILURE;
        }

        return $this->planAndMaybeApply($local, $pkg, $remote);
    }

    // ────────────────────────── 第 1 步：检查 ──────────────────────────

    protected function localVersion(): array
    {
        $file = base_path('version.json');
        if (!is_file($file)) {
            return ['version' => '', 'released' => '', 'channel' => ''];
        }

        $json = json_decode((string) file_get_contents($file), true) ?: [];

        return [
            'version' => (string) ($json['version'] ?? ''),
            'released' => (string) ($json['released'] ?? ''),
            'channel' => strtolower((string) ($json['channel'] ?? 'stable')),
        ];
    }

    protected function fetchRemoteManifest(): ?array
    {
        $url = (string) ($this->option('manifest') ?: setting('更新清单地址'));
        if ($url === '') {
            $this->warn('没有配置更新清单地址（setting「更新清单地址」或 --manifest=）');
            return null;
        }

        try {
            $res = Http::timeout(10)->get($url);
            if (!$res->ok()) {
                $this->error('清单获取失败：HTTP ' . $res->status());
                return null;
            }
            $remote = $res->json();
        } catch (\Throwable $e) {
            $this->error('清单获取异常：' . $e->getMessage());
            return null;
        }

        if (!is_array($remote) || empty($remote['version'])) {
            $this->error('清单格式不对：缺少 version');
            return null;
        }

        return $remote;
    }

    /**
     * 判断这份清单能不能装：最新 / 可以升 / 被闸住
     */
    protected function judgeRemote(array $local, array $remote): array
    {
        $from = (string) ($local['version'] ?? '');
        $to = (string) ($remote['version'] ?? '');

        if (!VersionGate::isValid($to)) {
            return ['status' => 'blocked', 'reasons' => ['远端版本号不合法：' . $to]];
        }

        if ($from !== '' && VersionGate::isSame($from, $to)) {
            return ['status' => 'latest', 'reasons' => []];
        }

        $reasons = [];

        if ($from !== '' && VersionGate::isDowngrade($from, $to)) {
            $reasons[] = "远端版本 {$to} 低于当前 {$from}，这叫降级，不走升级器。";
        }

        $remoteChannel = strtolower((string) ($remote['channel'] ?? 'stable'));
        if (!VersionGate::channelAllowed((string) ($local['channel'] ?: 'stable'), $remoteChannel)) {
            $reasons[] = '渠道不允许：本机 ' . ($local['channel'] ?: 'stable') . '，远端 ' . $remoteChannel . '。要换渠道请先改 version.json。';
        }

        if (!empty($remote['min_php']) && !VersionGate::phpSatisfies((string) $remote['min_php'])) {
            $reasons[] = 'PHP 版本不够：这一版要求 ' . $remote['min_php'] . '，当前 ' . PHP_VERSION . '。';
        }

        if ($reasons !== []) {
            return ['status' => 'blocked', 'reasons' => $reasons];
        }

        if ($from !== '' && VersionGate::isUpgrade($from, $to)) {
            return ['status' => 'upgrade', 'reasons' => []];
        }

        return ['status' => 'upgrade', 'reasons' => []];
    }

    // ────────────────────────── 第 2 步：下载 ──────────────────────────

    protected function downloadPackage(array $remote): string
    {
        $version = VersionGate::normalize((string) $remote['version']);
        $url = (string) ($remote['url'] ?? '');
        if ($url === '') {
            $this->error('清单里没有 url，无法取包');
            return '';
        }

        $dir = $this->updatesDir();
        File::ensureDirectoryExists($dir);
        $target = $dir . '/tllos-' . $version . '.tar.gz';

        $expect = strtolower((string) ($remote['sha256'] ?? ''));

        if (is_file($target) && $expect !== '' && hash_equals($expect, hash_file('sha256', $target))) {
            $this->line('本地已有这一版的包且校验通过，跳过下载：' . $target);
            return $target;
        }

        $this->line('下载中…');
        try {
            $binary = Http::timeout(180)->get($url)->body();
        } catch (\Throwable $e) {
            $this->error('下载失败：' . $e->getMessage());
            return '';
        }

        if ($binary === '') {
            $this->error('下载回来的包是空的');
            return '';
        }

        $tmp = $target . '.part';
        File::put($tmp, $binary);
        $sha = hash_file('sha256', $tmp);

        if ($expect !== '' && !hash_equals($expect, $sha)) {
            @unlink($tmp);
            $this->error('校验失败：期望 ' . $expect . '，实际 ' . $sha . '（已丢弃）');
            return '';
        }

        @rename($tmp, $target);
        $this->info('已下载：' . $target);
        $this->line('sha256：' . $sha . ($expect !== '' ? '（与清单一致）' : '（清单未提供 sha256，请自行核对）'));

        return $target;
    }

    // ────────────────────── 第 3 步：解包 + 计划 ──────────────────────

    protected function planAndMaybeApply(array $local, string $pkg, ?array $remote): int
    {
        $root = base_path();
        $staging = $this->stagingDir();

        try {
            File::ensureDirectoryExists($staging);

            $this->line('[1/5] 解包并读包内 manifest');
            if (!$this->extract($pkg, $staging)) {
                return self::FAILURE;
            }

            $manifestFile = $staging . '/manifest.json';
            if (!is_file($manifestFile)) {
                $this->error('包里没有 manifest.json，不是 tllos:update 的包');
                return self::FAILURE;
            }

            $manifest = Manifest::fromJson((string) file_get_contents($manifestFile));
            if (!$manifest->isValid()) {
                foreach ($manifest->errors as $e) {
                    $this->error('包内 manifest 不合法：' . $e);
                }

                return self::FAILURE;
            }

            $this->line('  包版本：' . $manifest->version() . '（' . ($manifest->released() ?: '—') . '）');
            $this->line('  渠道：  ' . $manifest->channel());
            $this->line('  文件：  ' . count($manifest->fileEntries()) . ' 个，删除 ' . count($manifest->deleteEntries()) . ' 个，迁移 ' . count($manifest->migrations()) . ' 个');

            // 两道闸：PHP 与「从哪版起能升」
            if ($manifest->minPhp() !== '' && !VersionGate::phpSatisfies($manifest->minPhp())) {
                $this->error('这一版要求 PHP ' . $manifest->minPhp() . '，当前 ' . PHP_VERSION);
                return self::FAILURE;
            }
            $from = (string) ($local['version'] ?? '');
            if ($manifest->requires() !== '' && $from !== '' && VersionGate::isDowngrade($from, $manifest->requires())) {
                $this->error("这一版要求先升到 {$manifest->requires()} 以上，当前 {$from}。请按版本顺序逐个升。");
                return self::FAILURE;
            }
            if ($from !== '' && VersionGate::isSame($from, $manifest->version())) {
                $this->info('包版本与当前版本相同，无需升级。');
                return self::SUCCESS;
            }

            $this->newLine();
            $this->line('[2/5] 出计划（与本地树逐文件比对）');
            $plan = FilePlan::build($manifest->fileEntries(), $manifest->deleteEntries(), $root);

            if ($plan['errors'] !== []) {
                foreach ($plan['errors'] as $e) {
                    $this->error('计划被拒：' . $e);
                }
                return self::FAILURE;
            }

            $this->table(
                ['动作', '数量'],
                [
                    ['新增', count($plan['create'])],
                    ['覆盖', count($plan['replace'])],
                    ['不变', count($plan['same'])],
                    ['删除', count($plan['delete'])],
                    ['删除(本就不存在)', count($plan['delete_missing'])],
                    ['要写字节', number_format($plan['bytes'])],
                ]
            );

            foreach ($plan['create'] as $c) {
                $this->line('  + ' . $c['path']);
            }
            foreach ($plan['replace'] as $c) {
                $this->line('  ~ ' . $c['path']);
            }
            foreach ($plan['delete'] as $c) {
                $this->line('  - ' . $c['path']);
            }

            if (!$this->option('apply') && !$this->option('plan')) {
                $this->newLine();
                $this->warn('只做了检查与下载。要出正式计划加 --plan，要真升加 --apply --force。');
                return self::SUCCESS;
            }

            if (!$this->option('apply')) {
                $this->newLine();
                $this->info('计划如上。真升请加 --apply --force（会先做快照）。');
                return self::SUCCESS;
            }

            if (!$this->option('force')) {
                $this->newLine();
                $this->warn('--apply 没带 --force，这是预演，线上一个字节都没动。');
                return self::SUCCESS;
            }

            return $this->applyPlan($local, $manifest, $plan, $staging, $pkg);
        } finally {
            File::deleteDirectory($staging);
        }
    }

    // ────────────────────────── 第 4 步：应用 ──────────────────────────

    protected function applyPlan(array $local, Manifest $manifest, array $plan, string $staging, string $pkg): int
    {
        $root = base_path();
        $version = $manifest->version();
        $from = (string) ($local['version'] ?: '未知');

        $lock = new UpdateLock($this->updatesDir() . '/update.lock');
        if (!$lock->acquire()) {
            $h = $lock->holder();
            $this->error('已有升级在跑（pid ' . ($h['pid'] ?? '?') . '，' . ($h['at'] ?? '?') . '）。等它结束，或确认已死再删 ' . $lock->path());
            return self::FAILURE;
        }

        $this->newLine();
        $this->line('[3/5] 预检 + 快照');

        try {
            foreach ($this->preflight($root, (int) filesize($pkg), $manifest) as $e) {
                $this->error('预检不通过：' . $e);
                $lock->release();
                return self::FAILURE;
            }

            // 迁移文件名冲突先查，别等到写了一半才发现
            $migErr = $this->migrationConflicts($manifest, $staging);
            if ($migErr !== []) {
                foreach ($migErr as $e) {
                    $this->error('迁移冲突：' . $e);
                }
                $lock->release();
                return self::FAILURE;
            }

            $snapshot = $this->createSnapshot($root, $plan, $from, $version, $manifest);
            if ($snapshot === '') {
                $lock->release();
                return self::FAILURE;
            }
            $this->info('快照：' . $snapshot);

            $this->line('[4/5] 写文件');
            try {
                $written = $this->applyWrites($root, $staging, $plan);
                $this->info('写入完成：新增 ' . count($plan['create']) . '，覆盖 ' . count($plan['replace'])
                    . '，删除 ' . count($plan['delete']) . '（' . $written . ' 个文件已落盘）');
            } catch (\Throwable $e) {
                $this->error('写文件失败：' . $e->getMessage());
                $this->error('正在按快照把代码回滚到升级前…');
                $this->restoreCode($root, $snapshot, $plan);
                $this->warn('代码已回滚。快照保留在 ' . $snapshot . '，数据库未改动。');
                $lock->release();
                return self::FAILURE;
            }

            $this->line('[5/5] 迁移 + 收尾');
            $mig = $this->runMigrations($staging, $manifest, $snapshot);
            if (!$mig['ok']) {
                $this->error('迁移失败：' . $mig['message']);
                $this->error('正在把代码回滚到升级前（数据库请按提示用快照恢复）…');
                $this->restoreCode($root, $snapshot, $plan);
                $this->warn('代码已回滚。回滚数据库：php artisan tllos:update --rollback=' . basename($snapshot) . ' --force');
                $lock->release();
                return self::FAILURE;
            }
            if ($mig['output'] !== '') {
                $this->line($mig['output']);
            }

            $this->writeVersionJson($version, $manifest->released(), $manifest->notes());
            $this->appendHistory([
                'action' => 'apply',
                'at' => date('c'),
                'from' => $from,
                'to' => $version,
                'snapshot' => basename($snapshot),
                'ops' => [
                    'create' => count($plan['create']),
                    'replace' => count($plan['replace']),
                    'delete' => count($plan['delete']),
                ],
                'migrations' => array_column($manifest->migrations(), 'file'),
            ]);

            Artisan::call('optimize:clear');

            $this->newLine();
            $this->info('升级完成：' . $from . ' → ' . $version);
            $this->line('退回命令：php artisan tllos:update --rollback=' . basename($snapshot) . ' --force');
            $this->line('建议接着跑：php artisan tllos:doctor');

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    protected function preflight(string $root, int $pkgSize, Manifest $manifest): array
    {
        $errors = [];

        if (!VersionGate::phpSatisfies($manifest->minPhp())) {
            $errors[] = 'PHP ' . PHP_VERSION . ' 低于这一版要求的 ' . $manifest->minPhp();
        }

        $free = @disk_free_space($root);
        $need = $pkgSize * self::DISK_FACTOR + self::DISK_FLOOR;
        if ($free !== false && $free < $need) {
            $errors[] = '磁盘余量不够：剩 ' . $this->mb($free) . '，至少要 ' . $this->mb($need) . '（包+解包+快照）。';
        }

        foreach ([$root, $root . '/app', $root . '/public'] as $dir) {
            if (!is_writable($dir)) {
                $errors[] = '目录不可写：' . $dir;
            }
        }

        foreach (['tar'] as $bin) {
            exec($bin . ' --version 2>/dev/null', $o, $c);
            if ($c !== 0) {
                $errors[] = '缺少命令：' . $bin . '（升级器要用它打包与解包）';
            }
        }

        if (!$this->option('no-db')) {
            try {
                \Illuminate\Support\Facades\DB::select('select 1');
            } catch (\Throwable $e) {
                $errors[] = '数据库连不上（要跳过库快照加 --no-db）：' . $e->getMessage();
            }
        }

        return $errors;
    }

    /**
     * 快照：只备份「这次会被改到的文件」，加上整库 dump。
     * 不整站 tar：40G 机器上整站打包会把磁盘吃干净，而这本来也不是升级器该干的事。
     */
    protected function createSnapshot(string $root, array $plan, string $from, string $to, Manifest $manifest): string
    {
        $id = $from . '-to-' . $to . '-' . date('Ymd-His');
        $dir = $this->snapshotsDir() . '/' . $id;

        try {
            File::ensureDirectoryExists($dir . '/files');

            $ops = [];
            foreach (array_merge($plan['create'], $plan['replace'], $plan['delete']) as $item) {
                $rel = $item['path'];
                $src = FilePlan::resolve($root, $rel);
                $existed = is_file($src);
                $ops[] = [
                    'path' => $rel,
                    'existed' => $existed,
                    'sha256' => $existed ? hash_file('sha256', $src) : '',
                ];

                if ($existed) {
                    $dst = $dir . '/files/' . $rel;
                    File::ensureDirectoryExists(dirname($dst));
                    if (!@copy($src, $dst)) {
                        throw new \RuntimeException('快照拷贝失败：' . $rel);
                    }
                }
            }

            $dbFile = '';
            if (!$this->option('no-db')) {
                $dbFile = $dir . '/db.sql';
                if (!$this->dumpDatabase($dbFile)) {
                    throw new \RuntimeException('数据库 dump 失败（要跳过加 --no-db）');
                }
            }

            $state = [
                'id' => $id,
                'created_at' => date('c'),
                'from' => $from,
                'to' => $to,
                'php' => PHP_VERSION,
                'ops' => $ops,
                'migrations' => array_column($manifest->migrations(), 'file'),
                'db' => $dbFile !== '' ? basename($dbFile) : '',
            ];
            File::put($dir . '/state.json', json_encode($state, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            return $dir;
        } catch (\Throwable $e) {
            $this->error('快照失败，已中止（没有动线上）：' . $e->getMessage());
            File::deleteDirectory($dir);

            return '';
        }
    }

    protected function applyWrites(string $root, string $staging, array $plan): int
    {
        return Applier::applyWrites($root, $staging, $plan);
    }

    /** 原子写：先写同目录临时文件再 rename，避免「写到一半断了」留下半截 PHP */
    protected function putFile(string $dst, string $content): void
    {
        Applier::put($dst, $content);
    }

    protected function migrationConflicts(Manifest $manifest, string $staging): array
    {
        $errors = [];
        $migDir = base_path('database/migrations');

        foreach ($manifest->migrations() as $m) {
            $src = $staging . '/migrations/' . $m['file'];
            if (!is_file($src)) {
                $errors[] = '包里缺迁移文件：' . $m['file'];
                continue;
            }
            if (hash_file('sha256', $src) !== $m['sha256']) {
                $errors[] = '迁移 sha256 不符：' . $m['file'];
                continue;
            }
            $dst = $migDir . '/' . $m['file'];
            if (is_file($dst) && hash_file('sha256', $dst) !== $m['sha256']) {
                $errors[] = '线上已存在同名但内容不同的迁移：' . $m['file'];
            }
        }

        return $errors;
    }

    protected function runMigrations(string $staging, Manifest $manifest, string $snapshot): array
    {
        $migDir = base_path('database/migrations');
        $copied = [];

        foreach ($manifest->migrations() as $m) {
            $src = $staging . '/migrations/' . $m['file'];
            if (!is_file($src)) {
                return ['ok' => false, 'message' => '包里缺迁移文件：' . $m['file'], 'output' => ''];
            }
            $dst = $migDir . '/' . $m['file'];
            if (is_file($dst) && hash_file('sha256', $dst) === $m['sha256']) {
                continue;
            }
            File::ensureDirectoryExists($migDir);
            if (!@copy($src, $dst)) {
                $this->restoreCode(base_path(), $snapshot, ['create' => [], 'replace' => [$m['file']]]);

                return ['ok' => false, 'message' => '迁移拷不进去：' . $m['file'], 'output' => ''];
            }
            $copied[] = $dst;
        }

        if ($manifest->migrations() === []) {
            return ['ok' => true, 'message' => '', 'output' => ''];
        }

        try {
            $code = Artisan::call('migrate', ['--force' => true]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'output' => ''];
        }

        return [
            'ok' => $code === 0,
            'message' => $code === 0 ? '' : 'artisan migrate 返回 ' . $code,
            'output' => trim(Artisan::output()),
        ];
    }

    protected function writeVersionJson(string $version, string $released, string $notes): void
    {
        $file = base_path('version.json');
        $cur = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];

        $data = array_merge($cur, [
            'name' => $cur['name'] ?? 'TLLOS',
            'version' => $version,
            'channel' => $cur['channel'] ?? 'stable',
            'released' => $released !== '' ? $released : ($cur['released'] ?? ''),
            'notes' => $notes !== '' ? $notes : ($cur['notes'] ?? ''),
        ]);

        $this->putFile($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n");
    }

    // ────────────────────────── 第 5 步：回滚 ──────────────────────────

    protected function doRollback(string $which): int
    {
        $dir = $this->findSnapshot($which);
        if ($dir === '') {
            $this->error('找不到快照：' . ($which ?: '(最近一次)'));
            $list = glob($this->snapshotsDir() . '/*', GLOB_ONLYDIR) ?: [];
            foreach (array_slice($list, -5) as $s) {
                $this->line('  可用：' . basename($s));
            }

            return self::FAILURE;
        }

        $state = json_decode((string) @file_get_contents($dir . '/state.json'), true) ?: [];
        if ($state === []) {
            $this->error('快照缺少 state.json：' . $dir);
            return self::FAILURE;
        }

        $this->line('快照：' . basename($dir) . '（' . ($state['created_at'] ?? '?') . '）');
        $this->line('  ' . ($state['from'] ?? '?') . ' → ' . ($state['to'] ?? '?') . '，涉及 ' . count($state['ops'] ?? []) . ' 个文件');

        $hasDb = !empty($state['db']) && is_file($dir . '/' . $state['db']) && !$this->option('no-db');

        if (!$this->option('force')) {
            $this->newLine();
            $this->warn('这是预演。恢复代码' . ($hasDb ? ' + 数据库' : '（不含数据库）') . '，真回滚请加 --force。');
            return self::SUCCESS;
        }

        $lock = new UpdateLock($this->updatesDir() . '/update.lock');
        if (!$lock->acquire()) {
            $this->error('已有升级在跑，先等它结束。');
            return self::FAILURE;
        }

        try {
            $root = base_path();
            $plan = ['create' => [], 'replace' => [], 'delete' => []];
            foreach ($state['ops'] ?? [] as $op) {
                $plan['replace'][] = ['path' => $op['path']];
            }

            $this->line('恢复代码…');
            $this->restoreCode($root, $dir, $plan);
            $this->info('代码已恢复到升级前。');

            if ($hasDb) {
                $this->line('恢复数据库…');
                if (!$this->importDatabase($dir . '/' . $state['db'])) {
                    $this->error('数据库恢复失败。代码已回滚，库请手工处理；文件在 ' . $dir . '/' . $state['db']);
                    return self::FAILURE;
                }
                $this->info('数据库已恢复。');
            }

            $this->writeVersionJson((string) ($state['from'] ?? ''), '', '');
            $this->appendHistory([
                'action' => 'rollback',
                'at' => date('c'),
                'from' => $state['to'] ?? '',
                'to' => $state['from'] ?? '',
                'snapshot' => basename($dir),
            ]);

            Artisan::call('optimize:clear');
            $this->newLine();
            $this->info('回滚完成：' . ($state['to'] ?? '?') . ' → ' . ($state['from'] ?? '?'));

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    /** 按快照把代码还原：原来有的拷回来，原来没有的删掉 */
    protected function restoreCode(string $root, string $snapshot, array $plan): void
    {
        try {
            Applier::restoreFromSnapshot($root, $snapshot, FilePlan::touchedPaths($plan));
        } catch (\Throwable $e) {
            $this->error('回滚过程中出错：' . $e->getMessage() . '（快照仍在 ' . $snapshot . '，请手工处理）');
        }
    }

    // ────────────────────────── 公共小件 ──────────────────────────

    /** --rollback 允许不带值（回最近一次），所以要单独认一下「这个参数出现过」 */
    protected function rollbackRequested(): bool
    {
        if ($this->option('rollback') !== null) {
            return true;
        }

        try {
            return $this->input->hasParameterOption('--rollback', true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    protected function extract(string $pkg, string $dest): bool
    {
        File::ensureDirectoryExists($dest);
        exec(sprintf('tar xzf %s -C %s 2>&1', escapeshellarg($pkg), escapeshellarg($dest)), $out, $code);
        if ($code !== 0) {
            $this->error('解包失败：' . implode(' ', $out));
            return false;
        }

        return true;
    }

    protected function dumpDatabase(string $sqlFile): bool
    {
        $c = config('database.connections.mysql');
        $cmd = sprintf(
            'mysqldump --single-transaction --quick --skip-lock-tables -h%s -P%s -u%s %s %s > %s 2>/dev/null',
            escapeshellarg((string) ($c['host'] ?? '127.0.0.1')),
            escapeshellarg((string) ($c['port'] ?? '3306')),
            escapeshellarg((string) ($c['username'] ?? 'root')),
            !empty($c['password']) ? '-p' . escapeshellarg((string) $c['password']) : '',
            escapeshellarg((string) ($c['database'] ?? '')),
            escapeshellarg($sqlFile)
        );
        exec($cmd, $out, $code);

        return $code === 0 && is_file($sqlFile) && filesize($sqlFile) > 1024;
    }

    protected function importDatabase(string $sqlFile): bool
    {
        $c = config('database.connections.mysql');
        $cmd = sprintf(
            'mysql -h%s -P%s -u%s %s %s < %s 2>&1',
            escapeshellarg((string) ($c['host'] ?? '127.0.0.1')),
            escapeshellarg((string) ($c['port'] ?? '3306')),
            escapeshellarg((string) ($c['username'] ?? 'root')),
            !empty($c['password']) ? '-p' . escapeshellarg((string) $c['password']) : '',
            escapeshellarg((string) ($c['database'] ?? '')),
            escapeshellarg($sqlFile)
        );
        exec($cmd, $out, $code);

        return $code === 0;
    }

    protected function updatesDir(): string
    {
        return storage_path('app/updates');
    }

    protected function stagingDir(): string
    {
        return $this->updatesDir() . '/stage-' . date('YmdHis');
    }

    protected function snapshotsDir(): string
    {
        return $this->updatesDir() . '/snapshots';
    }

    protected function findSnapshot(string $which): string
    {
        $dirs = glob($this->snapshotsDir() . '/*', GLOB_ONLYDIR) ?: [];
        sort($dirs);

        if ($which !== '') {
            $hit = '';
            foreach ($dirs as $d) {
                if (basename($d) === $which) {
                    $hit = $d;
                    break;
                }
            }

            return $hit;
        }

        return $dirs === [] ? '' : end($dirs);
    }

    protected function appendHistory(array $entry): void
    {
        $file = $this->updatesDir() . '/history.json';
        File::ensureDirectoryExists(dirname($file));

        $all = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $all[] = $entry;

        File::put($file, json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    protected function mb(float $bytes): string
    {
        return round($bytes / 1024 / 1024, 1) . ' MB';
    }
}
