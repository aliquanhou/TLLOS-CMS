<?php

use App\Core\Setting\SettingManager;

if (! function_exists('setting')) {
    /**
     * 平台统一配置读取（地基 G-02）。
     *
     *   setting('site_name', '默认站名')
     *   setting(['site_name' => '新站名'])   // 写入
     *
     * @return mixed|\App\Core\Setting\SettingManager
     */
    function setting($name = null, $default = null)
    {
        $manager = app(SettingManager::class);

        // 无参：返回管理器本身
        if ($name === null) {
            return $manager;
        }

        // 数组：批量写入
        if (is_array($name)) {
            foreach ($name as $key => $value) {
                $manager->set($key, $value);
            }

            return true;
        }

        return $manager->get($name, $default);
    }
}
