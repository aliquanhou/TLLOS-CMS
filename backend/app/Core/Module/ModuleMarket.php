<?php

namespace App\Core\Module;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * 模块市场（E-04）
 *
 * 市场只做两件事：列清单、按 key 下载安装包。安装动作本身完全复用 ModuleInstaller，
 * 所以「市场装」和「后台上传装」走同一套闸门（manifest 校验、危险函数扫描、php -l、
 * 迁移改名），不会因为来源不同降低安全标准。
 *
 * 清单地址由设置项 module_market_url 指定（https），格式：
 * { "modules": [ { "key": "...", "title": "...", "version": "...",
 *                  "description": "...", "zip": "https://...zip", "sha256": "..." } ] }
 */
class ModuleMarket
{
    public function __construct(
        protected ModuleManager $manager,
        protected ModuleInstaller $installer
    ) {
    }

    public function url(): string
    {
        return trim((string) (setting('module_market_url') ?: ''));
    }

    /** 拉清单并与本地状态合并（已装 / 已启用 / 可升级） */
    public function index(): array
    {
        $url = $this->url();
        if ($url === '') {
            return [
                'status'  => 'unconfigured',
                'message' => '还没有配置模块市场地址（设置项 module_market_url）',
                'modules' => [],
            ];
        }

        if (!preg_match('#^https://#i', $url)) {
            return ['status' => 'invalid', 'message' => '模块市场地址必须是 https', 'modules' => []];
        }

        try {
            $resp = Http::timeout(10)->acceptJson()->get($url);
        } catch (Throwable $e) {
            return ['status' => 'error', 'message' => '拉取清单失败：' . $e->getMessage(), 'modules' => []];
        }

        if (!$resp->ok()) {
            return ['status' => 'error', 'message' => '清单返回 HTTP ' . $resp->status(), 'modules' => []];
        }

        $data = $resp->json();
        $rows = is_array($data) ? ($data['modules'] ?? $data) : [];
        if (!is_array($rows)) {
            return ['status' => 'error', 'message' => '清单格式不对', 'modules' => []];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['key']) || empty($row['zip'])) {
                continue;
            }
            $key = (string) $row['key'];
            $installed = $this->manager->get($key);

            $out[] = [
                'key'           => $key,
                'title'         => (string) ($row['title'] ?? $key),
                'version'       => (string) ($row['version'] ?? ''),
                'description'   => (string) ($row['description'] ?? ''),
                'zip'           => (string) $row['zip'],
                'sha256'        => (string) ($row['sha256'] ?? ''),
                'installed'     => $installed !== null,
                'enabled'       => $installed !== null && !empty($installed['enabled']),
                'local_version' => $installed !== null ? (string) ($installed['version'] ?? '') : '',
                'can_upgrade'   => $installed !== null
                    && !empty($row['version'])
                    && version_compare((string) $row['version'], (string) ($installed['version'] ?? '0'), '>'),
            ];
        }

        return ['status' => 'ok', 'message' => '共 ' . count($out) . ' 个模块', 'modules' => $out];
    }

    /** 从市场安装一个模块：下载 → 校验 sha256 → 走 ModuleInstaller 全套闸门 */
    public function install(string $key, ?int $adminId = null): array
    {
        $index = $this->index();
        if (($index['status'] ?? '') !== 'ok') {
            return ['ok' => false, 'message' => $index['message'] ?? '市场不可用'];
        }

        $target = null;
        foreach ($index['modules'] as $m) {
            if ($m['key'] === $key) {
                $target = $m;
                break;
            }
        }
        if ($target === null) {
            return ['ok' => false, 'message' => '市场里没有这个模块：' . $key];
        }

        $zipUrl = $target['zip'];
        if (!preg_match('#^https://#i', $zipUrl)) {
            return ['ok' => false, 'message' => '模块包地址必须是 https'];
        }

        $dir = storage_path('app/module-tmp');
        File::ensureDirectoryExists($dir);
        $tmp = $dir . '/market-' . $key . '-' . uniqid() . '.zip';

        try {
            $resp = Http::timeout(60)->get($zipUrl);
            if (!$resp->ok()) {
                return ['ok' => false, 'message' => '下载失败：HTTP ' . $resp->status()];
            }
            File::put($tmp, $resp->body());

            if (($target['sha256'] ?? '') !== '') {
                $actual = hash_file('sha256', $tmp);
                if (!hash_equals(strtolower((string) $target['sha256']), strtolower((string) $actual))) {
                    return ['ok' => false, 'message' => '校验和不匹配，已拒绝安装'];
                }
            }

            $result = $this->installer->install($tmp, $adminId, true, 'market:' . $key);
            if (!empty($result['ok'])) {
                return [
                    'ok'      => true,
                    'message' => '已安装 ' . $target['title'] . ' ' . $target['version'],
                    'detail'  => $result,
                ];
            }

            return ['ok' => false, 'message' => '安装被拒绝：' . ($result['message'] ?? '未知原因'), 'detail' => $result];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '安装异常：' . $e->getMessage()];
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
