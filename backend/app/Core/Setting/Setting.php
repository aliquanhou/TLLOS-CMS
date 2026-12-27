<?php

namespace App\Core\Setting;

use Illuminate\Support\Facades\Facade;

/**
 * @method static mixed get(string $name, $default = null)
 * @method static bool bool(string $name, bool $default = false)
 * @method static int int(string $name, int $default = 0)
 * @method static array all()
 * @method static array group(string $group)
 * @method static void set(string $name, $value, array $meta = [])
 * @method static void forget(string $name)
 * @method static void flush()
 *
 * @see \App\Core\Setting\SettingManager
 */
class Setting extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SettingManager::class;
    }
}
