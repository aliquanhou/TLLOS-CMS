<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\I18n\LanguageRegistry;
use App\Core\I18n\LocaleManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * 站点语言设置（后台可改）+ 前台公开语言信息。
 *
 * 数据源：languages 表（单一真相源，多语言地基 G-I18N-2）
 *   enabled     本站启用哪些语言
 *   is_default  本站默认语言（无前缀 URL 走它）
 *   sort        切换器里的顺序
 *
 * config/i18n.php 只作为种子与兜底：表读不到时站点仍能跑。
 * 校验口径：至少启用一种；默认语言必须在启用清单里；兜底语言必须启用。
 */
class I18nSettingController extends BaseController
{
    public function __construct(protected LanguageRegistry $registry)
    {
    }

    public function index()
    {
        return $this->success($this->payload());
    }

    public function save(Request $request)
    {
        $all = $this->registry->all();
        $fallback = (string) config('i18n.fallback', 'zh_CN');

        $enabled = [];
        foreach ((array) $request->input('enabled_locales', []) as $locale) {
            $locale = trim((string) $locale);
            // 允许按 locale（zh_CN）或短码（zh）提交
            $resolved = isset($all[$locale]) ? $locale : $this->registry->localeOf($locale);
            if ($resolved !== null && isset($all[$resolved]) && ! in_array($resolved, $enabled, true)) {
                $enabled[] = $resolved;
            }
        }

        if ($enabled === []) {
            return $this->error('至少要启用一种语言', 422);
        }

        if (isset($all[$fallback]) && ! in_array($fallback, $enabled, true)) {
            array_unshift($enabled, $fallback);
        }

        $default = trim((string) $request->input('default_locale', ''));
        $default = isset($all[$default]) ? $default : ($this->registry->localeOf($default) ?? '');
        if ($default === '' || ! in_array($default, $enabled, true)) {
            $default = $enabled[0];
        }

        if (! $this->registry->usingDatabase()) {
            return $this->error('语言表尚未初始化，请先执行迁移', 500);
        }

        DB::transaction(function () use ($all, $enabled, $default) {
            foreach (array_keys($all) as $locale) {
                DB::table('languages')->where('locale', $locale)->update([
                    'enabled' => in_array($locale, $enabled, true),
                    'is_default' => $locale === $default,
                    'status' => in_array($locale, $enabled, true) ? 'active' : 'seed',
                    'updated_at' => now(),
                ]);
            }
        });

        $this->registry->flush();
        $this->refreshRoutes();

        return $this->success($this->payload($enabled, $default), '保存成功');
    }

    /** 前台公开：站点语言信息（无需登录，供 SPA 决定初始语言与切换器） */
    public function publicConfig()
    {
        $p = $this->payload();

        return $this->success([
            'default_locale'  => $p['default_locale'],
            'default_code'    => $p['default_code'],
            'enabled_locales' => $p['enabled_locales'],
            'supported'       => $p['supported'],
            'languages'       => $p['languages'],
        ]);
    }

    /**
     * @param  array|null  $enabled  刚保存的值（避免再查库，也避免缓存让返回值滞后）
     */
    protected function payload(?array $enabled = null, ?string $default = null): array
    {
        /** @var LocaleManager $manager */
        $manager = app(LocaleManager::class);
        $default = $default ?? $manager->defaultLocale();
        $enabled = $enabled ?? $manager->enabled();

        $list = [];
        $languages = [];
        foreach ($this->registry->all() as $locale => $meta) {
            $isEnabled = in_array($locale, $enabled, true);
            $row = [
                'locale'  => $locale,
                'code'    => (string) $meta['code'],
                'name'    => (string) $meta['name'],
                'native'  => (string) $meta['native'],
                'direction' => (string) $meta['direction'],
                'enabled' => $isEnabled,
                'default' => $locale === $default,
            ];
            $list[] = $row;

            if ($isEnabled) {
                $languages[] = [
                    'locale' => $locale,
                    'code' => (string) $meta['code'],
                    'name' => (string) $meta['name'],
                    'native' => (string) $meta['native'],
                    'direction' => (string) $meta['direction'],
                    'default' => $locale === $default,
                ];
            }
        }

        return [
            'default_locale'  => $default,
            'default_code'    => $manager->codeOf($default),
            'enabled_locales' => array_values($enabled),
            'supported'       => $list,
            'languages'       => $languages,
            'storage'         => $this->registry->usingDatabase() ? 'database' : 'config',
        ];
    }

    /** 语言启停会改变带前缀的路由集合，清一次路由缓存让改动立即生效 */
    protected function refreshRoutes(): void
    {
        try {
            Artisan::call('route:clear');
        } catch (\Throwable $e) {
            // 清缓存失败不影响本次请求，下次部署会重建
        }
    }
}
