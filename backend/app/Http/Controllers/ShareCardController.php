<?php

namespace App\Http\Controllers;

use App\Services\ShareCardService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * 分享卡片的图片出口：
 *   GET /s/{code}/card.jpg  合成图（og:image 指向这里，抓取器拉的就是这件花型）
 * HTML 本身由 ShortLinkController 直接返回视图，避免多一跳。
 */
class ShareCardController extends Controller
{
    public function image(Request $request, string $code): BinaryFileResponse
    {
        $code = trim($code);
        $type = $code[0] ?? '';
        $id   = ShortLinkController::decode(substr($code, 1));

        if ($type !== 'p' || $id <= 0) {
            abort(404);
        }

        $cards = new ShareCardService();

        $p = $cards->product($id);
        if ($p === null) {
            abort(404);
        }

        $file = $cards->imageFile($id, $p);
        if ($file === null) {
            abort(404);
        }

        return response()->file($file, [
            'Content-Type'  => 'image/jpeg',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }
}
