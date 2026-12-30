<?php

namespace App\Modules\Seo\Support;

use App\Core\Setting\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 前台取值入口：把后台配置读出来，交给 SeoResolver 合并。
 *
 * 所有方法都「失败即降级」：表没建、迁移没跑、DB 抖动，都返回原值/空值，
 * 绝不让一个 SEO 配置模块把正常页面打成 500。这条比功能重要。
 */
final class SeoPublic
{
    /** 表是否存在，单请求内只探一次 */
    private static ?bool $hasPages = null;
    private static ?bool $hasRedirects = null;

    public static function apply(array $seo, string $path): array
    {
        try {
            $global = Setting::group('seo');
            $hit = self::matchRule($path);

            return SeoResolver::apply($seo, $global, $hit, $path);
        } catch (Throwable $e) {
            return $seo;
        }
    }

    public static function matchRule(string $path): ?array
    {
        if (! self::table('seo_pages')) {
            return null;
        }

        try {
            $rows = DB::table('seo_pages')->where('status', 1)->get()->map(fn ($r) => (array) $r)->all();
        } catch (Throwable $e) {
            return null;
        }

        return SeoResolver::match($path, $rows);
    }

    /** @return array{to:string,code:int,id:int}|null */
    public static function redirectFor(string $path): ?array
    {
        if (! self::table('seo_redirects')) {
            return null;
        }

        try {
            $path = SeoResolver::normalizePath($path);
            $row = DB::table('seo_redirects')
                ->where('from_path', $path)
                ->where('enabled', 1)
                ->first();

            if (! $row) {
                return null;
            }

            // 命中计数失败不影响跳转本身
            try {
                DB::table('seo_redirects')->where('id', $row->id)->increment('hits');
            } catch (Throwable $e) {
                // ignore
            }

            return ['to' => (string) $row->to_url, 'code' => (int) $row->code, 'id' => (int) $row->id];
        } catch (Throwable $e) {
            return null;
        }
    }

    /** sitemap 要剔除的路径：设了 noindex 的、以及被 301 掉的来源路径 */
    public static function sitemapExcludes(): array
    {
        $out = ['noindex' => [], 'redirect' => []];

        try {
            if (self::table('seo_pages')) {
                $rows = DB::table('seo_pages')->where('status', 1)->whereNotNull('robots')->get(['path', 'robots']);
                foreach ($rows as $r) {
                    if (stripos((string) $r->robots, 'noindex') !== false) {
                        $out['noindex'][] = (string) $r->path;
                    }
                }
            }

            if (self::table('seo_redirects')) {
                $rows = DB::table('seo_redirects')->where('enabled', 1)->pluck('from_path');
                foreach ($rows as $p) {
                    $out['redirect'][] = (string) $p;
                }
            }
        } catch (Throwable $e) {
            // 降级：不剔除
        }

        return $out;
    }

    public static function isExcluded(string $path, array $excludes): bool
    {
        $path = SeoResolver::normalizePath($path);

        foreach ([...$excludes['noindex'], ...$excludes['redirect']] as $rule) {
            $rule = SeoResolver::normalizePath((string) $rule);
            if ($rule === '') {
                continue;
            }
            $kind = SeoResolver::priorityOf($rule);
            if ($kind === 0 && $rule === $path) {
                return true;
            }
            if ($kind !== 0) {
                $base = rtrim(rtrim($rule, '*'), '/');
                if ($base !== '' && (str_starts_with($path, $base . '/') || $path === $base)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function table(string $name): bool
    {
        $prop = $name === 'seo_pages' ? 'hasPages' : 'hasRedirects';

        if (self::$$prop === null) {
            try {
                self::$$prop = Schema::hasTable($name);
            } catch (Throwable $e) {
                self::$$prop = false;
            }
        }

        return self::$$prop;
    }
}
