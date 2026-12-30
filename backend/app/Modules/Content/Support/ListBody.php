<?php

namespace App\Modules\Content\Support;

/**
 * 花型列表页（/shop、/shop/patterns）的正文渲染。
 *
 * 为什么要这个类：列表页此前只注入 24 条纯文本 <a>，原始 HTML 里 0 张图。
 * 图片搜索是花型生意的第一入口，列表页又是全站入口，这里必须真的出现 <img>。
 *
 * 约定：
 *   - 只渲染调用方查好的数据，不做数据库访问，便于离线单测；
 *   - 图片走 loading="lazy"：列表一次性 24 张，别和详情页抢首屏带宽；
 *   - 图不存在时不留空 <img>（避免把 404 图喂给搜索引擎），改留占位块；
 *   - alt 复用 PatternBody::alt，与详情页保持同一套描述口径。
 */
final class ListBody
{
    /**
     * @param array<int,array{id:int,name:string,img:string,w:?int,h:?int,colors:?int}> $items
     * @param int   $total 在售花型总数（用于标题与首段，不用于本页条数）
     * @param bool  $en
     * @param string $toolUrl 手机版 CAD 入口
     */
    public static function render(array $items, int $total, bool $en = false, string $toolUrl = ''): string
    {
        $libUrl = $en ? '/en/shop' : '/shop';

        // 先剔掉坏卡片（id<=0 或没名字），H2 报的数字必须与真实渲染出来的卡片数一致
        $valid = [];
        foreach ($items as $it) {
            if ((int) ($it['id'] ?? 0) > 0 && trim((string) ($it['name'] ?? '')) !== '') {
                $valid[] = $it;
            }
        }

        $out = '<div style="font:15px/1.7 -apple-system,system-ui,sans-serif;max-width:960px;margin:0 auto;padding:28px 20px;color:#1b1b1b">';

        $out .= '<nav aria-label="breadcrumb" style="margin:0 0 14px;font-size:13px;color:#8a8a8a">'
            . '<a href="' . self::esc($en ? '/en' : '/') . '" style="color:#8a8a8a;text-decoration:none">'
            . self::esc($en ? 'Home' : '首页') . '</a>'
            . '<span style="margin:0 6px;opacity:.5">&rsaquo;</span>'
            . '<span>' . self::esc($en ? 'Pattern Library' : '花型库') . '</span>'
            . '</nav>';

        $out .= '<h1 style="font-size:22px;margin:0 0 10px">' . self::esc($en ? 'Pattern Library' : '花型库') . '</h1>';

        $lead = $en
            ? $total . ' jacquard BMP patterns on sale. 8-bit indexed BMP, 1 px = 1 needle, '
                . 'instant download after payment, ready to import into knit CAD.'
            : $total . ' 款在售针织提花 BMP 花型，8bit 索引格式，1 像素 = 1 针，付款即下载，可直接导入 CAD 分解。';
        $out .= '<p style="margin:0 0 18px">' . self::esc($lead) . '</p>';

        if ($valid) {
            $out .= '<h2 style="font-size:17px;margin:0 0 10px">'
                . self::esc($en
                    ? ('Latest ' . count($valid) . ' patterns')
                    : ('最新上传 ' . count($valid) . ' 款'))
                . '</h2>';

            $out .= '<ul style="list-style:none;margin:0 0 18px;padding:0;display:grid;'
                . 'grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:14px">';

            foreach ($valid as $it) {
                $id   = (int) ($it['id'] ?? 0);
                $name = trim((string) ($it['name'] ?? ''));
                if ($id <= 0 || $name === '') {
                    continue;
                }
                $img    = trim((string) ($it['img'] ?? ''));
                $w      = isset($it['w']) && (int) $it['w'] > 0 ? (int) $it['w'] : null;
                $h      = isset($it['h']) && (int) $it['h'] > 0 ? (int) $it['h'] : null;
                $colors = isset($it['colors']) && (int) $it['colors'] > 0 ? (int) $it['colors'] : null;

                $href = ($en ? '/en' : '') . '/shop/pattern/' . $id;
                $alt  = PatternBody::alt($name, $w, $h, $colors, $en);

                $out .= '<li style="margin:0"><a href="' . self::esc($href) . '" style="display:block;'
                    . 'color:#1b1b1b;text-decoration:none">';

                if ($img !== '') {
                    $out .= '<img src="' . self::esc($img) . '" alt="' . self::esc($alt) . '" loading="lazy"'
                        . ' decoding="async" width="150" height="150"'
                        . ' style="width:100%;height:auto;aspect-ratio:1;object-fit:contain;'
                        . 'image-rendering:pixelated;border:1px solid #e6e6e6;border-radius:4px;background:#fff">';
                } else {
                    // 没有图就给个占位，不要输出空 src
                    $out .= '<span style="display:block;aspect-ratio:1;border:1px solid #eee;border-radius:4px;'
                        . 'background:#fafafa"></span>';
                }

                $out .= '<span style="display:block;margin-top:6px;font-size:13px;line-height:1.35">'
                    . self::esc($name) . '</span>';
                $out .= '</a></li>';
            }

            $out .= '</ul>';
        }

        $out .= '<p style="margin:0 0 6px"><a href="' . self::esc($libUrl) . '" style="color:#0b6b33">'
            . self::esc($en ? 'Browse all patterns' : '浏览全部花型') . '</a></p>';

        if ($toolUrl !== '') {
            $out .= '<h2 style="font-size:17px;margin:18px 0 8px">'
                . self::esc($en ? 'Turn your own image into a machine file' : '把自己的图变成上机文件')
                . '</h2>';
            $out .= '<p style="margin:0"><a href="' . self::esc($toolUrl) . '" style="color:#0b6b33">'
                . self::esc($en
                    ? 'Open the mobile jacquard CAD: import BMP, decompose by feeder, export .wac'
                    : '打开手机版提花 CAD：导入 BMP、按路分解、导出 .wac 上机文件')
                . '</a></p>';
        }

        $out .= '</div>';

        return $out;
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
