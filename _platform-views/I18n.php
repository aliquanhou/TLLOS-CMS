<?php

namespace Tllos;

/**
 * 平台控制台多语言渲染层
 *
 * 只处理界面文字：文本节点与 placeholder/title/alt 属性；数据（租户名、域名、路径、账号）原样保留。
 * 语言为中文时 render() 直接返回原 HTML，零介入。
 *
 * 词条来源是语言包模块的编译产物 dist/{locale}/console.json：
 * 以后要加一种语言，只需译好 PO、编译，这里自动出现该语言的入口，不用改代码。
 */
class I18n
{
    /** 语言代码 => 显示名（控制台切换器用） */
    private const LANG_NAMES = [
        'zh' => '中文',
        'en' => 'English',
        'ja' => '日本語',
        'ko' => '한국어',
        'fr' => 'Français',
        'de' => 'Deutsch',
        'es' => 'Español',
        'pt' => 'Português',
        'ru' => 'Русский',
        'ar' => 'العربية',
        'it' => 'Italiano',
        'nl' => 'Nederlands',
        'th' => 'ไทย',
        'vi' => 'Tiếng Việt',
        'id' => 'Bahasa Indonesia',
        'tr' => 'Türkçe',
        'pl' => 'Polski',
        'hi' => 'हिन्दी',
        'fa' => 'فارسی',
        'he' => 'עברית',
    ];

    /** 带数字的动态串：英文 */
    private const RULES_EN = [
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

    /** 带数字的动态串：日语 */
    private const RULES_JA = [
        ['/^(\d+) 分钟前$/u', '$1 分前'],
        ['/^(\d+) 小时前$/u', '$1 時間前'],
        ['/^(\d+) 天前$/u', '$1 日前'],
        ['/^✓ 自检通过：HTTP (\d+) \/ (\d+)ms$/u', '✓ セルフチェック合格：HTTP $1 / $2ms'],
        ['/^! 自检未通过：HTTP (\d+).*$/u', '! セルフチェック不合格：HTTP $1'],
        ['/^安装失败（退出码 (\d+)）：/u', 'インストール失敗（終了コード $1）：'],
        ['/^(.+) 失败（退出码 (\d+)）：/u', '$1 失敗（終了コード $2）：'],
        ['/^(\d+) 个站点$/u', '$1 サイト'],
        ['/^(\d+) 个域名$/u', '$1 ドメイン'],
        ['/^(\d+) GB 空间$/u', '$1 GB'],
        ['/^上次备份\s*(.+?)（(.+?)）(.*)$/u', '前回のバックアップ $1（$2）$3'],
    ];

    private static ?array $dict = null;
    private static ?array $prefixKeys = null;
    private static ?string $locale = null;

    /** dist 里已编译的语言 + 中文原文；切换器直接用它渲染 */
    public static function available(): array
    {
        $out = ['zh' => self::LANG_NAMES['zh']];
        $base = dirname(__DIR__, 2) . '/core/app/Modules/LanguagePack/dist';
        foreach (glob($base . '/*/console.json') ?: [] as $file) {
            $loc = basename(dirname($file));
            if ($loc === 'zh_CN' || $loc === 'zh') {
                continue;
            }
            $out[$loc] = self::LANG_NAMES[$loc] ?? strtoupper($loc);
        }
        return $out;
    }

    public static function isSupported(string $locale): bool
    {
        return array_key_exists($locale, self::available());
    }

    public static function locale(): string
    {
        if (self::$locale !== null) {
            return self::$locale;
        }
        $l = (string) ($_COOKIE['tllos_platform_lang'] ?? '');
        self::$locale = self::isSupported($l) ? $l : 'zh';
        return self::$locale;
    }

    private static function rules(): array
    {
        return match (self::locale()) {
            'ja' => self::RULES_JA,
            'en' => self::RULES_EN,
            default => [],
        };
    }

    /**
     * 词条：语言包模块编译产物 dist/{locale}/console.json。
     * 英文再合并内置 PHP 词典兜底；其它语种缺条目时用英文补，宁可英文也不留中文。
     * 以后加词、改词只改 PO 再编译，不用动这个文件。
     */
    private static function dict(): array
    {
        if (self::$dict === null) {
            $loc = self::locale();
            $base = dirname(__DIR__, 2) . '/core/app/Modules/LanguagePack/dist';
            $read = static function (string $file): array {
                if (!is_file($file)) {
                    return [];
                }
                $d = json_decode((string) file_get_contents($file), true);
                return is_array($d) ? $d : [];
            };
            if ($loc === 'zh') {
                self::$dict = [];
            } elseif ($loc === 'en') {
                self::$dict = array_merge(require __DIR__ . '/i18n-dict.php', $read($base . '/en/console.json'));
            } else {
                self::$dict = array_merge(
                    require __DIR__ . '/i18n-dict.php',
                    $read($base . '/en/console.json'),
                    $read($base . '/' . $loc . '/console.json')
                );
            }
        }
        return self::$dict;
    }

    /** 供控制器直接使用（flash 文本等已经进 HTML，这里主要给 exit 文本用） */
    public static function t(string $s): string
    {
        return self::locale() === 'zh' ? $s : self::text($s);
    }

    private static function hasCjk(string $s): bool
    {
        return (bool) preg_match('/[\x{4e00}-\x{9fa5}]/u', $s);
    }

    /** 单段翻译：整串词典 → 前缀词 → 数字规则；译不出返回 null */
    private static function core(string $t): ?string
    {
        if ($t === '' || !self::hasCjk($t)) {
            return null;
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

        foreach (self::rules() as [$re, $rep]) {
            if (preg_match($re, $t)) {
                return preg_replace($re, $rep, $t);
            }
        }

        return null;
    }

    /**
     * 翻译一段纯文本；译不出就原样返回，绝不产生半中半外。
     *
     * 判据是「有没有命中词条」，不是「译文里还有没有汉字」——
     * 日语译文本身就全是汉字（本日・件・注文），拿汉字判断会把译好的结果丢掉。
     */
    public static function text(string $s): string
    {
        if (self::locale() === 'zh') {
            return $s;
        }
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

        $hit = self::core($t);
        if ($hit !== null) {
            return $lead . $hit . $trail;
        }

        // 分句兜底：按中文句末标点切段，每段都命中才拼起来
        if (preg_match('/[。！？]/u', $t)) {
            $parts = preg_split('/(?<=[。！？])/u', $t);
            $out = '';
            $ok = true;
            foreach ($parts as $p) {
                if (trim($p) === '') {
                    continue;
                }
                $q = self::core(trim($p));
                if ($q === null) {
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
        $loc = $locale ?? self::locale();
        if ($loc === 'zh') {
            return $html;
        }
        if ($locale !== null && $locale !== self::locale()) {
            // 显式指定语言时先切语言，避免词典与渲染语言不一致
            self::$locale = $locale;
            self::$dict = null;
            self::$prefixKeys = null;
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
