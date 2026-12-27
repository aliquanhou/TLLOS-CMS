<?php

namespace App\Core\I18n;

use Illuminate\Support\Facades\Route;

/**
 * 站点语言管理（多语言地基 G-I18N）
 *
 * 三层概念，不要混：
 *   1) supported  —— 代码认识哪些语言（config/i18n.php），决定路由注册；
 *   2) enabled    —— 本站点启用了哪些语言（settings: i18n.enabled_locales），决定能不能访问；
 *   3) default    —— 本站点默认语言（settings: i18n.default_locale），无前缀 URL 走它。
 *
 * URL 策略：默认语言无前缀（/articles），其它语言带短码前缀（/en/articles）。
 * 这样老站的所有旧链接、外部反链、sitemap 全部不用改，英文站又能被独立收录。
 */
class LocaleManager
{
    protected ?array $supported = null;

    protected ?array $enabled = null;

    /** 代码认识的全部语言：locale => 元信息 */
    public function supported(): array
    {
        return $this->supported ??= (array) config('i18n.supported', []);
    }

    public function fallback(): string
    {
        return (string) config('i18n.fallback', 'zh_CN');
    }

    /**
     * 本站启用语言（按后台设定顺序）。
     * settings 里没配、或配的值一个都不认识时，回落到「只有默认语言」，站点照常可用。
     */
    public function enabled(): array
    {
        if ($this->enabled !== null) {
            return $this->enabled;
        }

        $raw = setting('i18n.enabled_locales');
        $list = [];

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $list = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode(',', $raw)));
        } elseif (is_array($raw)) {
            $list = $raw;
        }

        $out = [];
        foreach ($list as $item) {
            $item = (string) $item;
            // 允许填 locale（zh_CN）或短码（zh），统一收成 locale
            $locale = $this->localeOf($item) ?? (isset($this->supported()[$item]) ? $item : null);
            if ($locale !== null && !in_array($locale, $out, true)) {
                $out[] = $locale;
            }
        }

        if ($out === []) {
            $out = [$this->defaultLocale()];
        }

        return $this->enabled = $out;
    }

    /** 本站默认语言（无前缀 URL 的语言） */
    public function defaultLocale(): string
    {
        $conf = (string) (setting('i18n.default_locale') ?: '');

        if ($conf !== '' && isset($this->supported()[$conf])) {
            return $conf;
        }

        // 配置了但不认识：不静默跳到别的语言，直接按配置跑（翻译缺失时回落 fallback）
        if ($conf !== '') {
            return $conf;
        }

        foreach ($this->enabledRaw() as $locale) {
            return $locale;
        }

        return $this->fallback();
    }

    /** 只读一次原始配置，避免 defaultLocale 与 enabled 互相递归 */
    protected function enabledRaw(): array
    {
        $raw = setting('i18n.enabled_locales');
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded))) : [];
    }

    public function isEnabled(string $locale): bool
    {
        return in_array($locale, $this->enabled(), true);
    }

    /** URL 段（zh）→ app locale（zh_CN）；不认识返回 null */
    public function localeOf(string $code): ?string
    {
        $code = strtolower(trim($code));
        if ($code === '') {
            return null;
        }

        foreach ($this->supported() as $locale => $meta) {
            if (strtolower((string) ($meta['code'] ?? '')) === $code) {
                return $locale;
            }
        }

        // 容忍直接写 locale（zh_CN / en_US）
        foreach ($this->supported() as $locale => $meta) {
            if (strtolower($locale) === $code) {
                return $locale;
            }
        }

        return null;
    }

    /** app locale（zh_CN）→ URL 段（zh） */
    public function codeOf(string $locale): string
    {
        return (string) ($this->supported()[$locale]['code'] ?? strtolower($locale));
    }

    /** 已启用语言的 URL 段清单（路由注册、语言切换器用） */
    public function enabledCodes(): array
    {
        $out = [];
        foreach ($this->enabled() as $locale) {
            $out[$locale] = $this->codeOf($locale);
        }

        return $out;
    }

    /** 全部 supported 的 URL 段（路由注册用：路由不依赖站点配置，避免安装期读库） */
    public function allCodes(): array
    {
        $out = [];
        foreach ($this->supported() as $locale => $meta) {
            $out[] = (string) ($meta['code'] ?? '');
        }

        return array_values(array_filter($out));
    }

    /**
     * 给定路径生成某语言的 URL。
     * 默认语言不加前缀；其它语言加 /{code}。$path 以 / 开头或为空。
     */
    public function url(string $path = '/', ?string $locale = null): string
    {
        $locale = $locale ?: app()->getLocale();
        $path = '/' . ltrim($path, '/');
        $path = $path === '/' ? '' : $path;

        if ($locale === $this->defaultLocale()) {
            return url($path === '' ? '/' : $path);
        }

        return url('/' . $this->codeOf($locale) . $path);
    }

    /** 语言切换器数据：每个启用语言的名称与当前页对应 URL */
    public function switcher(?string $currentPath = null): array
    {
        $path = $currentPath ?? request()->path();
        // 去掉已有的语言前缀，避免 /en/articles 再拼成 /en/en/articles
        foreach ($this->allCodes() as $code) {
            if ($path === $code) {
                $path = '/';
                break;
            }
            if (str_starts_with($path, $code . '/')) {
                $path = substr($path, strlen($code));
                break;
            }
        }
        $path = '/' . ltrim($path, '/');

        $out = [];
        foreach ($this->enabled() as $locale) {
            $meta = $this->supported()[$locale] ?? [];
            $out[] = [
                'locale'   => $locale,
                'code'     => $this->codeOf($locale),
                'name'     => (string) ($meta['native'] ?? $meta['name'] ?? $locale),
                'url'      => $this->url($path, $locale),
                'current'  => $locale === app()->getLocale(),
            ];
        }

        return $out;
    }

    /** 当前是否处于默认语言的「无前缀」形态（决定要不要给页面加 lang 前缀链接） */
    public function isDefaultRequest(): bool
    {
        // 按「当前生效语言」判断，不看路由参数：
        // SetSiteLocale 解析完会把 {locale} 脚手架参数摘掉，路由上已经问不到了。
        return app()->getLocale() === $this->defaultLocale();
    }
}
