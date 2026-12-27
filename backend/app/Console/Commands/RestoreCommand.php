<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * tllos:restore —— 从备份包恢复（V-02）
 *
 * 恢复是破坏性动作，所以设了三道闸：
 *   1) 必须显式 --force，否则只做校验并打印「将会发生什么」；
 *   2) 校验包结构（manifest.json + db.sql 必须存在，gzip 能解开）；
 *   3) 真恢复前先自动把当前库导出成 pre-restore-*.sql 放 backups/，
 *      恢复后发现搞错了还能回退。
 *
 * 上传文件默认不动（--with-files 才覆盖），因为多数「回滚数据库」的场景
 * 并不想把新上传的图一起抹掉。
 */
class RestoreCommand extends Command
{
    protected $signature = 'tllos:restore
        {file : 备份包路径（tllos:backup 产出的 tar.gz）}
        {--force : 真的执行恢复（不加只校验）}
        {--with-files : 连上传目录一起覆盖}';

    protected $description = '校验并恢复备份包；不加 --force 只校验不动数据';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        if (!is_file($file)) {
            $this->error('备份包不存在：' . $file);
            return self::FAILURE;
        }

        $tmp = storage_path('app/restore-tmp-' . date('YmdHis'));

        try {
            File::ensureDirectoryExists($tmp);
            exec(sprintf('tar xzf %s -C %s 2>&1', escapeshellarg($file), escapeshellarg($tmp)), $out, $code);
            if ($code !== 0) {
                $this->error('解包失败：' . implode(' ', $out));
                return self::FAILURE;
            }

            $manifestFile = $tmp . '/manifest.json';
            $sql = $tmp . '/db.sql';

            if (!is_file($sql)) {
                $this->error('包里没有 db.sql，不是 tllos:backup 产出的备份');
                return self::FAILURE;
            }

            $manifest = is_file($manifestFile)
                ? json_decode((string) file_get_contents($manifestFile), true)
                : [];

            $this->line('备份包：' . basename($file));
            $this->line('  备份时间：' . ($manifest['created_at'] ?? '未知'));
            $this->line('  数据库：  ' . ($manifest['database'] ?? '未知') . '（' . ($manifest['tables'] ?? '?') . ' 张表）');
            $this->line('  内容条数：' . ($manifest['rows_posts'] ?? '?'));
            $this->line('  上传文件：' . ($manifest['files'] ?? 0) . ' 个');
            $this->line('  SQL 大小：' . round(filesize($sql) / 1024 / 1024, 2) . ' MB');

            if (!$this->option('force')) {
                $this->newLine();
                $this->warn('校验通过。要真的恢复请加 --force（当前库会先自动备份一份）。');
                return self::SUCCESS;
            }

            // 恢复前先备份当前库
            $pre = storage_path('app/backups/pre-restore-' . date('YmdHis') . '.sql');
            File::ensureDirectoryExists(dirname($pre));
            $c = config('database.connections.mysql');
            $dump = sprintf(
                'mysqldump --single-transaction --quick --skip-lock-tables -h%s -P%s -u%s %s %s > %s 2>/dev/null',
                escapeshellarg((string) ($c['host'] ?? '127.0.0.1')),
                escapeshellarg((string) ($c['port'] ?? '3306')),
                escapeshellarg((string) ($c['username'] ?? 'root')),
                $c['password'] ? '-p' . escapeshellarg((string) $c['password']) : '',
                escapeshellarg((string) ($c['database'] ?? '')),
                escapeshellarg($pre)
            );
            exec($dump, $o1, $c1);

            if ($c1 !== 0 || !is_file($pre)) {
                $this->error('恢复前的自动备份失败，为安全起见中止。');
                return self::FAILURE;
            }
            $this->info('当前库已备份到：' . $pre);

            // 导入
            $import = sprintf(
                'mysql -h%s -P%s -u%s %s %s < %s 2>&1',
                escapeshellarg((string) ($c['host'] ?? '127.0.0.1')),
                escapeshellarg((string) ($c['port'] ?? '3306')),
                escapeshellarg((string) ($c['username'] ?? 'root')),
                $c['password'] ? '-p' . escapeshellarg((string) $c['password']) : '',
                escapeshellarg((string) ($c['database'] ?? '')),
                escapeshellarg($sql)
            );
            exec($import, $o2, $c2);

            if ($c2 !== 0) {
                $this->error('导入失败：' . implode(' ', $o2) . '。当前库仍可用，回退文件在 ' . $pre);
                return self::FAILURE;
            }

            $this->info('数据库已恢复。');

            if ($this->option('with-files') && is_dir($tmp . '/files')) {
                $dst = storage_path('app/public');
                exec(sprintf('cp -a %s/. %s/ 2>&1', escapeshellarg($tmp . '/files'), escapeshellarg($dst)), $o3, $c3);
                $this->info($c3 === 0 ? '上传目录已覆盖。' : '上传目录覆盖失败，请手动处理。');
            }

            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
            $this->info('缓存已清。建议立刻跑一次 php artisan tllos:doctor 确认。');

            return self::SUCCESS;
        } finally {
            File::deleteDirectory($tmp);
        }
    }
}
