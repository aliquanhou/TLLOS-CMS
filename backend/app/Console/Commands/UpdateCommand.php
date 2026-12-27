<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * tllos:update —— 版本检查与更新包下载（V-03）
 *
 * 只做「检查 + 下载 + 校验」，不做自动覆盖：
 *   核心代码是线上跑的东西，自动替换等于把「谁改坏了」的责任交给一个脚本。
 *   这里的边界是——告诉你有新版、把包下下来、验明 sha256，剩下的一步交给人。
 *
 * 清单格式（JSON，放哪都行，地址写在 setting「更新清单地址」或 config）：
 *   {
 *     "version": "1.1.0",
 *     "released": "2026-12-30",
 *     "url": "https://example.com/tllos-1.1.0.tar.gz",
 *     "sha256": "…",
 *     "notes": "更新说明"
 *   }
 */
class UpdateCommand extends Command
{
    protected $signature = 'tllos:update
        {--check : 检查是否有新版本}
        {--download : 下载并校验更新包（需要清单里有 url 与 sha256）}
        {--manifest= : 清单地址，省略则读 setting「更新清单地址」}';

    protected $description = '检查核心新版本并下载校验更新包；不自动覆盖线上代码';

    public function handle(): int
    {
        $local = $this->localVersion();
        $this->line('当前版本：' . ($local['version'] ?: '未知') . '（' . ($local['released'] ?? '—') . '）');

        $manifestUrl = (string) ($this->option('manifest') ?: setting('更新清单地址'));
        if ($manifestUrl === '') {
            $this->warn('没有配置更新清单地址（setting「更新清单地址」或 --manifest=）');
            return $this->option('check') ? self::SUCCESS : self::FAILURE;
        }

        try {
            $res = Http::timeout(10)->get($manifestUrl);
            if (!$res->ok()) {
                $this->error('清单获取失败：HTTP ' . $res->status());
                return self::FAILURE;
            }
            $remote = $res->json();
        } catch (\Throwable $e) {
            $this->error('清单获取异常：' . $e->getMessage());
            return self::FAILURE;
        }

        if (!is_array($remote) || empty($remote['version'])) {
            $this->error('清单格式不对：缺少 version');
            return self::FAILURE;
        }

        $this->line('远端版本：' . $remote['version'] . '（' . ($remote['released'] ?? '—') . '）');

        $newer = version_compare((string) $remote['version'], (string) ($local['version'] ?: '0'), '>');
        if (!$newer) {
            $this->info('已是最新版本。');
            return self::SUCCESS;
        }

        $this->info('发现新版本：' . $remote['version']);
        if (!empty($remote['notes'])) {
            $this->line('更新说明：' . $remote['notes']);
        }

        if (!$this->option('download')) {
            $this->line('加 --download 可下载并校验更新包。');
            return self::SUCCESS;
        }

        if (empty($remote['url'])) {
            $this->error('清单里没有 url，无法下载');
            return self::FAILURE;
        }

        $dir = storage_path('app/updates');
        File::ensureDirectoryExists($dir);
        $target = $dir . '/tllos-' . $remote['version'] . '.tar.gz';

        $this->line('下载中…');
        try {
            $binary = Http::timeout(120)->get($remote['url'])->body();
        } catch (\Throwable $e) {
            $this->error('下载失败：' . $e->getMessage());
            return self::FAILURE;
        }

        File::put($target, $binary);
        $sha = hash_file('sha256', $target);
        $expect = strtolower((string) ($remote['sha256'] ?? ''));

        if ($expect !== '' && !hash_equals($expect, $sha)) {
            @unlink($target);
            $this->error('校验失败：期望 ' . $expect . '，实际 ' . $sha . '（已删除下载文件）');
            return self::FAILURE;
        }

        $this->info('已下载：' . $target);
        $this->line('sha256：' . $sha . ($expect !== '' ? '（与清单一致）' : '（清单未提供 sha256，请自行核对）'));
        $this->newLine();
        $this->warn('更新包不会自动覆盖线上代码。请人工解包、备份、切换后跑 tllos:doctor 与 tllos:backup。');

        return self::SUCCESS;
    }

    protected function localVersion(): array
    {
        $file = base_path('version.json');
        if (!is_file($file)) {
            return ['version' => '', 'released' => ''];
        }

        $json = json_decode((string) file_get_contents($file), true) ?: [];

        return [
            'version' => (string) ($json['version'] ?? ''),
            'released' => (string) ($json['released'] ?? ''),
        ];
    }
}
