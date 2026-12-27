<?php

namespace App\Modules\SystemConfig\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\I18n\LocaleManager;
use App\Core\Setting\Setting;
use Illuminate\Http\Request;

/**
 * 站点语言设置（后台可改）+ 前台公开语言信息。
 *
 * 数据源：settings group=i18n
 *   i18n.default_locale   本站默认语言（无前缀 URL 走它）
 *   i18n.enabled_locales  本站启用语言（数组，决定 /en 这类前缀能不能访问）
 *
 * 校验口径：默认语言必须在启用清单里；fallback 语言必须启用（否则翻译缺失无处回落）。
 */
class I18nSettingController extends BaseController
{
    public function index()
    {
        return $this->success($this->payload());
    }

    public function save(Request $request)
    {
        $supported = array_keys((array) config('i18n.supported', []));
        $fallback = (string) config('i18n.fallback', 'zh_CN');

        $enabled = [];
        foreach ((array) $request->input('enabled_locales', []) as $code) {
            $code = trim((string) $code);
            if (in_array($code, $supported, true) && ! in_array($code, $enabled, true)) {
                $enabled[] = $code;
            }
        }

        if ($enabled === []) {
            return $this->error('至少要启用一种语言', 422);
        }

        if (! in_array($fallback, $enabled, true)) {
            array_unshift($enabled, $fallback);
        }

        $default = trim((string) $request->input('default_locale', ''));
        if (! in_array($default, $enabled, true)) {
            $default = $enabled[0];
        }

        Setting::groupSet('i18n', [
            'enabled_locales' => json_encode(array_values($enabled), JSON_UNESCAPED_UNICODE),
            'default_locale'  => $default,
        ], [
            'title' => [
                'enabled_locales' => '启用语言',
                'default_locale'  => '默认语言',
            ],
            'type' => 'text',
        ]);

        return $this->success($this->payload(), '保存成功');
    }

    /** 前台公开：站点语言信息（无需登录，供 SPA 决定初始语言） */
    public function publicConfig()
    {
        $p = $this->payload();

        return $this->success([
            'default_locale'  => $p['default_locale'],
            'default_code'    => $p['default_code'],
            'enabled_locales' => $p['enabled_locales'],
            'supported'       => $p['supported'],
        ]);
    }

    protected function payload(): array
    {
        $manager = app(LocaleManager::class);
        $default = $manager->defaultLocale();

        $list = [];
        foreach ((array) config('i18n.supported', []) as $locale => $meta) {
            $list[] = [
                'locale'  => $locale,
                'code'    => (string) ($meta['code'] ?? $locale),
                'name'    => (string) ($meta['name'] ?? $locale),
                'native'  => (string) ($meta['native'] ?? $locale),
                'enabled' => $manager->isEnabled($locale),
                'default' => $locale === $default,
            ];
        }

        return [
            'default_locale'  => $default,
            'default_code'    => $manager->codeOf($default),
            'enabled_locales' => $manager->enabled(),
            'supported'       => $list,
        ];
    }
}
