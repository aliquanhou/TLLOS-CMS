<?php

namespace App\Core\Ops;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * 更新检查（E-05 / V-03 的后台出口）
 *
 * 原则：**检查不等于升级**。这里只负责回答「有没有新版、新版是什么、包在哪、校验和是多少」，
 * 不自动覆盖任何文件——自动更新会冲掉站主改过的模板，这种事故无法用日志弥补。
 */
class UpdateChecker
{
    /** 当前版本信息（version.json） */
    public function current(): array
    {
        $file = base_path('version.json');
        if (!is_file($file)) {
            return ['version' => '0.0.0', 'channel' => 'unknown', 'released' => null];
        }

        $data = json_decode((string) file_get_contents($file), true);

        return [
            'version'  => (string) ($data['version'] ?? '0.0.0'),
            'channel'  => (string) ($data['channel'] ?? 'stable'),
            'released' => $data['released'] ?? null,
        ];
    }

    /** 清单地址：设置里配，未配置则返回未启用 */
    public function manifestUrl(): string
    {
        return trim((string) (setting('update_manifest_url') ?: ''));
    }

    /**
     * 检查更新。
     * 清单格式：
     * { "version": "1.1.0", "url": "https://.../tllos-1.1.0.tar.gz",
     *   "sha256": "…", "notes": "…", "released": "2026-12-27" }
     */
    public function check(): array
    {
        $current = $this->current();
        $url = $this->manifestUrl();

        if ($url === '') {
            return [
                'status'  => 'unconfigured',
                'current' => $current,
                'message' => '还没有配置更新清单地址（设置项 update_manifest_url）',
            ];
        }

        if (!preg_match('#^https://#i', $url)) {
            return [
                'status'  => 'invalid',
                'current' => $current,
                'message' => '更新清单必须是 https 地址',
            ];
        }

        try {
            $resp = Http::timeout(10)->acceptJson()->get($url);
        } catch (Throwable $e) {
            return ['status' => 'error', 'current' => $current, 'message' => '拉取清单失败：' . $e->getMessage()];
        }

        if (!$resp->ok()) {
            return ['status' => 'error', 'current' => $current, 'message' => '清单返回 HTTP ' . $resp->status()];
        }

        $data = $resp->json();
        if (!is_array($data) || empty($data['version']) || empty($data['url'])) {
            return ['status' => 'error', 'current' => $current, 'message' => '清单格式不对：至少需要 version 与 url'];
        }

        $hasUpdate = version_compare((string) $data['version'], (string) $current['version'], '>');

        return [
            'status'  => $hasUpdate ? 'update_available' : 'up_to_date',
            'current' => $current,
            'latest'  => [
                'version'  => (string) $data['version'],
                'url'      => (string) $data['url'],
                'sha256'   => (string) ($data['sha256'] ?? ''),
                'notes'    => (string) ($data['notes'] ?? ''),
                'released' => $data['released'] ?? null,
            ],
            'message' => $hasUpdate
                ? '有新版本 ' . $data['version'] . '（当前 ' . $current['version'] . '）'
                : '已是最新版本（' . $current['version'] . '）',
        ];
    }
}
