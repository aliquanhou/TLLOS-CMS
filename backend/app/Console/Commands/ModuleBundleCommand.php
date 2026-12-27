<?php

namespace App\Console\Commands;

use App\Core\Module\BundleInstaller;
use App\Core\Module\BundlePackager;
use App\Core\Module\ModuleManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * 业务包整包装卸命令
 *
 *   php artisan module:bundle list                       已装的包
 *   php artisan module:bundle inspect <zip>             只预检，不落地
 *   php artisan module:bundle install <zip>             整包安装
 *   php artisan module:bundle remove <bundle>           整包卸载（不动数据表）
 *   php artisan module:bundle pack <包目录> [--out=]     打成分发 zip
 *   php artisan module:bundle extract <bundle> <目录...> 把内置模块抽成外部包
 */
class ModuleBundleCommand extends Command
{
    protected $signature = 'module:bundle
        {action : list|inspect|install|remove|pack|extract}
        {target? : 包 key / zip 路径 / 包目录}
        {extra?* : extract 时的模块目录名，可多个（Order Product ...）}
        {--out= : pack 的输出路径}
        {--keep : extract 时保留 app/Modules 里的原目录（只复制）}';

    protected $description = '业务包整包装卸（商城等业务包可一键装、一键卸）';

    public function handle(ModuleManager $manager, BundleInstaller $installer, BundlePackager $packager): int
    {
        $action = (string) $this->argument('action');
        $target = (string) $this->argument('target');

        switch ($action) {
            case 'list':
                $packages = $installer->installed();

                if ($packages['packages'] === []) {
                    $this->warn('当前没有安装任何外部业务包（modules/ 目录为空）。');

                    return self::SUCCESS;
                }

                $this->table(
                    ['包', '标题', '版本', '模块数', '状态', '路径'],
                    array_map(fn ($p) => [
                        $p['key'],
                        $p['title'],
                        $p['version'] ?: '-',
                        count($p['modules']),
                        $p['active'] ? '启用' : '停用',
                        str_replace(base_path() . '/', '', $p['path']),
                    ], $packages['packages'])
                );

                if ($packages['conflicts'] !== []) {
                    $this->newLine();
                    $this->warn('存在同名模块冲突（内置优先，外部那份被忽略）：');
                    foreach ($packages['conflicts'] as $key => $pair) {
                        $this->line("  {$key}: 用 {$pair['kept']}，忽略 {$pair['skipped']}");
                    }
                }

                return self::SUCCESS;

            case 'inspect':
                $this->requireTarget($target);

                return $this->reportInspect($installer->inspect($target));

            case 'install':
                $this->requireTarget($target);
                $check = $installer->inspect($target);
                if (!$check['ok']) {
                    $this->reportInspect($check);

                    return self::FAILURE;
                }

                $result = $installer->install($target, null, true, basename($target));
                $this->info("已安装包 {$result['key']}：" . count($result['modules']) . ' 个模块、'
                    . ($result['schema'] ?? 0) . ' 份结构基线、'
                    . $result['migrations'] . ' 个迁移（本次执行 ' . ($result['migrations_ran'] ?? 0) . ' 条）、'
                    . count($result['public']) . ' 个静态目录');

                return self::SUCCESS;

            case 'remove':
                $this->requireTarget($target);
                $result = $installer->uninstall($target);
                $this->info("已卸载包 {$result['bundle']}：模块 " . implode('、', $result['modules'])
                    . "，删除迁移副本 {$result['migrations_removed']} 个");
                $this->line($result['note']);

                return self::SUCCESS;

            case 'pack':
                $this->requireTarget($target);
                $result = $packager->pack($target, $this->option('out') ?: null);
                $this->info("已打包 {$result['bundle']} {$result['version']}：{$result['path']}");
                $this->line('文件 ' . $result['files'] . ' 个，' . round($result['size'] / 1048576, 2) . ' MB');
                $this->line('sha256 ' . $result['sha256']);

                return self::SUCCESS;

            case 'extract':
                $this->requireTarget($target);
                $modules = (array) $this->argument('extra');
                if ($modules === []) {
                    $this->error('extract 需要给出模块目录名，例如：module:bundle extract mall backend/modules/mall Order Product ...');

                    return self::FAILURE;
                }

                $dest = str_starts_with($target, '/') || preg_match('/^[A-Za-z]:/', $target)
                    ? $target
                    : base_path($target);

                $result = $packager->extract(strtolower(basename($dest)), $dest, $modules, !$this->option('keep'));
                $this->info("已抽出 {$result['bundle']}：{$result['files']} 个文件 → {$dest}");

                return self::SUCCESS;
        }

        $this->error('未知动作：' . $action . '（可用：list / inspect / install / remove / pack / extract）');

        return self::FAILURE;
    }

    protected function reportInspect(array $check): int
    {
        if ($check['ok']) {
            $this->info('预检通过：' . ($check['bundle']['title'] ?? $check['bundle']['key'] ?? '')
                . ' 版本 ' . ($check['bundle']['version'] ?? '-'));
        } else {
            $this->error('预检未通过');
        }

        $this->line('模块：' . (($check['modules'] ?? []) === [] ? '无' : implode('、', $check['modules'])));
        $this->line('迁移：' . ($check['migrations'] ?? 0) . ' 个，结构基线：' . ($check['schema'] ?? 0) . ' 份，文件 ' . $check['files'] . ' 个，'
            . round($check['size'] / 1048576, 2) . ' MB');
        $this->line('sha256：' . $check['checksum']);

        foreach ($check['warnings'] as $w) {
            $this->warn('  警告：' . $w);
        }
        foreach ($check['errors'] as $e) {
            $this->error('  错误：' . $e);
        }

        return $check['ok'] ? self::SUCCESS : self::FAILURE;
    }

    protected function requireTarget(string $target): void
    {
        if ($target === '') {
            throw new \RuntimeException('缺少参数：包 key / zip 路径 / 包目录');
        }
    }
}
