<?php

namespace App\Core\I18n;

/**
 * 站点语言管理（多语言地基 G-I18N）
 *
 * 三层概念，不要混：
 *   1) supported  —— 注册表里认识哪些语言（languages 表，config 兜底）；
 *   2) enabled    —— 本站启用了哪些语言（同表的 enabled 位），决定能不能访问；
 *   3) default    —— 本站默认语言（同表的 is_default 位），无前缀 URL 走它。
 *
 * URL 策略：默认语言无前缀（/articles），其它语言带短码前缀（/en/articles）。
 * 这样老站的所有旧链接、外部反链、sitemap 全部不用改，外语站又能被独立收录。
 *
 * 语言清单已从 config 迁到 languages 表：加语言不再改代码，后台点一下就行。
 */
class LocaleManager
{
    public function __construct(protected LanguageRegistry $registry)
    {
    }

    public function registry(): LanguageRegistry
    {
        return $this->registry;
    }

    /** 注册表认识的全部语言：locale => 元信息（含未启用的） */
    public function supported(): array
    {
        return $this->registry->all();
    }

    public function fallback(): string
    {
        return $this->registry->fallback();
    }

    /** 本站启用语言，按后台排序 */
    public function enabled(): array
    {
        return array_keys($this->registry->enabled());
    }

    /** 本站默认语言（无前缀 URL 的语言） */
    public function defaultLocale(): string
    {
        return $this->registry->defaultLocale();
    }

    public function isEnabled(string $locale): bool
    {
        return in_array($locale, $this->enabled(), true);
    }

    /** URL 段（zh）→ app locale（zh_CN）；不认识返回 null */
    public function localeOf(string $code): ?string
    {
        return $this->registry->localeOf($code);
    }

    /** app locale（zh_CN）→ URL 段（zh） */
    public function codeOf(string $locale): string
    {
        return $this->registry->codeOf($locale);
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

    /**
     * 需要注册路由的语言段：启用语言 + 兜底语言。
     * 只注册启用的语言，避免 20 种 seed 语言全量撑大路由表；
     * 后台启停语言后会清一次路由缓存，所以这里读库是安全的。
     */
    public function allCodes(): array
    {
        $codes = array_values($this->enabledCodes());
        $fallbackCode = $this->codeOf($this->fallback());
        if (! in_array($fallbackCode, $codes, true)) {
            $codes[] = $fallbackCode;
        }

        return array_values(array_unique(array_filter($codes)));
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
        foreach ($this->registry->all() as $meta) {
            $code = (string) ($meta['code'] ?? '');
            if ($code === '') {
                continue;
            }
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

        return $this->registry->switcher(
            fn (string $locale) => $this->url($path, $locale),
            app()->getLocale()
        );
    }

    /** 当前是否处于默认语言的「无前缀」形态（决定要不要给页面加 lang 前缀链接） */
    public function isDefaultRequest(): bool
    {
        // 按「当前生效语言」判断，不看路由参数：
        // SetSiteLocale 解析完会把 {locale} 脚手架参数摘掉，路由上已经问不到了。
        return app()->getLocale() === $this->defaultLocale();
    }
}
