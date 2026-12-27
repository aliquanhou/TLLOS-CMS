<?php

namespace Tllos;

/**
 * 平台控制台双语渲染层
 *
 * 只处理界面文字：文本节点与 placeholder/title/alt 属性。
 * 数据（租户名、域名、路径、账号）原样保留。
 * 语言=中文时 render() 直接返回原 HTML，零介入。
 */
class I18n
{
    /** 带数字的动态串：正则 => 替换 */
    private static array $rules = [
        ['/^(\d+) 分钟前$/u', '$1 min ago'],
        ['/^(\d+) 小时前$/u', '$1 h ago'],
        ['/^(\d+) 天前$/u', '$1 days ago'],
        ['/^✓ 自检通过：HTTP (\d+) \/ (\d+)ms$/u', '✓ Self-check passed: HTTP $1 / $2ms'],
        ['/^! 自检未通过：HTTP (\d+).*$/u', '! Self-check failed: HTTP $1'],
        ['/^安装失败（退出码 (\d+)）：/u', 'Install failed (exit code $1): '],
        ['/^(.+) 失败（退出码 (\d+)）：/u', '$1 failed (exit code $2): '],
        ['/^(\d+) 个站点$/u', '$1 sites'],
        ['/^(\d+) 个域名$/u', '$1 domains'],
        ['/^(\d+) GB 空间$/u', '$1 GB storage'],
        ['/^上次备份\s*(.+?)（(.+?)）(.*)$/u', 'Last backup $1 ($2)$3'],
    ];

    private static ?array $dict = null;
    private static ?array $prefixKeys = null;

    public static function locale(): string
    {
        $l = $_COOKIE['tllos_platform_lang'] ?? '';
        return in_array($l, ['zh', 'en'], true) ? $l : 'zh';
    }

    /**
     * 词条来源：语言包模块编译产物优先，内置 PHP 词典兜底后合并。
     *
     * 平台控制台不属于任何租户，不能走租户 API，所以直接读 core 里语言包模块的 dist：
     *   _saas/core/app/Modules/LanguagePack/dist/en/console.json
     * 以后加词、改词只改 PO 再编译，不用动这个文件。
     */
    private static function dict(): array
    {
        if (self::$dict === null) {
            self::$dict = require __DIR__ . '/i18n-dict.php';

            $pack = dirname(__DIR__, 2) . '/core/app/Modules/LanguagePack/dist/en/console.json';
            if (is_file($pack)) {
                $extra = json_decode((string) file_get_contents($pack), true);
                if (is_array($extra)) {
                    self::$dict = array_merge(self::$dict, $extra);
                }
            }
        }
        return self::$dict;
    }

    /** 供控制器直接使用（flash 文本等已经进 HTML，这里主要给 exit 文本用） */
    public static function t(string $s): string
    {
        return self::locale() === 'en' ? self::text($s) : $s;
    }

    private static function hasCjk(string $s): bool
    {
        return (bool) preg_match('/[\x{4e00}-\x{9fa5}]/u', $s);
    }

    /** 单段翻译：整串词典 → 前缀词 → 数字规则；译不出返回原文 */
    private static function core(string $t): string
    {
        if ($t === '' || !self::hasCjk($t)) {
            return $t;
        }

        $d = self::dict();
        if (isset($d[$t])) {
            return $d[$t];
        }

        // 前缀词：'写入失败：/var/...' → 'Write failed: /var/...'
        if (self::$prefixKeys === null) {
            self::$prefixKeys = array_keys($d);
            usort(self::$prefixKeys, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        }
        foreach (self::$prefixKeys as $k) {
            if (mb_strlen($k) >= 2 && str_starts_with($t, $k) && mb_strlen($t) > mb_strlen($k)) {
                return $d[$k] . mb_substr($t, mb_strlen($k));
            }
        }

        foreach (self::$rules as [$re, $rep]) {
            if (preg_match($re, $t)) {
                return preg_replace($re, $rep, $t);
            }
        }

        return $t;
    }

    /** 翻译一段纯文本；译不出就原样返回，绝不产生半中半英 */
    public static function text(string $s): string
    {
        $lead = '';
        $trail = '';
        if (preg_match('/^(\s*)(.*?)(\s*)$/su', $s, $m)) {
            $lead = $m[1];
            $trail = $m[3];
            $t = $m[2];
        } else {
            $t = trim($s);
        }
        if ($t === '' || !self::hasCjk($t)) {
            return $s;
        }

        // 跨行/多空格的文本节点先归一，HTML 视觉不变，翻译才不会断
        $t = preg_replace('/\s+/u', ' ', $t);

        $r = self::core($t);
        if (!self::hasCjk($r)) {
            return $lead . $r . $trail;
        }

        // 分句兜底：按中文句末标点切段，每段都译净才拼成英文
        if (preg_match('/[。！？]/u', $t)) {
            $parts = preg_split('/(?<=[。！？])/u', $t);
            $out = '';
            $ok = true;
            foreach ($parts as $p) {
                if (trim($p) === '') {
                    continue;
                }
                $q = trim(self::core(trim($p)));
                if ($q === '' || self::hasCjk($q)) {
                    $ok = false;
                    break;
                }
                $out .= ($out === '' ? '' : ' ') . $q;
            }
            if ($ok && $out !== '') {
                return $lead . $out . $trail;
            }
        }

        return $s;
    }

    /** 整页翻译：脚本/样式块整体跳过，避免误改 JS 与 CSS */
    public static function render(string $html, ?string $locale = null): string
    {
        if (($locale ?? self::locale()) !== 'en') {
            return $html;
        }

        $blocks = [];
        $html = preg_replace_callback('#<(script|style)\b[^>]*>.*?</\1>#is', function ($m) use (&$blocks) {
            $key = "\x02B" . count($blocks) . "\x02";
            $blocks[$key] = $m[0];
            return $key;
        }, $html);

        $html = preg_replace_callback('#>([^<>]+)<#u', function ($m) {
            return '>' . self::text($m[1]) . '<';
        }, $html);

        $html = preg_replace_callback('#\b(placeholder|title|alt)="([^"]*)"#u', function ($m) {
            return $m[1] . '="' . self::text($m[2]) . '"';
        }, $html);

        if ($blocks) {
            $html = strtr($html, $blocks);
        }
        return $html;
    }
}
