<?php

namespace App\Modules\Seo\Support;

/**
 * 页面 SEO 体检。纯数组进、纯数组出，不做 DB 查询，方便离线测。
 *
 * 判据只报「能确定是问题」的项，不给分数、不编指标：
 *   missing_title / missing_desc  缺
 *   dup_title / dup_desc          重复（同一个 title 出现在多个页面，自己跟自己抢词）
 *   title_short / title_long      长度越界
 *   desc_short / desc_long
 *   noindex_indexable_conflict    页面被 noindex 却还在 sitemap 里
 */
final class SeoAudit
{
    /**
     * @param array<int,array{path:string,title:string,description:string,robots?:string,in_sitemap?:bool}> $pages
     * @param array<string,mixed> $global
     */
    public static function run(array $pages, array $global = []): array
    {
        $issues = [];
        $byTitle = [];
        $byDesc = [];

        foreach ($pages as $p) {
            $path = (string) ($p['path'] ?? '');
            $title = trim((string) ($p['title'] ?? ''));
            $desc = trim((string) ($p['description'] ?? ''));
            $robots = strtolower((string) ($p['robots'] ?? ''));
            $rep = SeoResolver::lengthReport($title, $desc, $global);

            if ($title === '') {
                $issues[] = self::item($path, 'missing_title', '标题为空');
            } else {
                $byTitle[$title][] = $path;
                if ($rep['title_state'] === 'short') {
                    $issues[] = self::item($path, 'title_short', "标题 {$rep['title_len']} 字，偏短（建议 15–{$rep['title_max']}）");
                } elseif ($rep['title_state'] === 'long') {
                    $issues[] = self::item($path, 'title_long', "标题 {$rep['title_len']} 字，超过 {$rep['title_max']}，搜索结果会被截断");
                }
            }

            if ($desc === '') {
                $issues[] = self::item($path, 'missing_desc', '描述为空');
            } else {
                $byDesc[$desc][] = $path;
                if ($rep['desc_state'] === 'short') {
                    $issues[] = self::item($path, 'desc_short', "描述 {$rep['desc_len']} 字，偏短（建议 50–{$rep['desc_max']}）");
                } elseif ($rep['desc_state'] === 'long') {
                    $issues[] = self::item($path, 'desc_long', "描述 {$rep['desc_len']} 字，超过 {$rep['desc_max']}，会被截断");
                }
            }

            if (str_contains($robots, 'noindex') && ! empty($p['in_sitemap'])) {
                $issues[] = self::item($path, 'noindex_indexable_conflict', '设了 noindex，却仍在 sitemap 里');
            }
        }

        foreach ($byTitle as $title => $paths) {
            if (count($paths) > 1) {
                foreach ($paths as $path) {
                    $issues[] = self::item($path, 'dup_title', '标题与 ' . (count($paths) - 1) . ' 个页面重复：' . $title);
                }
            }
        }

        foreach ($byDesc as $desc => $paths) {
            if (count($paths) > 1) {
                foreach ($paths as $path) {
                    $issues[] = self::item($path, 'dup_desc', '描述与 ' . (count($paths) - 1) . ' 个页面重复');
                }
            }
        }

        $counts = [];
        foreach ($issues as $i) {
            $counts[$i['code']] = ($counts[$i['code']] ?? 0) + 1;
        }

        return [
            'total_pages' => count($pages),
            'total_issues' => count($issues),
            'counts' => $counts,
            'issues' => $issues,
        ];
    }

    private static function item(string $path, string $code, string $message): array
    {
        return ['path' => $path, 'code' => $code, 'message' => $message];
    }
}
