<?php

namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Product\Services\PatternPricing;
use Illuminate\Http\Request;

/**
 * 后台「定价与折扣」接口。
 *
 * GET  /admin/pricing          读当前规则 + 全库试算分布
 * POST /admin/pricing/preview  带新规则试算（不写库）
 * POST /admin/pricing/apply    带新规则试算并落库（自动备份旧价）
 */
class PricingController extends BaseController
{
    public function __construct(private PatternPricing $pricing)
    {
    }

    public function show()
    {
        $rules = $this->pricing->rules();
        $plan  = $this->pricing->preview($rules);

        return $this->success([
            'rules'   => $rules,
            'dist'    => (object) $plan['dist'],
            'count'   => $plan['count'],
            'skipped' => $plan['skipped'],
            'total'   => $plan['total'],
            'discount_active' => $plan['discount_active'],
            'sample'  => array_slice($plan['items'], 0, 12),
        ]);
    }

    public function preview(Request $request)
    {
        $plan = $this->pricing->preview($this->rulesFrom($request));

        return $this->success([
            'dist'    => (object) $plan['dist'],
            'count'   => $plan['count'],
            'skipped' => $plan['skipped'],
            'total'   => $plan['total'],
            'discount_active' => $plan['discount_active'],
            'sample'  => array_slice($plan['items'], 0, 12),
        ]);
    }

    public function apply(Request $request)
    {
        $rules = $this->rulesFrom($request);

        // 先存规则再落价：以后别人打开这个页面，看到的就是生效中的那一套
        $this->pricing->save($rules);

        $plan = $this->pricing->apply($rules, (bool) $request->input('only_empty', false));

        return $this->success([
            'applied' => $plan['applied'],
            'backup'  => $plan['backup'],
            'dist'    => (object) $plan['dist'],
            'count'   => $plan['count'],
            'total'   => $plan['total'],
        ], '已按新规则落价 ' . $plan['applied'] . ' 件');
    }

    private function rulesFrom(Request $request): array
    {
        $in = (array) $request->input('rules', []);

        // 只收白名单字段，防止前端塞 __proto__ 之类进来
        $keep = ['tiers', 'adjust', 'strike', 'discount', 'floor', 'ceil'];
        $clean = array_intersect_key($in, array_flip($keep));

        return $this->pricing->normalize($clean);
    }
}
