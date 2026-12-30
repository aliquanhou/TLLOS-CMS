<?php

namespace App\Core\Theme;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 主题定制器（T-06）
 *
 * 分工要清楚：
 *   - theme.json 归「主题作者」：默认配色、logo、favicon，随主题一起发布；
 *   - settings 表归「站主」：不想改主题代码就能换的几项（品牌名、主色、页脚、首页模块…）。
 *
 * 读取顺序：站主覆盖 > 主题默认 > 内核兜底。这样换主题不会把站主的定制冲掉，
 * 主题升级也不会把站主的品牌色改回去。
 */
class Customizer
{
    /** 所有可定制项的键都在这里，写接口只认白名单（防止往 settings 里塞任意键） */
    public const KEYS = [
        'brand_name', 'brand_sub', 'logo', 'favicon',
        'color_primary', 'color_accent', 'color_background', 'color_text',
        'footer_text', 'footer_note',
        'home_hero_title', 'home_hero_sub', 'home_hero_cta', 'home_hero_link',
        'home_show_hero', 'home_show_latest', 'home_show_products', 'home_show_archive',
        'archive_columns', 'content_width',
    ];

    protected const PREFIX = 'custom_';

    /** 定制项定义：后台表单按这个渲染，不许前端自己编字段 */
    public static function schema(): array
    {
        return [
            'brand_name'        => ['label' => '站点名称', 'type' => 'text', 'group' => 'brand'],
            'brand_sub'         => ['label' => '站点副标题', 'type' => 'text', 'group' => 'brand'],
            'logo'              => ['label' => 'Logo 图片地址', 'type' => 'text', 'group' => 'brand'],
            'favicon'           => ['label' => 'Favicon 地址', 'type' => 'text', 'group' => 'brand'],

            'color_primary'     => ['label' => '主色', 'type' => 'color', 'group' => 'color'],
            'color_accent'      => ['label' => '强调色', 'type' => 'color', 'group' => 'color'],
            'color_background'  => ['label' => '页面底色', 'type' => 'color', 'group' => 'color'],
            'color_text'        => ['label' => '正文颜色', 'type' => 'color', 'group' => 'color'],

            'home_hero_title'   => ['label' => '首页大标题', 'type' => 'text', 'group' => 'home'],
            'home_hero_sub'     => ['label' => '首页副标题', 'type' => 'textarea', 'group' => 'home'],
            'home_hero_cta'     => ['label' => '首页按钮文字', 'type' => 'text', 'group' => 'home'],
            'home_hero_link'    => ['label' => '首页按钮链接', 'type' => 'text', 'group' => 'home'],
            'home_show_hero'    => ['label' => '显示首页头图区', 'type' => 'bool', 'group' => 'home'],
            'home_show_latest'  => ['label' => '显示最新内容', 'type' => 'bool', 'group' => 'home'],
            'home_show_products'=> ['label' => '显示花型推荐', 'type' => 'bool', 'group' => 'home'],
            'home_show_archive' => ['label' => '显示归档入口', 'type' => 'bool', 'group' => 'home'],

            'footer_text'       => ['label' => '页脚版权文字', 'type' => 'text', 'group' => 'footer'],
            'footer_note'       => ['label' => '页脚补充说明', 'type' => 'text', 'group' => 'footer'],

            'archive_columns'   => ['label' => '列表每行列数', 'type' => 'int', 'group' => 'layout'],
            'content_width'     => ['label' => '内容最大宽度（px）', 'type' => 'int', 'group' => 'layout'],
        ];
    }

    /** 当前生效的全部定制值（站主覆盖 > 主题默认 > 兜底） */
    public function all(): array
    {
        $theme = $this->themeDefaults();
        $stored = $this->stored();

        $out = [];
        foreach (self::schema() as $key => $def) {
            $value = array_key_exists($key, $stored) && $stored[$key] !== null && $stored[$key] !== ''
                ? $stored[$key]
                : ($theme[$key] ?? $this->fallback($key, $def));
            $out[$key] = $def['type'] === 'bool' ? (bool) $value
                : ($def['type'] === 'int' ? (int) $value : (string) $value);
        }

        return $out;
    }

    /** 已存进 settings 的覆盖值（只取白名单键） */
    protected function stored(): array
    {
        try {
            if (!Schema::hasTable('settings')) {
                return [];
            }
            $rows = DB::table('settings')
                ->whereIn('name', array_map(fn ($k) => self::PREFIX . $k, self::KEYS))
                ->get(['name', 'value']);

            $out = [];
            foreach ($rows as $row) {
                $out[substr($row->name, strlen(self::PREFIX))] = $row->value;
            }

            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    /** 主题默认值（theme.json + 站点设置里的老字段，保证迁移期不跳变） */
    protected function themeDefaults(): array
    {
        $theme = [];
        try {
            $theme = app(ThemeManager::class)->publicConfig();
        } catch (Throwable $e) {
            $theme = [];
        }

        $colors = $theme['colors'] ?? [];

        return [
            // 站点名/副标题在历史上有中英两套键名，这里按同一口径回退，
            // 否则会出现「品牌位显示主题名」这种明显不对的结果
            'brand_name'       => (string) (setting('站点名称') ?: setting('site_name') ?: 'TLLOS'),
            'brand_sub'        => (string) (setting('站点副标题') ?: setting('site_slogan') ?: ''),
            'logo'             => (string) ($theme['logo'] ?? ''),
            'favicon'          => (string) ($theme['favicon'] ?? '/favicon.ico'),
            'color_primary'    => (string) ($colors['primary'] ?? '#0f3d5c'),
            'color_accent'     => (string) ($colors['accent'] ?? '#e2b04a'),
            'color_background' => (string) ($colors['background'] ?? '#ffffff'),
            'color_text'       => (string) ($colors['text'] ?? '#16202b'),
            'footer_text'      => '© ' . date('Y') . ' ' . ((string) (setting('站点名称') ?: 'TLLOS')),
            'footer_note'      => '',
            'home_hero_title'  => '',
            'home_hero_sub'    => '',
            'home_hero_cta'    => '',
            'home_hero_link'   => '',
            'archive_columns'  => 3,
            'content_width'    => 1080,
        ];
    }

    protected function fallback(string $key, array $def): string|int|bool
    {
        return match ($def['type']) {
            'bool' => true,
            'int'  => $key === 'content_width' ? 1080 : 3,
            default => '',
        };
    }

    /** 保存（只写白名单，空值等于「恢复主题默认」） */
    public function save(array $input): array
    {
        $schema = self::schema();
        $saved = [];
        $skipped = [];

        foreach ($input as $key => $value) {
            if (!isset($schema[$key])) {
                $skipped[] = $key;
                continue;
            }

            $type = $schema[$key]['type'];
            if ($type === 'bool') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
                $value = $value ? '1' : '0';
            } elseif ($type === 'int') {
                $value = (string) max(1, (int) $value);
            } else {
                $value = trim((string) $value);
                // 颜色只接受 #rgb / #rrggbb，避免把 CSS 注入塞进样式变量
                if ($schema[$key]['type'] === 'color' && $value !== '' && !preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
                    continue;
                }
            }

            $this->put(self::PREFIX . $key, $value);
            $saved[$key] = $value;
        }

        Cache::forget('tllos:customizer');
        \App\Core\Content\ContentVersion::bump('theme');

        return ['saved' => $saved, 'skipped' => $skipped];
    }

    protected function put(string $name, string $value): void
    {
        $exists = DB::table('settings')->where('name', $name)->exists();
        if ($exists) {
            DB::table('settings')->where('name', $name)->update(['value' => $value, 'updated_at' => now()]);
        } else {
            DB::table('settings')->insert([
                'name' => $name, 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** 前台用的 CSS 变量串（直接塞进 <style> 的 :root） */
    public function cssVars(): string
    {
        $c = $this->all();

        $vars = [
            '--brand' => $c['color_primary'],
            '--accent' => $c['color_accent'],
            '--ink' => $c['color_text'],
            '--bg' => $c['color_background'],
            '--page' => strtolower($c['color_background']) === '#ffffff' ? '#f6f7f9' : $c['color_background'],
            '--wrap-max' => $c['content_width'] . 'px',
        ];

        $out = [];
        foreach ($vars as $k => $v) {
            if ($v === '' || $v === null) {
                continue;
            }
            $out[] = $k . ': ' . $v . ';';
        }

        return implode(' ', $out);
    }
}
