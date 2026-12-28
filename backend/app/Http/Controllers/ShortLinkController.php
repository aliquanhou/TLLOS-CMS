<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * 分享短链：/s/{code} → 302 到真实页面
 *
 * code = 类型首字母 + base62(id)
 *   p 花型详情   c 分类列表   h 首页
 *
 * 不建映射表：id 直接编码，少一张表少一处维护，
 * 反正这些页面本身就是公开的，不存在枚举风险。
 */
class ShortLinkController extends Controller
{
    private const CHARS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function go(Request $request, string $code)
    {
        $code = trim($code);

        if ($code === 'h') {
            return redirect('/shop/home');
        }

        $type = $code[0] ?? '';
        $id   = $this->decode(substr($code, 1));

        if ($id <= 0) {
            abort(404);
        }

        $target = match ($type) {
            'p' => '/shop/pattern/' . $id,
            'c' => '/shop/patterns?category_id=' . $id,
            default => null,
        };

        if ($target === null) {
            abort(404);
        }

        return redirect($target);
    }

    private function decode(string $s): int
    {
        $len = strlen($s);
        if ($len === 0 || $len > 9) {
            return 0;
        }

        $n = 0;
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::CHARS, $s[$i]);
            if ($pos === false) {
                return 0;
            }
            $n = $n * 62 + $pos;
        }

        return $n;
    }
}
