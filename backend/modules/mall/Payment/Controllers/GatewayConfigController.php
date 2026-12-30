<?php

namespace App\Modules\Payment\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Payment\Services\GatewayConfigService;
use Illuminate\Http\Request;

/**
 * 金流通道配置（后台）
 *
 * 后台只做三件事：看字段、填值、自检。
 * 密钥字段永远不会以明文回到浏览器——列表里只有「是否已配置 + 尾 4 位」。
 */
class GatewayConfigController extends BaseController
{
    protected GatewayConfigService $service;

    public function __construct(GatewayConfigService $service)
    {
        $this->service = $service;
    }

    /** 通道列表（含字段定义与脱敏值） */
    public function index()
    {
        $list = $this->service->listForAdmin();

        return $this->success([
            'list' => $list,
            'total' => count($list),
            'note' => '密钥只写不读：界面显示「已配置 + 尾 4 位」，留空表示不修改。',
        ]);
    }

    /** 保存某通道配置 */
    public function save(Request $request, string $code)
    {
        $input = $request->all();
        $result = $this->service->save($code, $input);

        if (empty($result['ok'])) {
            return $this->error($result['message'] ?? '保存失败', 422);
        }

        return $this->success($result, $result['message']);
    }

    /** 启停通道：开启前必须填全 */
    public function toggle(Request $request, string $code)
    {
        $on = (bool) $request->input('status', $request->input('on', false));
        $result = $this->service->toggle($code, $on);

        if (empty($result['ok'])) {
            return $this->error($result['message'] ?? '操作失败', 422);
        }

        return $this->success($result, $result['message']);
    }

    /**
     * 连通性自检：只验凭据，不建单、不扣款、不改配置。
     * 不通过也返回 200 —— 自检结果是数据，不是接口错误，界面按 level 上色。
     */
    public function test(string $code)
    {
        $result = $this->service->test($code);

        return $this->success($result, $result['message'] ?? '自检完成');
    }
}
