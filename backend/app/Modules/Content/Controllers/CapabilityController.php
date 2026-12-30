<?php

namespace App\Modules\Content\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Permission\CapabilityService;
use Illuminate\Http\Request;

/**
 * 角色能力矩阵（W-09）
 *
 * GET  /admin/capabilities           角色 × caps 矩阵 + 全部 cap 定义
 * PUT  /admin/capabilities/{roleId}  整体覆盖某角色的 caps，body: { caps: [...] }
 */
class CapabilityController extends BaseController
{
    public function __construct(private readonly CapabilityService $caps)
    {
    }

    public function index()
    {
        return $this->success([
            'definitions' => CapabilityService::CAPS,
            'roles'       => $this->caps->matrix(),
        ]);
    }

    public function update(Request $request, int $roleId)
    {
        if ($roleId === 1) {
            return $this->error('超级管理员的能力固定为全量，不可修改', 422);
        }

        $validated = $request->validate([
            'caps'   => 'present|array',
            'caps.*' => 'string',
        ]);

        $unknown = array_diff($validated['caps'], array_keys(CapabilityService::CAPS));
        if ($unknown) {
            return $this->error('包含未知能力：' . implode(', ', $unknown), 422);
        }

        $this->caps->sync($roleId, $validated['caps']);

        return $this->success(['role_id' => $roleId, 'caps' => $validated['caps']], '已保存');
    }
}
