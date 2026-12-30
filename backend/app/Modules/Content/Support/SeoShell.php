<?php

namespace App\Modules\Content\Support;

/**
 * SEO 壳注入（对应台账 W-016 / W-017 / W-018 / W-019 / W-020 / W-023）
 *
 * 商城是纯前端 SPA，public/shop/index.html 里只有一个空的 <div id="app">。
 * 不跑 JS 的抓取方（搜索引擎、微信、QQ、任何第三方系统）拿到的是 25 字节空壳，
 * 页面在世界上等于不存在——sitemap 修好了也没用，爬进去还是空页。
 *
 * 这里不引入 SSR（构建链零改动），只在服务端把壳填成一张能读的页面：
 *   1. title / description / og:* / twitter:* / canonical / robots 换成这一页的真实值
 *   2. 注入 Product 结构化数据（ld+json）
 *   3. 在 #app 里放一份静态正文——Vue 挂载时清空它，用户看不到，爬虫读得到
 *
 * 原则：只做「同一份数据的另一种呈现」，不编造任何字段；查不到就返回 null，
 * 由调用方给 404 + noindex，绝不让不存在的商品以 200 出现在索引里。
 */
class SeoShell
{
    /**
     * @param string $html 原始 index.html
     * @param array{
     *   title:string, description:string, canonical:string, image:string,
     *   robots?:string, ogType?:string, locale?:string, siteName?:string,
     *   bodyHtml?:string, jsonLd?:array, lang?:string
     * } $seo
     */
    public static function render(string $html, array $seo): string
    {
        // 文档语言：英文页要如实标 en，否则浏览器/朗读器/翻译插件都按中文处理
        if (!empty($seo['lang'])) {
            $lang = preg_replace('~[^A-Za-z\-]~', '', (string) $seo['lang']);
            if ($lang !== '') {
                if (preg_match('~<html[^>]*\blang="[^"]*"~i', $html)) {
                    $html = preg_replace('~<html([^>]*?)\blang="[^"]*"~i', '<html$1lang="' . $lang . '"', $html, 1);
                } else {
                    $html = preg_replace('~<html\b~i', '<html lang="' . $lang . '"', $html, 1);
                }
            }
        }

        $title = self::e($seo['title'] ?? '');
        $newTitle = '<title>' . $title . '</title>';
        if (preg_match('~<title>.*?</title>~is', $html)) {
            $html = preg_replace('~<title>.*?</title>~is', $newTitle, $html, 1);
        } else {
            $html = str_replace('</head>', '  ' . $newTitle . "\n</head>", $html);
        }

        $metas = [
            'name' => [
                'description' => (string) ($seo['description'] ?? ''),
                'robots' => (string) ($seo['robots'] ?? 'index, follow'),
                'twitter:card' => 'summary_large_image',
                'twitter:title' => (string) ($seo['title'] ?? ''),
                'twitter:description' => (string) ($seo['description'] ?? ''),
                'twitter:url' => (string) ($seo['canonical'] ?? ''),
                'twitter:image' => (string) ($seo['image'] ?? ''),
            ],
            'property' => [
                'og:type' => (string) ($seo['ogType'] ?? 'website'),
                'og:title' => (string) ($seo['title'] ?? ''),
                'og:description' => (string) ($seo['description'] ?? ''),
                'og:url' => (string) ($seo['canonical'] ?? ''),
                'og:image' => (string) ($seo['image'] ?? ''),
                'og:site_name' => (string) ($seo['siteName'] ?? 'TLLOS 花型库'),
                'og:locale' => (string) ($seo['locale'] ?? 'zh_CN'),
            ],
        ];

        foreach ($metas as $attr => $pairs) {
            foreach ($pairs as $key => $val) {
                $html = self::setMeta($html, $attr, $key, $val);
            }
        }

        // keywords 只有在显式给了才改写：中文页保留站内原有中文关键词，英文页换成英文词
        if (!empty($seo['keywords'])) {
            $html = self::setMeta($html, 'name', 'keywords', (string) $seo['keywords']);
        }

        $html = self::setCanonical($html, (string) ($seo['canonical'] ?? ''));

        // 语言互标：同一件花型的中英文地址互为 alternate（W-015）
        if (!empty($seo['alternates']) && is_array($seo['alternates'])) {
            $tags = '';
            foreach ($seo['alternates'] as $hreflang => $href) {
                if ($href === '') {
                    continue;
                }
                $tags .= '  <link rel="alternate" hreflang="' . self::e((string) $hreflang)
                    . '" href="' . self::e((string) $href) . "\">\n";
            }
            if ($tags !== '') {
                // 先清掉模板里可能已有的 alternate，避免重复标注
                $html = preg_replace('~\s*<link\s+rel="alternate"\s+hreflang="[^"]*"\s+href="[^"]*"\s*/?>~i', '', $html);
                $html = str_replace('</head>', $tags . '</head>', $html);
            }
        }

        // 结构化数据允许多块：一页可能同时是 Product + BreadcrumbList（W-024）。
        // 传单个关联数组按旧行为包一层；传列表就逐个输出，各自独立成 script。
        if (!empty($seo['jsonLd'])) {
            $blocks = array_is_list($seo['jsonLd']) ? $seo['jsonLd'] : [$seo['jsonLd']];
            $tags = '';
            foreach ($blocks as $block) {
                if (!is_array($block) || $block === []) {
                    continue;
                }
                $json = json_encode($block, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($json === false) {
                    continue;
                }
                $tags .= '  <script type="application/ld+json">' . $json . "</script>\n";
            }
            if ($tags !== '') {
                $html = str_replace('</head>', $tags . '</head>', $html);
            }
        }

        // 备案号：工信部要求已备案站点在页面上展示并链接到备案系统。
        // 放在 #app 内部——Vue 挂载会清空容器，用户最终看到的是前端页脚那一份；
        // 爬虫不跑 JS，读到的就是这一份。两边都不缺，也不会出现两个备案号。
        $body = (string) ($seo['bodyHtml'] ?? '') . self::beian();

        if (preg_match('~<div id="app">\s*</div>~is', $html)) {
            $html = preg_replace('~<div id="app">\s*</div>~is', '<div id="app">' . $body . '</div>', $html, 1);
        } elseif (str_contains($html, '<div id="app"></div>')) {
            // 兜底：把正文插在 #app 之外，仍然可读
            $html = str_replace('<div id="app"></div>', '<div id="app">' . $body . '</div>', $html);
        } elseif (str_contains($html, '</body>')) {
            // 再兜底：壳结构被改过时，至少保证备案块出现在文档里
            $html = str_replace('</body>', $body . "\n</body>", $html);
        }

        return $html;
    }

    /** 页脚声明片段：技术背书（Powered by TLL OS）+ 备案号，均可点击、颜色与正文一致不抢视觉 */
    private static function beian(): string
    {
        return '<p style="margin:24px 0;text-align:center;font-size:12px;color:#8a8a8a">'
            . 'Powered by <a href="https://tllos.com/" target="_blank" rel="noopener" '
            . 'style="color:#8a8a8a;text-decoration:none">TLL OS</a>'
            . '<span style="margin:0 8px;opacity:.5">&middot;</span>'
            . '<a href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener" '
            . 'style="color:#8a8a8a;text-decoration:none">鲁ICP备2025191415号-2</a></p>';
    }

    /** 改写一条 <meta>，没有就补进 </head> */
    private static function setMeta(string $html, string $attr, string $key, string $value): string
    {
        $tag = '<meta ' . $attr . '="' . $key . '" content="' . self::e($value) . '">';
        $pattern = '~<meta\s+' . $attr . '="' . preg_quote($key, '~') . '"\s+content="[^"]*"\s*/?>~i';

        if (preg_match($pattern, $html)) {
            return preg_replace($pattern, $tag, $html, 1);
        }

        return str_replace('</head>', '  ' . $tag . "\n</head>", $html);
    }

    /** 改写 canonical */
    private static function setCanonical(string $html, string $url): string
    {
        $tag = '<link rel="canonical" href="' . self::e($url) . '">';
        $pattern = '~<link\s+rel="canonical"\s+href="[^"]*"\s*/?>~i';

        if (preg_match($pattern, $html)) {
            return preg_replace($pattern, $tag, $html, 1);
        }

        return str_replace('</head>', '  ' . $tag . "\n</head>", $html);
    }

    private static function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
