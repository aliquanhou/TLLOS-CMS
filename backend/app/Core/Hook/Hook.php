<?php

namespace App\Core\Hook;

use Illuminate\Support\Facades\Facade;

/**
 * @method static void listen(string $hook, callable $callback, int $priority = 10)
 * @method static void doAction(string $hook, ...$args)
 * @method static void addFilter(string $hook, callable $callback, int $priority = 10)
 * @method static mixed applyFilters(string $hook, $value, ...$args)
 * @method static bool hasAction(string $hook)
 * @method static bool hasFilter(string $hook)
 * @method static array registered()
 * @method static array catalog()
 *
 * @see \App\Core\Hook\HookManager
 */
class Hook extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return HookManager::class;
    }
}
