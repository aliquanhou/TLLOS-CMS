<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * tllos:backup —— 备份数据库与上传目录（V-02）
 *
 * 产出：storage/app/backups/tllos-YYYYmmdd-HHMMSS.tar.gz
 *   db.sql            先 mysqldump 再 gzip（单事务、不锁表）
 *   files/            storage/app/public（上传的图片等），--no-files 可跳过
 *   manifest.json     做了什么的记录：时间、库名、表数、行数、文件数、PHP/框架版本
 *
 * 默认只保留最近 7 份（--keep=N 可改），老包按文件名时间排序删。
 * 备份失败（mysqldump 非 0）直接报错并且不留半截包。
 */
class BackupCommand extends Command
{
    protected $signature = 'tllos:backup
        {--keep=7 : 保留最近几份}
        {--no-files : 只备份数据库，不带上传目录}
        {--dir= : 备份目录，默认 storage/app/backups}';

    protected $description = '备份数据库与上传目录，产出带 manifest 的 tar.gz，默认保留 7 份';

    public function handle(): int
    {
        $dir = $this->option('dir') ?: storage_path('app/backups');
        File::ensureDirectoryExists($dir);

        $stamp = date('Ymd-His');
        $name = 'tllos-' . $stamp . '.tar.gz';
        $tmp = storage_path('app/backup-tmp-' . $stamp);
        File::ensureDirectoryExists($tmp);

        try {
            // 1) 数据库
            $sqlFile = $tmp . '/db.sql';
            $ok = $this->dumpDatabase($sqlFile);
            if (!$ok) {
                $this->error('mysqldump 失败，已中止（未产生备份包）');
                return self::FAILURE;
            }

            // 2) 上传目录
            $fileCount = 0;
            if (!$this->option('no-files')) {
                $src = storage_path('app/public');
                if (is_dir($src)) {
                    $fileCount = $this->copyTree($src, $tmp . '/files');
                }
            }

            // 3) manifest
            $manifest = [
                'created_at' => date('c'),
                'database' => config('database.connections.mysql.database'),
                'tables' => $this->tableCount(),
                'rows_posts' => (int) \Illuminate\Support\Facades\DB::table('posts')->count(),
                'files' => $fileCount,
                'php' => PHP_VERSION,
                'app_version' => $this->appVersion(),
                'include_files' => !$this->option('no-files'),
            ];
            File::put($tmp . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

            // 4) 打包
            $target = $dir . '/' . $name;
            $cmd = sprintf('tar czf %s -C %s . 2>&1', escapeshellarg($target), escapeshellarg($tmp));
            exec($cmd, $out, $code);
            if ($code !== 0 || !is_file($target)) {
                $this->error('打包失败：' . implode(' ', $out));
                return self::FAILURE;
            }

            $size = round(filesize($target) / 1024 / 1024, 2);
            $this->info("备份完成：{$target}（{$size} MB，{$manifest['tables']} 张表，{$fileCount} 个文件）");

            $this->prune($dir, (int) $this->option('keep'));

            return self::SUCCESS;
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    protected function dumpDatabase(string $sqlFile): bool
    {
        $c = config('database.connections.mysql');
        $cmd = sprintf(
            'mysqldump --single-transaction --quick --skip-lock-tables -h%s -P%s -u%s %s %s > %s 2>/dev/null',
            escapeshellarg((string) ($c['host'] ?? '127.0.0.1')),
            escapeshellarg((string) ($c['port'] ?? '3306')),
            escapeshellarg((string) ($c['username'] ?? 'root')),
            $c['password'] ? '-p' . escapeshellarg((string) $c['password']) : '',
            escapeshellarg((string) ($c['database'] ?? '')),
            escapeshellarg($sqlFile)
        );

        exec($cmd, $out, $code);

        return $code === 0 && is_file($sqlFile) && filesize($sqlFile) > 1024;
    }

    protected function copyTree(string $src, string $dst): int
    {
        File::ensureDirectoryExists($dst);
        $count = 0;

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($it as $item) {
            $rel = ltrim(str_replace($src, '', $item->getPathname()), DIRECTORY_SEPARATOR);
            $to = $dst . DIRECTORY_SEPARATOR . $rel;

            if ($item->isDir()) {
                File::ensureDirectoryExists($to);
            } else {
                File::ensureDirectoryExists(dirname($to));
                @copy($item->getPathname(), $to);
                $count++;
            }
        }

        return $count;
    }

    protected function tableCount(): int
    {
        try {
            return (int) \Illuminate\Support\Facades\DB::select('select count(*) as c from information_schema.tables where table_schema = database()')[0]->c;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    protected function appVersion(): string
    {
        $file = base_path('version.json');

        return is_file($file) ? (string) (json_decode((string) file_get_contents($file), true)['version'] ?? '') : '';
    }

    protected function prune(string $dir, int $keep): void
    {
        if ($keep <= 0) {
            return;
        }

        $files = glob($dir . '/tllos-*.tar.gz') ?: [];
        sort($files);

        $excess = count($files) - $keep;
        for ($i = 0; $i < $excess; $i++) {
            @unlink($files[$i]);
            $this->line('清理旧备份：' . basename($files[$i]));
        }
    }
}
