<?php

namespace App\Modules\Seo\Support;

/**
 * SEO 取值解析：后台配置 + 站点原值 → 最终输出。
 *
 * 放在 Support 里、不碰数据库、不碰 Laravel 助手，是为了让「管理页的预览」和
 * 「线上真实输出」走同一份代码——预览要是另一套逻辑，那预览就是骗人的。
 * DB 读取由调用方注入（$rows 数组），本类只做合并规则。
 *
 * 合并优先级（高 → 低）：
 *   1. 精确路径匹配 /shop/industries/knitting
 *   2. 前缀路径 /shop/industries/（结尾写 / 或 *，取最长者）
 *   3. 站点原值（页面自己算出来的 title/description）
 *   4. 全局默认（settings group=seo）
 */
final class SeoResolver
{
    /** 全局默认键名与默认值；后台没填时用它兜底 */
    public const DEFAULTS = [
        'site_name'        => 'TLLOS',
        'title_template'   => '{title} | {sitename}',
        'default_title'    => '',
        'default_desc'     => '',
        'default_og_image' => '/og-default.jpg',
        'twitter_site'     => '',
        'default_robots'   => 'index, follow',
        'hreflang_enabled' => '1',
        'alt_template'     => '{name} · {spec} · 针织提花 BMP 花型',
        'title_max'        => '60',
        'desc_max'         => '160',
    ];

    /** 路径 → 优先级：0 精确 1 前缀 2 通配 */
    public static function priorityOf(string $path): int
    {
        if (substr($path, -1) === '*') {
            return 2;
        }
        if (substr($path, -1) === '/') {
            return 1;
        }

        return 0;
    }

    /** 规范化路径：去查询串、去尾部多余斜杠、统一小写域名部分不处理（路径区分大小写按原样存） */
    public static function normalizePath(string $path): string
    {
        $path = trim($path);
        $p = parse_url($path, PHP_URL_PATH);
        if (is_string($p) && $p !== '') {
            $path = $p;
        }
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        // 保留结尾 * 与结尾 /，中间多余斜杠压掉
        $keepTail = substr($path, -1);

        $path = preg_replace('~/+~', '/', $path) ?: $path;

        if ($keepTail === '/' && substr($path, -1) !== '/') {
            $path .= '/';
        }

        return $path;
    }

    /**
     * 从配置行里挑出对给定路径最合适的一条。
     *
     * @param array<int,array<string,mixed>> $rows 已按 status=1 过滤的行
     */
    public static function match(string $path, array $rows): ?array
    {
        $path = self::normalizePath($path);

        $exact = null;
        $prefixBest = null;
        $prefixLen = -1;

        foreach ($rows as $row) {
            $rule = self::normalizePath((string) ($row['path'] ?? ''));
            if ($rule === '') {
                continue;
            }

            $kind = self::priorityOf($rule);

            if ($kind === 0) {
                if ($rule === $path && $exact === null) {
                    $exact = $row;
                }
                continue;
            }

            // 前缀 / 通配：把 * 或结尾 / 去掉后当纯前缀比
            $base = rtrim(rtrim($rule, '*'), '/');
            if ($base === '' || $base === '/') {
                $base = '/';
            }

            if ($base === '/' || str_starts_with($path, $base . '/') || $path === $base) {
                if (strlen($base) > $prefixLen) {
                    $prefixLen = strlen($base);
                    $prefixBest = $row;
                }
            }
        }

        return $exact ?? $prefixBest;
    }

    /**
     * 合并出最终 SEO 上下文。
     *
     * @param array<string,mixed> $site   页面自己算出来的 title/description/canonical/robots/image/lang/alternates/jsonLd
     * @param array<string,mixed> $global settings group=seo 的值
     * @param array<string,mixed>|null $override 命中的配置行
     */
    public static function apply(array $site, array $global, ?array $override, string $path = ''): array
    {
        $g = array_merge(self::DEFAULTS, array_filter($global, static fn ($v) => $v !== null && $v !== ''));

        $title = self::pick($override['title'] ?? null, $site['title'] ?? '', $g['default_title']);
        $title = self::applyTitleTemplate((string) $title, $g);

        $desc = self::pick($override['description'] ?? null, $site['description'] ?? '', $g['default_desc']);

        $robots = self::pick($override['robots'] ?? null, $site['robots'] ?? '', $g['default_robots']);

        $canonical = self::pick($override['canonical'] ?? null, $site['canonical'] ?? '');
        if ($canonical === '' ) {
            $canonical = $path === '' ? '' : $path;
        }

        $image = self::pick($override['og_image'] ?? null, $site['image'] ?? '', $g['default_og_image']);

        $out = $site;
        $out['title'] = $title;
        $out['description'] = $desc;
        $out['robots'] = $robots;
        $out['canonical'] = $canonical;
        $out['image'] = $image;
        $out['ogTitle'] = self::pick($override['og_title'] ?? null, $title);
        $out['ogDescription'] = self::pick($override['og_description'] ?? null, $desc);

        if (! empty($override['keywords'])) {
            $out['keywords'] = (string) $override['keywords'];
        }

        if (! empty($override['jsonld_extra'])) {
            $extra = json_decode((string) $override['jsonld_extra'], true);
            if (is_array($extra)) {
                $existing = $out['jsonLd'] ?? [];
                $existing = is_array($existing) ? $existing : [];
                $out['jsonLd'] = array_is_list($extra)
                    ? array_merge($existing, $extra)
                    : array_merge($existing, [$extra]);
            }
        }

        if ((string) $g['hreflang_enabled'] === '0') {
            unset($out['alternates']);
        }

        if (! empty($g['twitter_site'])) {
            $out['twitterSite'] = (string) $g['twitter_site'];
        }

        $out['_matched_rule'] = $override['path'] ?? null;

        return $out;
    }

    /** title 套模板；已有站点名的不重复拼 */
    public static function applyTitleTemplate(string $title, array $global): string
    {
        $tpl = (string) ($global['title_template'] ?? '{title} | {sitename}');
        $site = (string) ($global['site_name'] ?? 'TLLOS');

        if ($title === '') {
            return $site;
        }

        if (! str_contains($tpl, '{title}')) {
            $tpl = '{title} | {sitename}';
        }

        if (str_contains($title, $site)) {
            return $title;
        }

        return str_replace(['{title}', '{sitename}'], [$title, $site], $tpl);
    }

    /** 长度体检：给后台字数条和审计共用 */
    public static function lengthReport(string $title, string $desc, array $global = []): array
    {
        $g = array_merge(self::DEFAULTS, $global);
        $tMax = (int) $g['title_max'];
        $dMax = (int) $g['desc_max'];

        return [
            'title_len'     => mb_strlen($title),
            'title_max'     => $tMax,
            'title_state'   => self::state(mb_strlen($title), 15, $tMax),
            'desc_len'      => mb_strlen($desc),
            'desc_max'      => $dMax,
            'desc_state'    => self::state(mb_strlen($desc), 50, $dMax),
        ];
    }

    private static function state(int $len, int $min, int $max): string
    {
        if ($len === 0) {
            return 'empty';
        }
        if ($len < $min) {
            return 'short';
        }
        if ($len > $max) {
            return 'long';
        }

        return 'ok';
    }

    private static function pick(?string ...$candidates): string
    {
        foreach ($candidates as $c) {
            if ($c !== null && trim((string) $c) !== '') {
                return (string) $c;
            }
        }

        return '';
    }
}
