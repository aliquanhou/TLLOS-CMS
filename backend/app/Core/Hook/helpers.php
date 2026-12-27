<?php

use App\Core\Hook\HookManager;

if (! function_exists('do_action')) {
    /**
     * 触发一个动作钩子。
     */
    function do_action(string $hook, ...$args): void
    {
        app(HookManager::class)->doAction($hook, ...$args);
    }
}

if (! function_exists('add_action')) {
    /**
     * 监听一个动作钩子。
     *
     * @param  string|null  $owner  注册者标识（通常是模块 key）；传入后可用
     *                              HookManager::removeByOwner() 整体注销。
     *                              模块推荐直接在 module.json 的 hooks 段声明，
     *                              由平台自动注册并带上 owner。
     */
    function add_action(string $hook, callable $callback, int $priority = 10, ?string $owner = null): void
    {
        app(HookManager::class)->listen($hook, $callback, $priority, $owner);
    }
}

if (! function_exists('apply_filters')) {
    /**
     * 过滤一个值并返回结果。
     *
     * @return mixed
     */
    function apply_filters(string $hook, $value, ...$args)
    {
        return app(HookManager::class)->applyFilters($hook, $value, ...$args);
    }
}

if (! function_exists('add_filter')) {
    /**
     * 注册一个过滤器。
     */
    function add_filter(string $hook, callable $callback, int $priority = 10, ?string $owner = null): void
    {
        app(HookManager::class)->addFilter($hook, $callback, $priority, $owner);
    }
}
