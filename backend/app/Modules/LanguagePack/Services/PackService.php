<?php

namespace App\Modules\LanguagePack\Services;

/**
 * 语言包服务：PO 是唯一可编辑源，编译产物 JSON 供各端运行时取用。
 *
 * 目录约定（模块内自包含，换语言只加目录）：
 *   po/{locale}/{domain}.po    ← 译者编辑（Poedit / Crowdin / DeepL 都能吃）
 *   dist/{locale}/{domain}.json ← 编译产物，接口直接吐
 *
 * 域：
 *   admin    租户后台（msgid = 中文原文）
 *   site     商城前台（msgid = 语义 key，如 nav.library）
 *   console  平台控制台（msgid = 中文原文）
 *   content  内容实体翻译（预留：文章/页面/分类的字段级译文）
 *
 * 为什么不用原生 gettext(_())：setlocale 是进程级全局状态，PHP-FPM 一个进程池
 * 同时服务多个租户、多语言请求时会互相覆盖。所以只借 PO 作为编辑格式，
 * 运行时读 JSON，安全且可缓存。
 */
class PackService
{
    protected const DOMAINS = ['admin', 'site', 'console', 'content'];

    public function basePath(): string
    {
        return dirname(__DIR__);
    }

    public function poPath(string $locale, string $domain): string
    {
        return $this->basePath() . "/po/{$locale}/{$domain}.po";
    }

    public function distPath(string $locale, string $domain): string
    {
        return $this->basePath() . "/dist/{$locale}/{$domain}.json";
    }

    /** 语言包目录清单：语言 => 各域条数 */
    public function catalog(): array
    {
        $out = [];

        foreach (glob($this->basePath() . '/po/*', GLOB_ONLYDIR) as $dir) {
            $locale = basename($dir);
            $domains = [];

            foreach (self::DOMAINS as $domain) {
                $po = $this->poPath($locale, $domain);
                if (! is_file($po)) {
                    continue;
                }

                $json = $this->distPath($locale, $domain);
                $domains[$domain] = [
                    'entries'  => count($this->parsePo((string) file_get_contents($po))),
                    'compiled' => is_file($json),
                    'built_at' => is_file($json) ? date('Y-m-d H:i:s', (int) filemtime($json)) : null,
                ];
            }

            $out[$locale] = $domains;
        }

        ksort($out);

        return $out;
    }

    /**
     * 取某语言某域的词典。
     * 优先读编译产物；没有就即时编译一次并落盘（首次访问不留空窗）。
     */
    public function dictionary(string $locale, string $domain): array
    {
        $json = $this->distPath($locale, $domain);

        if (is_file($json)) {
            $decoded = json_decode((string) file_get_contents($json), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $this->compile($locale, $domain);
    }

    /** 编译单个语言 + 域，返回词典数组 */
    public function compile(string $locale, string $domain): array
    {
        $po = $this->poPath($locale, $domain);
        if (! is_file($po)) {
            return [];
        }

        $messages = $this->parsePo((string) file_get_contents($po));

        $target = $this->distPath($locale, $domain);
        if (! is_dir(dirname($target))) {
            @mkdir(dirname($target), 0755, true);
        }

        file_put_contents($target, json_encode($messages, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $messages;
    }

    /**
     * 翻译覆盖率：以 zh_CN 为基准（msgid 就是源文），算每种语言每个域翻了多少。
     *
     * 返回：locale => domain => [base, translated, percent, missing(前 200 条)]
     * 覆盖率是给后台看板和 i18n:check 门禁用的：新加界面上线时，
     * 这里掉百分比就说明有人写了新词没补译文。
     */
    public function coverage(string $baseLocale = 'zh_CN', int $missingLimit = 200): array
    {
        $out = [];

        $locales = [];
        foreach (glob($this->basePath() . '/po/*', GLOB_ONLYDIR) as $dir) {
            $locales[] = basename($dir);
        }
        sort($locales);

        foreach ($locales as $locale) {
            foreach (self::DOMAINS as $domain) {
                $basePo = $this->poPath($baseLocale, $domain);
                if (! is_file($basePo)) {
                    continue;
                }

                $base = $this->dictionary($baseLocale, $domain);
                $target = $this->dictionary($locale, $domain);

                $missing = [];
                $translated = 0;
                foreach ($base as $msgid => $source) {
                    $val = $target[$msgid] ?? null;
                    if ($val !== null && trim((string) $val) !== '') {
                        $translated++;
                    } elseif (count($missing) < $missingLimit) {
                        $missing[] = $msgid;
                    }
                }

                $total = count($base);
                $out[$locale][$domain] = [
                    'base' => $total,
                    'translated' => $translated,
                    'percent' => $total > 0 ? round($translated / $total * 100, 1) : 0.0,
                    'missing' => $missing,
                ];
            }

            if (isset($out[$locale])) {
                $baseSum = array_sum(array_column($out[$locale], 'base'));
                $doneSum = array_sum(array_column($out[$locale], 'translated'));
                $out[$locale]['_total'] = [
                    'base' => $baseSum,
                    'translated' => $doneSum,
                    'percent' => $baseSum > 0 ? round($doneSum / $baseSum * 100, 1) : 0.0,
                ];
            }
        }

        return $out;
    }

    /** 某语言某域缺失的词条（全量，不截断；给翻译外包用） */
    public function missing(string $locale, string $domain, string $baseLocale = 'zh_CN'): array
    {
        $base = $this->dictionary($baseLocale, $domain);
        $target = $this->dictionary($locale, $domain);

        $out = [];
        foreach ($base as $msgid => $source) {
            $val = $target[$msgid] ?? null;
            if ($val === null || trim((string) $val) === '') {
                $out[$msgid] = (string) $source;
            }
        }

        return $out;
    }

    /** 新建一种语言的语言包目录（拷贝基准语言作骨架，翻译只需填 msgstr） */
    public function scaffold(string $locale, string $baseLocale = 'zh_CN'): array
    {
        $created = [];
        if ($locale === $baseLocale) {
            return $created;
        }

        foreach (self::DOMAINS as $domain) {
            $target = $this->poPath($locale, $domain);
            if (is_file($target)) {
                continue;
            }

            $base = $this->poPath($baseLocale, $domain);
            if (! is_file($base)) {
                continue;
            }

            if (! is_dir(dirname($target))) {
                @mkdir(dirname($target), 0755, true);
            }

            // msgstr 留空 = 待翻译，覆盖率会把它算成 0%
            $content = (string) file_get_contents($base);
            $content = preg_replace('/^msgstr ".*"$/m', 'msgstr ""', $content);
            file_put_contents($target, $content);
            $created[] = $domain;
        }

        return $created;
    }

    /** 编译全部语言与域，返回汇总 */
    public function compileAll(): array
    {
        $report = [];

        foreach (glob($this->basePath() . '/po/*', GLOB_ONLYDIR) as $dir) {
            $locale = basename($dir);
            foreach (self::DOMAINS as $domain) {
                if (! is_file($this->poPath($locale, $domain))) {
                    continue;
                }
                $report[$locale][$domain] = count($this->compile($locale, $domain));
            }
        }

        return $report;
    }

    /**
     * 极简 PO 解析：只认 msgid / msgstr（含多行续接与转义）。
     * 词条里的注释、msgctxt、复数形式忽略——语言包不靠它们。
     */
    public function parsePo(string $content): array
    {
        $out = [];
        $msgid = null;
        $msgstr = null;
        $bucket = null;

        $flush = function () use (&$out, &$msgid, &$msgstr) {
            // 空 msgstr 表示「待翻译」，不写进词典：
            // 让缺词在运行时表现为「没有这个 key」，各端才会回落到上一级语言，
            // 而不是把界面覆盖成空白。
            if ($msgid !== null && $msgstr !== null && $msgid !== '' && trim($msgstr) !== '') {
                $out[$msgid] = $msgstr;
            }
            $msgid = null;
            $msgstr = null;
        };

        foreach (preg_split("/\r\n|\n|\r/", $content) as $line) {
            $line = trim($line);

            if ($line === '') {
                $flush();
                $bucket = null;
                continue;
            }

            if (str_starts_with($line, '#')) {
                continue;
            }

            if (preg_match('/^msgid\s+"(.*)"$/u', $line, $m)) {
                // 新的 msgid 出现，说明上一条结束
                if ($msgid !== null && $msgstr !== null) {
                    $flush();
                }
                $msgid = $this->unescape($m[1]);
                $bucket = 'id';
                continue;
            }

            if (preg_match('/^msgstr\s+"(.*)"$/u', $line, $m)) {
                $msgstr = $this->unescape($m[1]);
                $bucket = 'str';
                continue;
            }

            if (preg_match('/^"(.*)"$/u', $line, $m)) {
                $piece = $this->unescape($m[1]);
                if ($bucket === 'id') {
                    $msgid = (string) $msgid . $piece;
                } elseif ($bucket === 'str') {
                    $msgstr = (string) $msgstr . $piece;
                }
            }
        }

        $flush();

        // 头部空 msgid 是元信息，不算词条
        unset($out['']);

        return $out;
    }

    protected function unescape(string $s): string
    {
        return str_replace(['\\n', '\\"', '\\\\', '\\t'], ["\n", '"', '\\', "\t"], $s);
    }
}
