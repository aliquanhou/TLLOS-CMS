<?php

namespace App\Core\Content;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 缓存版本指纹（O-04 的失效依据）
 *
 * 整页缓存不能靠「改一个字就清全站」——那等于没有缓存。
 * 这里用「数据本身的最新时间」当版本：内容、小工具、菜单、主题任一变动，
 * 指纹就变，旧缓存键自然不再命中，等于精准失效而且零插桩（不用每个控制器记得清缓存）。
 *
 * 指纹本身缓存 60 秒：既避免每页都去算 max(updated_at)，又保证改动 1 分钟内生效。
 */
class ContentVersion
{
    /** 显式让内容指纹立刻过期（保存内容后调用，省掉那 60 秒等待） */
    public static function bump(string $bucket = 'content'): void
    {
        Cache::forget('tllos:stamp:' . $bucket);
    }

    /** 三项指纹拼成的版本串，直接进缓存键 */
    public static function stamp(): string
    {
        return implode('.', [
            self::stampOf('content'),
            self::stampOf('nav'),
            self::stampOf('theme'),
        ]);
    }

    protected static function stampOf(string $bucket): string
    {
        return (string) Cache::remember('tllos:stamp:' . $bucket, 60, function () use ($bucket) {
            try {
                return match ($bucket) {
                    'content' => self::contentPrint(),
                    'nav'     => self::navPrint(),
                    'theme'   => self::themePrint(),
                    default   => '0',
                };
            } catch (Throwable $e) {
                // 指纹算不出来时退化成「每次不同」，宁可少命中也不出错页
                return (string) microtime(true);
            }
        });
    }

    protected static function contentPrint(): string
    {
        if (!Schema::hasTable('posts')) {
            return '0';
        }

        return (string) (DB::table('posts')->max('updated_at') ?? '0') . '-' . DB::table('posts')->count();
    }

    protected static function navPrint(): string
    {
        $parts = [];
        // 站点菜单走 nav_menus/nav_items（S-01），老表 widgets/menus/terms 一并算上
        foreach (['nav_menus', 'nav_items', 'widgets', 'menus', 'terms'] as $table) {
            if (Schema::hasTable($table)) {
                $parts[] = (string) (DB::table($table)->max('updated_at') ?? '0');
            }
        }

        return implode('-', $parts) ?: '0';
    }

    protected static function themePrint(): string
    {
        try {
            $key = (string) app(\App\Core\Theme\ThemeManager::class)->current();

            return $key !== '' ? $key : 'default';
        } catch (Throwable $e) {
            return 'default';
        }
    }
}
