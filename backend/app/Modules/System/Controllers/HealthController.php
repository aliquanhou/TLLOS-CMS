<?php

namespace App\Modules\System\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Ops\HealthService;

/**
 * 健康检查（V-04）
 *
 * 给监控用的轻量接口：正常 200，有 fail 返回 503。
 * 不带任何敏感信息（不吐库名、密码、路径细节），只说「哪项不正常、为什么」。
 */
class HealthController extends BaseController
{
    public function index(HealthService $health)
    {
        $report = $health->check();

        return response()->json([
            'status' => $report['status'],
            'checked_at' => $report['checked_at'],
            'counts' => $report['counts'],
            'items' => array_map(fn ($i) => [
                'key' => $i['key'],
                'label' => $i['label'],
                'level' => $i['level'],
                'detail' => $i['detail'],
            ], $report['items']),
        ], $report['status'] === 'fail' ? 503 : 200, ['Cache-Control' => 'no-store']);
    }
}
