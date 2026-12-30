<?php

namespace App\Providers;

use App\Core\Theme\TemplateResolver;
use App\Core\Theme\ThemeManager;
use Illuminate\Support\ServiceProvider;

class ThemeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ThemeManager::class);

        // 必须单例：解析器要在「控制器解析模板」和「布局渲染调试面板」之间共享同一份
        // 解析轨迹，否则布局拿到的是新实例，轨迹永远是空的。
        $this->app->singleton(TemplateResolver::class);
    }

    public function boot(): void
    {
        /** @var ThemeManager $theme */
        $theme = $this->app->make(ThemeManager::class);

        // 主题视图优先于 resources/views（只覆盖前台页面，不影响接口）。
        // 子主题链：先 prepend 父、再 prepend 子，最终子在最前，所以「子覆盖父、父覆盖内核」。
        foreach (array_reverse($theme->viewPaths()) as $path) {
            $this->app['view']->getFinder()->prependLocation($path);
        }

        // 主题的 functions.php（T-04）：父主题先加载、子主题后加载，子可覆盖父的钩子。
        // 只在 web 请求与 artisan 启动时执行一次，文件不存在就什么都不做。
        foreach ($theme->hookFiles() as $file) {
            try {
                (static function (string $__themeFile) {
                    require $__themeFile;
                })($file);
            } catch (\Throwable $e) {
                // 主题的钩子文件写崩了，不能让整站 500：记日志，站点继续用内核视图跑
                logger()->error('theme.php 加载失败：' . $file . ' — ' . $e->getMessage());
            }
        }
    }
}
