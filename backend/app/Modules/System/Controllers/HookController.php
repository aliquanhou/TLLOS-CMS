<?php

namespace App\Modules\System\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Hook\HookManager;
use App\Core\Module\ModuleManager;

/**
 * 钩子诊断（地基 G-03）
 *
 * 后台可查：平台预置钩子清单 + 当前进程已注册的监听器数量 + 谁挂了哪些钩子，
 * 用于排查「模块挂了钩子却没生效」「钩子重名」或「模块停用了钩子还在」。
 */
class HookController extends BaseController
{
    public function index()
    {
        $hooks = app(HookManager::class);
        $modules = app(ModuleManager::class);

        // 各模块在 module.json 里声明的钩子（含未成功注册的）
        $declared = [];
        foreach ($modules->enabled() as $key => $meta) {
            if (empty($meta['hooks']) || !is_array($meta['hooks'])) {
                continue;
            }
            $declared[$key] = $meta['hooks'];
        }

        return $this->success([
            'catalog'    => HookManager::catalog(),
            'registered' => $hooks->registered(),
            'by_owner'   => $hooks->byOwner(),
            'declared'   => $declared,
            'report'     => app()->bound('module.hook_report') ? app('module.hook_report') : [],
        ]);
    }
}
