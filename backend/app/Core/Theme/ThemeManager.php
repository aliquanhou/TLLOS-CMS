<?php

namespace App\Core\Theme;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * 主题管理器（P-06）
 *
 * 约定：
 *   themes/{key}/theme.json  主题清单（key/title/version/colors/logo/description）
 *   themes/{key}/views/      Blade 视图（优先级高于 resources/views）
 *   themes/{key}/assets/     静态资源目录
 *
 * 当前主题保存在 storage/app/active_theme（一行纯文本），
 * 未设置时回落到 config('theme.active')，两者都没有则用 default。
 */
class ThemeManager
{
    protected string $root;

    protected ?array $cache = null;

    public function __construct()
    {
        $this->root = base_path('themes');
    }

    /** @return array<string,array> 全部可用主题 */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $out = [];
        if (File::isDirectory($this->root)) {
            foreach (File::directories($this->root) as $dir) {
                $metaFile = $dir . DIRECTORY_SEPARATOR . 'theme.json';
                if (!File::exists($metaFile)) {
                    continue;
                }
                $meta = json_decode((string) File::get($metaFile), true) ?: [];
                $key = strtolower((string) ($meta['key'] ?? basename($dir)));
                $meta['key'] = $key;
                $meta['path'] = $dir;
                $meta['has_views'] = File::isDirectory($dir . DIRECTORY_SEPARATOR . 'views');
                $meta['has_assets'] = File::isDirectory($dir . DIRECTORY_SEPARATOR . 'assets');
                $out[$key] = $meta;
            }
        }

        ksort($out);

        return $this->cache = $out;
    }

    public function activeKey(): string
    {
        $file = storage_path('app/active_theme');
        $key = File::exists($file) ? trim((string) File::get($file)) : '';
        if ($key === '') {
            $key = (string) config('theme.active', 'default');
        }

        return strtolower($key);
    }

    public function active(): array
    {
        $all = $this->all();
        $key = $this->activeKey();

        if (isset($all[$key])) {
            return $all[$key];
        }

        return $all['default'] ?? [
            'key' => 'default',
            'title' => '默认主题',
            'version' => '0',
        ];
    }

    public function setActive(string $key): bool
    {
        $key = strtolower($key);
        if (!isset($this->all()[$key])) {
            return false;
        }

        $dir = storage_path('app');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0775, true);
        }

        // 记下切换前的主题，给 tllos:theme:rollback 留一条退路（T-07）
        $current = $this->activeKey();
        if ($current !== '' && $current !== $key) {
            File::put($dir . DIRECTORY_SEPARATOR . 'previous_theme', $current);
        }

        File::put($dir . DIRECTORY_SEPARATOR . 'active_theme', $key);
        Cache::forget('theme:active');

        return true;
    }

    /** 切换前的主题（没有则不返回） */
    public function previousKey(): ?string
    {
        $file = storage_path('app/previous_theme');
        $key = File::exists($file) ? strtolower(trim((string) File::get($file))) : '';

        return $key !== '' && isset($this->all()[$key]) ? $key : null;
    }

    /**
     * 主题继承链（T-03 子主题）
     *
     * theme.json 里写 `"parent": "default"` 就是子主题：子主题只放想改的视图，
     * 没写的部分自动回落到父主题，再回落到内核。返回顺序是「子 → 父」，
     * 最多 5 层，遇到环或断链就停并回落内核，不会死循环。
     *
     * @return string[]
     */
    public function chain(?string $key = null): array
    {
        $all = $this->all();
        $key = strtolower($key ?? $this->activeKey());

        $out = [];
        $seen = [];
        while ($key !== '' && isset($all[$key]) && !isset($seen[$key]) && count($out) < 5) {
            $out[] = $key;
            $seen[$key] = true;
            $key = strtolower(trim((string) ($all[$key]['parent'] ?? '')));
        }

        return $out;
    }

    /** 链上每层的视图目录（子在前，父在后），只返回真实存在的 */
    public function viewPaths(?string $key = null): array
    {
        $all = $this->all();
        $paths = [];
        foreach ($this->chain($key) as $k) {
            $views = ($all[$k]['path'] ?? '') . DIRECTORY_SEPARATOR . 'views';
            if (($all[$k]['path'] ?? '') !== '' && File::isDirectory($views)) {
                $paths[] = $views;
            }
        }

        return $paths;
    }

    /** 链上每层的 theme.php，父在前、子在后，子可覆盖父 */
    public function hookFiles(?string $key = null): array
    {
        $all = $this->all();
        $files = [];
        foreach (array_reverse($this->chain($key)) as $k) {
            $f = ($all[$k]['path'] ?? '') . DIRECTORY_SEPARATOR . 'theme.php';
            if (($all[$k]['path'] ?? '') !== '' && File::exists($f)) {
                $files[] = $f;
            }
        }

        return $files;
    }

    /** 当前主题的视图目录（存在才返回） */
    public function viewPath(): ?string
    {
        $path = $this->active()['path'] ?? '';
        if ($path === '') {
            return null;
        }
        $views = $path . DIRECTORY_SEPARATOR . 'views';

        return File::isDirectory($views) ? $views : null;
    }

    /** 前台/后台可读的主题配置（不含服务器绝对路径） */
    public function publicConfig(): array
    {
        $meta = $this->active();
        unset($meta['path']);

        return $meta;
    }
}
