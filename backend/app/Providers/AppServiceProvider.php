<?php

namespace App\Providers;

use App\Core\Hook\HookManager;
use App\Core\Setting\SettingManager;
use App\Modules\SystemConfig\Services\MailSettingService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 平台统一配置中心（地基 G-02）
        $this->app->singleton(SettingManager::class, function () {
            return new SettingManager();
        });

        // 平台钩子系统（地基 G-03）
        $this->app->singleton(HookManager::class, function () {
            return new HookManager();
        });

        // 让 `Setting::` / `Hook::` 门面可用（无需改 config/app.php）
        //
        // 必须幂等：register() 在一次进程里可能被调用多次（例如 artisan route:cache
        // 会先后 boot 两个应用实例），重复 class_alias 会抛
        // "Cannot declare class Setting, because the name is already in use" 并让命令直接失败。
        if (!class_exists('Setting', false)) {
            class_alias(\App\Core\Setting\Setting::class, 'Setting');
        }

        if (!class_exists('Hook', false)) {
            class_alias(\App\Core\Hook\Hook::class, 'Hook');
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 事件监听器放在 app/Listeners 下即可被框架自动发现并注册，
        // 不要再在这里 Event::listen 同一监听器（会重复注册、同一事件触发两次）。

        // 邮件配置存在 settings 表（后台可改），启动时覆盖 Laravel 的 mail 配置，
        // 做到「后台保存即生效」，不必改 .env 或重启 php-fpm。
        // 数据库未就绪（安装、迁移、缓存清空）时静默跳过，不影响站点。
        try {
            $this->app->make(MailSettingService::class)->apply();
        } catch (\Throwable $e) {
            // 忽略：邮件没配好不该阻断任何请求
        }

        // 钩子探针（调试用）：storage/app/hook_probe.on 存在时，把关键钩子触发记录
        // 写入 storage/logs/hook_probe.log，用于验证模块钩子是否真的被业务代码调用。
        // 生产环境默认不存在该开关文件，逻辑不执行。
        if (file_exists(storage_path('app/hook_probe.on'))) {
            $probeHooks = ['order.created', 'order.cancelled', 'order.paid', 'order.settled', 'refund.succeeded'];
            foreach ($probeHooks as $probeHook) {
                add_action($probeHook, function (...$args) use ($probeHook) {
                    $brief = array_map(function ($a) {
                        if (is_object($a)) {
                            return isset($a->id) ? get_class($a) . '#' . $a->id : get_class($a);
                        }

                        return is_scalar($a) ? $a : gettype($a);
                    }, $args);
                    @file_put_contents(
                        storage_path('logs/hook_probe.log'),
                        date('Y-m-d H:i:s') . ' ' . $probeHook . ' ' . json_encode($brief, JSON_UNESCAPED_UNICODE) . PHP_EOL,
                        FILE_APPEND
                    );
                });
            }
        }
    }
}
