<?php

namespace App\Providers;

use App\Core\Hook\HookManager;
use App\Core\Module\ModuleManager;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * 模块装配器
 *
 * 把 app/Modules/{Name}/Routes/*.php 自动挂到对应前缀，模块即插即用：
 *   api   → /api/v1          前台 / 会员端（不带登录）
 *   guest → /api/v1          免登录通道（与 api 同一前缀，语义区分）
 *   admin → /api/v1/admin    后台，强制 auth:sanctum
 *
 * 装配是「增量」的：模块里有 Routes 文件才挂，没有就跳过。
 *
 * 除了路由，还负责模块的「声明式钩子」注册（G-03）：
 * 模块在 module.json 里写 hooks，启动时自动挂到 HookManager，
 * 模块停用则不注册——这就是模块能干净装卸的前提。
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleManager::class, fn () => new ModuleManager());

        // 语言注册表一次请求只读一次库（多语言地基 G-I18N-2）。
        // 语言清单是全站高频读取的数据，不能每个中间件、每个视图各查一遍。
        $this->app->singleton(\App\Core\I18n\LanguageRegistry::class);
        $this->app->singleton(\App\Core\I18n\LocaleManager::class);

        // 外置模块包（backend/modules/{bundle}/{Module}）仍用 App\Modules\{Dir} 命名空间，
        // 这里把它们的目录补进 Composer ClassLoader，业务代码无需知道模块装在哪。
        $this->registerExternalAutoload();

        // 内核只认契约：默认「没有任何购买记录」；订单模块启用时才换成商城实现。
        // 这样内容内核永远不会直接依赖 orders / order_items 表。
        $this->app->bind(\App\Core\Content\Contracts\PurchaseVerifier::class, function ($app) {
            $manager = $app->make(ModuleManager::class);

            return $manager->isEnabled('order')
                ? new \App\Modules\Order\Services\MallPurchaseVerifier()
                : new \App\Core\Content\NullPurchaseVerifier();
        });
    }

    /**
     * 给外置模块注册 PSR-4。
     *
     * 两条腿走路，因为生产 bin 的 composer 可能处在不同模式下：
     *   1) Composer ClassLoader::addPsr4 —— 常规情况（含 -o 优化）；
     *   2) spl_autoload_register 优先拦截 —— 兜住 classmap-authoritative 与
     *      「classmap 里还留着 app/Modules 旧路径」这两种情况（换包后 classmap
     *      指向的文件已不存在，Composer 会直接 include 失败，而不是返回未命中）。
     */
    protected function registerExternalAutoload(): void
    {
        if (!config('modules.autoload_external', true)) {
            return;
        }

        $externals = $this->app->make(ModuleManager::class)->externalModules();
        if ($externals === []) {
            return;
        }

        // 前缀 => 目录，长的排前面（Pay\ 与 Payment\ 这种前缀相近的也安全）
        $map = [];
        foreach ($externals as $meta) {
            $map['App\\Modules\\' . $meta['dir'] . '\\'] = $meta['path'];
        }
        uksort($map, fn ($a, $b) => strlen($b) <=> strlen($a));

        // ① 先挂一个优先级最高的自动加载器
        spl_autoload_register(function (string $class) use ($map) {
            foreach ($map as $prefix => $dir) {
                if (str_starts_with($class, $prefix)) {
                    $file = $dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                    if (is_file($file)) {
                        require $file;

                        return;
                    }
                }
            }
        }, true, true);

        // ② 再补进 Composer，让依赖 Composer 反射/查找的场景也能找到
        $loader = require base_path('vendor/autoload.php');
        if ($loader instanceof \Composer\Autoload\ClassLoader) {
            foreach ($map as $prefix => $dir) {
                $loader->addPsr4($prefix, $dir);
            }
        }
    }

    public function boot(): void
    {
        $manager = $this->app->make(ModuleManager::class);

        $commonMiddleware = ['api'];

        foreach ($manager->routeFiles('api') as $item) {
            Route::prefix('api/v1')
                ->middleware($commonMiddleware)
                ->group($item['file']);
        }

        foreach ($manager->routeFiles('guest') as $item) {
            Route::prefix('api/v1')
                ->middleware($commonMiddleware)
                ->group($item['file']);
        }

        foreach ($manager->routeFiles('admin') as $item) {
            Route::prefix('api/v1/admin')
                ->middleware(array_merge($commonMiddleware, ['auth:sanctum', \App\Core\Security\AuditAdminActions::class]))
                ->group($item['file']);
        }

        // ---- 声明式钩子注册（G-03）----
        // 只注册「启用且依赖满足」的模块；模块停用后其监听器一条都不会挂上。
        $hooks = $this->app->make(HookManager::class);
        $report = [];

        foreach ($manager->enabled() as $key => $meta) {
            if (empty($meta['hooks']) || !is_array($meta['hooks'])) {
                continue;
            }

            $result = $hooks->registerFromManifest($key, $meta['hooks']);
            $report[$key] = $result;
        }

        $this->app->instance('module.hook_report', $report);

        // ---- 模块自带 Artisan 命令 ----
        // 命令放在 {模块目录}/Commands/*.php，文件名即类名：App\Modules\{Dir}\Commands\{Name}
        // 只在命令行上下文、且模块启用时注册——模块停用后 `artisan list` 里也不会出现它的命令。
        if ($this->app->runningInConsole()) {
            $this->registerModuleCommands($manager);

            // ---- 模块自带定时任务 ----
            // 模块可在 Routes/schedule.php 里用 Schedule::command() 注册自己的调度；
            // 只在命令行上下文加载，HTTP 请求不会碰它。模块停用后调度随之消失。
            foreach ($manager->enabled() as $meta) {
                $base = rtrim((string) ($meta['path'] ?? ''), '/\\');
                $file = $base . '/Routes/schedule.php';
                if ($base !== '' && is_file($file)) {
                    require $file;
                }
            }
        }

        // 全部模块装配完毕（路由 + 钩子都就位），给模块一个启动完成的通知点
        $hooks->doAction('platform.booted', $manager);
    }

    /**
     * 注册启用模块自带的命令。
     *
     * 外置包（backend/modules/...）的命令也因此不需要在主仓的 app/Console 里留壳：
     * 卸包之后命令跟着消失，`artisan list` 是干净的。
     */
    protected function registerModuleCommands(ModuleManager $manager): void
    {
        $classes = [];

        foreach ($manager->enabled() as $meta) {
            $base = rtrim((string) ($meta['path'] ?? ''), '/\\');
            if ($base === '') {
                continue;
            }

            $files = glob($base . '/Commands/*.php');
            if ($files === false || $files === []) {
                continue;
            }

            foreach ($files as $file) {
                $class = 'App\\Modules\\' . $meta['dir'] . '\\Commands\\' . basename($file, '.php');
                if (class_exists($class)) {
                    $classes[] = $class;
                }
            }
        }

        if ($classes !== []) {
            $this->commands($classes);
        }
    }
}
