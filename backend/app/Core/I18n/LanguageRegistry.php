<?php

namespace App\Core\I18n;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 语言注册表（多语言地基 G-I18N-2）
 *
 * 一句话：站点支持哪些语言，是运营数据，不是代码常量。
 *
 * 读取顺序：
 *   1) languages 表（后台可管，可增删改，各租户独立）
 *   2) config/i18n.php 的 supported（表不存在 / 表为空 / 数据库故障时兜底）
 *
 * 这样三种场景都不会白屏：新装还没跑迁移、表被清空、数据库连接抖动。
 * 缓存放在应用容器单例里（一次请求只查一次），写操作后调 flush() 失效。
 */
class LanguageRegistry
{
    /** @var array<string,array>|null */
    protected ?array $all = null;

    /** 是否来自数据库（false 表示走的 config 兜底） */
    protected bool $fromDb = false;

    /** 全部语言：locale => [locale, code, name, native, direction, enabled, is_default, status, sort] */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        try {
            if (Schema::hasTable('languages')) {
                $rows = DB::table('languages')->orderBy('sort')->orderBy('id')->get();
                if ($rows->isNotEmpty()) {
                    $out = [];
                    foreach ($rows as $r) {
                        $out[(string) $r->locale] = [
                            'locale' => (string) $r->locale,
                            'code' => (string) $r->code,
                            'name' => (string) $r->name,
                            'native' => (string) $r->native,
                            'direction' => (string) ($r->direction ?: 'ltr'),
                            'enabled' => (bool) $r->enabled,
                            'is_default' => (bool) $r->is_default,
                            'status' => (string) $r->status,
                            'sort' => (int) $r->sort,
                        ];
                    }
                    $this->fromDb = true;

                    return $this->all = $out;
                }
            }
        } catch (Throwable $e) {
            // 安装期/迁移前/数据库异常：静默走 config 兜底，界面照常可用
        }

        $out = [];
        foreach ((array) config('i18n.supported', []) as $locale => $meta) {
            $out[$locale] = [
                'locale' => $locale,
                'code' => (string) ($meta['code'] ?? $locale),
                'name' => (string) ($meta['name'] ?? $locale),
                'native' => (string) ($meta['native'] ?? $locale),
                'direction' => (string) ($meta['dir'] ?? 'ltr'),
                'enabled' => true,
                'is_default' => $locale === config('i18n.fallback'),
                'status' => 'active',
                'sort' => 0,
            ];
        }
        $this->fromDb = false;

        return $this->all = $out;
    }

    public function usingDatabase(): bool
    {
        $this->all();

        return $this->fromDb;
    }

    /** 清缓存（后台改完语言立刻生效） */
    public function flush(): void
    {
        $this->all = null;
        $this->fromDb = false;

        if (function_exists('cache')) {
            try {
                cache()->forget('tllos.languages');
            } catch (Throwable $e) {
                // 缓存不可用不影响正确性
            }
        }
    }

    /** 启用的语言（按 sort）：locale => meta */
    public function enabled(): array
    {
        $out = [];
        foreach ($this->all() as $locale => $meta) {
            if ($meta['enabled']) {
                $out[$locale] = $meta;
            }
        }

        // 一个都没启用时至少保证默认语言能访问，站点不至于全站 404
        if ($out === []) {
            $fallback = (string) config('i18n.fallback', 'zh_CN');
            $out[$fallback] = $this->all()[$fallback] ?? [
                'locale' => $fallback,
                'code' => strtolower(substr($fallback, 0, 2)),
                'name' => $fallback,
                'native' => $fallback,
                'direction' => 'ltr',
                'enabled' => true,
                'is_default' => true,
                'status' => 'active',
                'sort' => 0,
            ];
        }

        return $out;
    }

    public function enabledLocales(): array
    {
        return array_keys($this->enabled());
    }

    public function defaultLocale(): string
    {
        foreach ($this->all() as $locale => $meta) {
            if ($meta['is_default'] && $meta['enabled']) {
                return $locale;
            }
        }

        // 默认语言被停用了：退到第一个启用的语言，而不是死守一个不可访问的 locale
        foreach ($this->enabled() as $locale => $meta) {
            return $locale;
        }

        return (string) config('i18n.fallback', 'zh_CN');
    }

    public function fallback(): string
    {
        return (string) config('i18n.fallback', 'zh_CN');
    }

    /**
     * 翻译回落链：目标语言 → 英语 → 站点兜底语言。
     * 全球市场里缺词时回落到英语，比回落到中文更有用。
     */
    public function fallbackChain(string $locale): array
    {
        $chain = [$locale];
        if ($locale !== 'en' && isset($this->all()['en'])) {
            $chain[] = 'en';
        }
        $base = $this->fallback();
        if (! in_array($base, $chain, true)) {
            $chain[] = $base;
        }

        return $chain;
    }

    public function codeOf(string $locale): string
    {
        return (string) ($this->all()[$locale]['code'] ?? strtolower(str_replace('_', '-', $locale)));
    }

    public function localeOf(string $code): ?string
    {
        $code = strtolower(trim($code));
        if ($code === '') {
            return null;
        }

        foreach ($this->all() as $locale => $meta) {
            if (strtolower($meta['code']) === $code) {
                return $locale;
            }
        }

        foreach ($this->all() as $locale => $meta) {
            if (strtolower($locale) === $code) {
                return $locale;
            }
        }

        return null;
    }

    /** 语言切换器数据：启用语言的本地名、方向、当前页对应 URL */
    public function switcher(callable $urlBuilder, string $currentLocale): array
    {
        $out = [];
        foreach ($this->enabled() as $locale => $meta) {
            $out[] = [
                'locale' => $locale,
                'code' => $meta['code'],
                'name' => $meta['native'] ?: $meta['name'],
                'direction' => $meta['direction'],
                'url' => $urlBuilder($locale),
                'current' => $locale === $currentLocale,
            ];
        }

        return $out;
    }
}
