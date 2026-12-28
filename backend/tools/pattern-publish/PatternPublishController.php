<?php

declare(strict_types=1);

namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\Product\Services\PatternPublisher;
use Illuminate\Http\Request;

/**
 * 图案投放接口：创作端一次调用 = 上架一件可售 BMP 数字商品。
 *
 * POST /api/v1/admin/patterns/publish   multipart/form-data
 *   bmp          必填  8 位索引 BMP 文件（≤16MB）
 *   name         必填  中文名
 *   category_id  必填  分类 id（GET /api/v1/admin/categories/tree 里取）
 *   name_en      选填  英文名；缺省用占位名并在 warnings 里提示
 *   series       选填  系列/大族名，默认「原创」
 *   price        选填  默认 1.00
 *   stock        选填  默认 9999
 *   status       选填  默认 1 上架
 *   subtitle / description / detail  选填  覆盖自动生成的文案
 *   force        选填  同名已存在时强制再投一件
 *
 * POST /api/v1/admin/patterns/check     只解析 BMP 回宽高色数，不落库，用于投前自检
 */
class PatternPublishController extends BaseController
{
    public function publish(Request $request)
    {
        $request->validate([
            'bmp' => 'required|file|max:16384',
            'name' => 'required|string|max:200',
            'category_id' => 'required|integer|min:1',
        ]);

        $file = $request->file('bmp');
        $tmp = $file ? $file->getRealPath() : null;
        if (! $tmp || ! is_file($tmp)) {
            return $this->error('上传文件读取失败，请重试', 422);
        }

        $in = $request->only([
            'name', 'name_en', 'category_id', 'series', 'price', 'stock',
            'status', 'subtitle', 'description', 'detail', 'original_price', 'force',
        ]);
        $in['force'] = $request->boolean('force');

        try {
            $res = (new PatternPublisher())->publish($tmp, $in, (int) ($request->user()->id ?? 0));
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->error('上架失败：' . $e->getMessage(), 500);
        }

        // 两种投放语义共用这一个接口：status=0 存草稿（前台不可见），status=1 直接上架
        $msg = ((int) ($res['status'] ?? 1) === 1) ? '已上架' : '已存为草稿';

        return $this->success($res, $msg);
    }

    public function check(Request $request)
    {
        $request->validate(['bmp' => 'required|file|max:16384']);
        $file = $request->file('bmp');
        $tmp = $file ? $file->getRealPath() : null;
        if (! $tmp || ! is_file($tmp)) {
            return $this->error('上传文件读取失败', 422);
        }

        try {
            $specs = PatternPublisher::parseBmp($tmp);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->success($specs, '可投放');
    }
}
