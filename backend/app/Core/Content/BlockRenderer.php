<?php

namespace App\Core\Content;

/**
 * 内容块 → HTML 渲染器
 *
 * 一个渲染器同时服务三个出口：
 *  1) posts.content 兜底（旧前台、SEO、站内检索）
 *  2) PDF 打样单/报价单（Chromium 打印，样式必须内联/内嵌，不能依赖外部 CSS）
 *  3) 邮件/其它非 SPA 端点
 *
 * 口径：渲染必须是纯函数（不查库），入参只有 blocks 与 options（如 baseUrl），
 * 这样 PDF 与网页看到的内容一定一致，不会出现"PDF 里少了一张图"这类漂移。
 */
class BlockRenderer
{
    /** PDF 等 file:// 场景下需要把站内相对路径绝对化 */
    protected static $absoluteBase = null;

    public static function render(array $blocks, array $options = []): string
    {
        $baseUrl = rtrim((string) ($options['base_url'] ?? ''), '/');
        static::$absoluteBase = !empty($options['absolute']) ? $baseUrl : null;

        $html = '';
        foreach ($blocks as $block) {
            $type = (string) ($block['type'] ?? '');
            $data = (array) ($block['data'] ?? []);
            $method = 'render' . str_replace(' ', '', ucwords(str_replace('_', ' ', $type)));
            $html .= method_exists(static::class, $method)
                ? static::$method($data, $baseUrl)
                : '';
        }

        static::$absoluteBase = null;
        return $html;
    }

    protected static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** 富文本：只放行安全的排版标签 */
    protected static function rich($v): string
    {
        $allowed = '<p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><h2><h3><h4><code><pre><span><img>';
        $html = strip_tags((string) $v, $allowed);
        // 去掉事件属性与 javascript: 协议
        $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
        $html = preg_replace('#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1="#"', $html);
        return $html;
    }

    protected static function url(string $u, string $baseUrl): string
    {
        $u = trim($u);
        if ($u === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $u) || str_starts_with($u, 'data:')) {
            return $u;
        }
        // file:// 场景（PDF）下站内相对路径必须绝对化，否则图片全部失效
        if (static::$absoluteBase !== null && str_starts_with($u, '/')) {
            return static::$absoluteBase . $u;
        }
        if (str_starts_with($u, '/')) {
            return $u;
        }
        return $baseUrl !== '' ? $baseUrl . '/' . ltrim($u, '/') : $u;
    }

    // ===== 基础块 =====

    protected static function renderParagraph(array $d, string $baseUrl): string
    {
        $text = static::rich($d['text'] ?? '');
        if (trim($text) === '') {
            return '';
        }
        return '<div class="blk blk-paragraph" style="margin:0 0 14px">' . $text . '</div>';
    }

    protected static function renderHeading(array $d, string $baseUrl): string
    {
        $text = static::e($d['text'] ?? '');
        if ($text === '') {
            return '';
        }
        $level = in_array(($d['level'] ?? 'h2'), ['h2', 'h3'], true) ? $d['level'] : 'h2';
        $size = $level === 'h2' ? '18px' : '16px';
        return '<' . $level . ' class="blk blk-heading" style="font-size:' . $size . ';margin:18px 0 10px;font-weight:600;color:#1f2329">' . $text . '</' . $level . '>';
    }

    // ===== 媒体块 =====

    protected static function renderImage(array $d, string $baseUrl): string
    {
        $src = static::url((string) ($d['url'] ?? ''), $baseUrl);
        if ($src === '') {
            return '';
        }
        $alt = static::e($d['alt'] ?? '');
        $cap = trim((string) ($d['caption'] ?? ''));
        $html = '<figure class="blk blk-image" style="margin:0 0 14px;text-align:center">';
        $html .= '<img src="' . static::e($src) . '" alt="' . $alt . '" style="max-width:100%;border-radius:6px">';
        if ($cap !== '') {
            $html .= '<figcaption style="font-size:12px;color:#8a919f;margin-top:6px">' . static::e($cap) . '</figcaption>';
        }
        return $html . '</figure>';
    }

    protected static function renderGallery(array $d, string $baseUrl): string
    {
        $images = (array) ($d['images'] ?? []);
        if (!$images) {
            return '';
        }
        $cols = (int) ($d['columns'] ?? 3);
        $cols = in_array($cols, [2, 3, 4], true) ? $cols : 3;
        $html = '<div class="blk blk-gallery" style="display:grid;grid-template-columns:repeat(' . $cols . ',1fr);gap:8px;margin:0 0 14px">';
        foreach ($images as $img) {
            $src = static::url((string) ($img['url'] ?? ''), $baseUrl);
            if ($src === '') {
                continue;
            }
            $cap = trim((string) ($img['caption'] ?? ''));
            $html .= '<figure style="margin:0">'
                . '<img src="' . static::e($src) . '" alt="' . static::e($cap) . '" style="width:100%;border-radius:6px;display:block">'
                . ($cap !== '' ? '<figcaption style="font-size:12px;color:#8a919f;margin-top:4px">' . static::e($cap) . '</figcaption>' : '')
                . '</figure>';
        }
        return $html . '</div>';
    }

    // ===== 行业块 =====

    protected static function renderSpecTable(array $d, string $baseUrl): string
    {
        $rows = (array) ($d['rows'] ?? []);
        if (!$rows) {
            return '';
        }
        return static::tableHtml('spec-table', (string) ($d['title'] ?? '图案参数'), $rows, ['label' => '参数名', 'value' => '值'], $baseUrl);
    }

    protected static function renderMachineCompat(array $d, string $baseUrl): string
    {
        $rows = (array) ($d['rows'] ?? []);
        if (!$rows) {
            return '';
        }
        return static::tableHtml('machine-compat', (string) ($d['title'] ?? '机台兼容'), $rows, ['machine' => '机型', 'needle' => '针数范围', 'note' => '说明'], $baseUrl);
    }

    protected static function tableHtml(string $cls, string $title, array $rows, array $heads, string $baseUrl): string
    {
        $html = '<div class="blk blk-' . $cls . '" style="margin:0 0 16px">';
        if (trim($title) !== '') {
            $html .= '<div style="font-size:13px;font-weight:600;color:#1f2329;margin-bottom:6px">' . static::e($title) . '</div>';
        }
        $html .= '<table style="width:100%;border-collapse:collapse;font-size:13px">';
        $html .= '<thead><tr>';
        foreach ($heads as $h) {
            $html .= '<th style="text-align:left;padding:7px 10px;background:#f5f7fa;border:1px solid #e4e7ed;color:#5a6472;font-weight:600">' . static::e($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach (array_keys($heads) as $k) {
                $html .= '<td style="padding:7px 10px;border:1px solid #e4e7ed;color:#303133">' . static::e($row[$k] ?? '') . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }

    protected static function renderDownloadCard(array $d, string $baseUrl): string
    {
        $title = trim((string) ($d['title'] ?? ''));
        $desc = trim((string) ($d['desc'] ?? ''));
        $cta = trim((string) ($d['cta'] ?? ''));
        $url = static::url((string) ($d['url'] ?? ''), $baseUrl);
        if ($title === '' && $desc === '') {
            return '';
        }
        $html = '<div class="blk blk-download" style="border:1px solid #dbe7f5;background:#f4f9ff;border-radius:8px;padding:14px 16px;margin:0 0 16px">';
        if ($title !== '') {
            $html .= '<div style="font-size:15px;font-weight:600;color:#1f3b57;margin-bottom:4px">' . static::e($title) . '</div>';
        }
        if ($desc !== '') {
            $html .= '<div style="font-size:13px;color:#5a6472;line-height:1.7">' . nl2br(static::e($desc)) . '</div>';
        }
        if ($cta !== '' && $url !== '') {
            $html .= '<div style="margin-top:10px"><a href="' . static::e($url) . '" style="display:inline-block;padding:7px 16px;background:#2b6cb0;color:#fff;border-radius:4px;font-size:13px;text-decoration:none">' . static::e($cta) . '</a></div>';
        }
        return $html . '</div>';
    }
}
