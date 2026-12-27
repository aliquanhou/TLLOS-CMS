<?php
namespace App\Modules\Content\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 评论统一控制器（W-04）
 *
 * 商品评价与文章评论共用 product_comments 表，用 comment_type 区分：
 *   product —— 商品评价（历史 772 条，全部为 product）
 *   post    —— 文章/页面评论（post_id 指向 posts.id）
 * 后台列表按 type 过滤，前台分别提供各自列表与提交入口。
 */
class CommentController extends BaseController
{
    public function index(Request $request)
    {
        $type = (string) $request->input('type', 'product');

        $base = DB::table('product_comments as c');
        if ($type !== 'all') {
            $base->where('c.comment_type', $type);
        }

        $query = (clone $base)
            ->leftJoin('products as p', 'c.product_id', '=', 'p.id')
            ->leftJoin('posts as ps', 'c.post_id', '=', 'ps.id')
            ->leftJoin('users as u', 'c.user_id', '=', 'u.id')
            ->select(
                'c.*',
                'p.name as product_name',
                'p.main_image',
                'ps.title as post_title',
                'u.nickname',
                'u.avatar as user_avatar'
            );

        if ($request->filled('keyword')) {
            $kw = $request->keyword;
            $query->where(function ($q) use ($kw) {
                $q->where('c.content', 'like', '%' . $kw . '%')
                    ->orWhere('p.name', 'like', '%' . $kw . '%')
                    ->orWhere('ps.title', 'like', '%' . $kw . '%')
                    ->orWhere('u.nickname', 'like', '%' . $kw . '%');
            });
        }
        if ($request->filled('product_id')) $query->where('c.product_id', $request->product_id);
        if ($request->filled('post_id')) $query->where('c.post_id', $request->post_id);
        if ($request->filled('rating')) $query->where('c.rating', $request->rating);
        if ($request->filled('is_show')) $query->where('c.is_show', $request->is_show);
        if ($request->filled('has_reply')) {
            if ($request->has_reply == 1) $query->whereNotNull('c.reply');
            else $query->whereNull('c.reply');
        }

        $total = $query->count();
        $page = (int) $request->get('page', 1);
        $limit = (int) $request->get('limit', 20);
        $list = $query->orderBy('c.id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        $stats = [
            'total'      => (clone $base)->count(),
            'today'      => (clone $base)->whereDate('c.created_at', today())->count(),
            'avg_rating' => round((float) (clone $base)->avg('c.rating'), 1),
            'hidden'     => (clone $base)->where('c.is_show', 0)->count(),
        ];

        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit, 'stats' => $stats]);
    }

    public function show($id)
    {
        $comment = DB::table('product_comments as c')
            ->leftJoin('products as p', 'c.product_id', '=', 'p.id')
            ->leftJoin('posts as ps', 'c.post_id', '=', 'ps.id')
            ->leftJoin('users as u', 'c.user_id', '=', 'u.id')
            ->select('c.*', 'p.name as product_name', 'p.main_image', 'ps.title as post_title', 'u.nickname', 'u.mobile')
            ->where('c.id', $id)->first();
        if (!$comment) return $this->error('评价不存在');
        return $this->success($comment);
    }

    public function reply(Request $request, $id)
    {
        $validated = $request->validate(['reply' => 'required|string|max:500']);
        DB::table('product_comments')->where('id', $id)->update([
            'reply' => $validated['reply'], 'reply_at' => now(), 'updated_at' => now(),
        ]);
        return $this->success(null, '回复成功');
    }

    public function toggleShow($id)
    {
        $comment = DB::table('product_comments')->where('id', $id)->first();
        if (!$comment) return $this->error('评价不存在');
        $newStatus = $comment->is_show == 1 ? 0 : 1;
        DB::table('product_comments')->where('id', $id)->update(['is_show' => $newStatus, 'updated_at' => now()]);
        return $this->success(['is_show' => $newStatus], $newStatus == 1 ? '已显示' : '已隐藏');
    }

    public function destroy($id)
    {
        DB::table('product_comments')->where('id', $id)->delete();
        return $this->success(null, '删除成功');
    }

    // ---------------------------------------------------------------- 商品评价（前台）

    // 用户端：获取商品评价列表（公开，只显示已审核）
    public function productList(Request $request)
    {
        $request->validate(['product_id' => 'required|integer']);
        $query = DB::table('product_comments as c')
            ->leftJoin('users as u', 'c.user_id', '=', 'u.id')
            ->select('c.id', 'c.product_id', 'c.content', 'c.rating', 'c.images', 'c.reply', 'c.reply_at', 'c.created_at', 'u.nickname', 'u.avatar')
            ->where('c.product_id', $request->product_id)
            ->where('c.comment_type', 'product')
            ->where('c.is_show', 1);

        $total = $query->count();
        $page = (int) $request->get('page', 1);
        $limit = (int) $request->get('limit', 10);
        $list = $query->orderBy('c.id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        $stars = DB::table('product_comments')
            ->where('product_id', $request->product_id)
            ->where('comment_type', 'product')
            ->where('is_show', 1);

        $stats = [
            'total'      => $total,
            'avg_rating' => round((float) (clone $stars)->avg('rating'), 1),
            'rating_5'   => (clone $stars)->where('rating', 5)->count(),
            'rating_4'   => (clone $stars)->where('rating', 4)->count(),
            'rating_3'   => (clone $stars)->where('rating', 3)->count(),
            'rating_2'   => (clone $stars)->where('rating', 2)->count(),
            'rating_1'   => (clone $stars)->where('rating', 1)->count(),
        ];

        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit, 'stats' => $stats]);
    }

    // 用户端：提交评价（需登录）
    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|integer',
            'order_id' => 'nullable|integer',
            'rating' => 'required|integer|min:1|max:5',
            'content' => 'required|string|max:500',
            'images' => 'nullable|string',
        ]);

        $userId = $request->user()->id;

        // 必须购买过才能评价。订单是商城的事，内核只问契约，不查 orders / order_items。
        $hasOrder = app(\App\Core\Content\Contracts\PurchaseVerifier::class)
            ->hasPurchased($userId, (int) $validated['product_id'], $validated['order_id'] ?? null);
        if (!$hasOrder) {
            return $this->error('只有购买过该商品的用户才能评价', 403);
        }

        // 检查是否已评价
        $exists = DB::table('product_comments')
            ->where('user_id', $userId)
            ->where('product_id', $validated['product_id'])
            ->where('comment_type', 'product')
            ->first();
        if ($exists) return $this->error('您已评价过该商品');

        $id = DB::table('product_comments')->insertGetId([
            'user_id' => $userId,
            'product_id' => $validated['product_id'],
            'post_id' => 0,
            'comment_type' => 'product',
            'order_id' => $validated['order_id'] ?? 0,
            'rating' => $validated['rating'],
            'content' => $validated['content'],
            'images' => $validated['images'] ?? '[]',
            'is_show' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->success(['id' => $id], '评价成功');
    }

    // 用户端：我的评价列表（需登录）
    public function myList(Request $request)
    {
        $userId = $request->user()->id;
        $query = DB::table('product_comments as c')
            ->leftJoin('products as p', 'c.product_id', '=', 'p.id')
            ->leftJoin('posts as ps', 'c.post_id', '=', 'ps.id')
            ->select('c.*', 'p.name as product_name', 'p.main_image', 'ps.title as post_title')
            ->where('c.user_id', $userId);

        if ($request->filled('type') && $request->input('type') !== 'all') {
            $query->where('c.comment_type', $request->input('type'));
        }

        $total = $query->count();
        $page = (int) $request->get('page', 1);
        $limit = (int) $request->get('limit', 10);
        $list = $query->orderBy('c.id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    // ---------------------------------------------------------------- 文章评论（前台）

    /** GET /api/v1/comments/post?post_id= — 文章评论列表（公开，仅显示已审核） */
    public function postList(Request $request)
    {
        $request->validate(['post_id' => 'required|integer']);

        $query = DB::table('product_comments as c')
            ->leftJoin('users as u', 'c.user_id', '=', 'u.id')
            ->select('c.id', 'c.post_id', 'c.content', 'c.reply', 'c.reply_at', 'c.created_at', 'u.nickname', 'u.avatar')
            ->where('c.post_id', $request->post_id)
            ->where('c.comment_type', 'post')
            ->where('c.is_show', 1);

        $total = $query->count();
        $page = (int) $request->get('page', 1);
        $limit = (int) $request->get('limit', 20);
        $list = $query->orderBy('c.id', 'desc')->offset(($page - 1) * $limit)->limit($limit)->get();

        return $this->success(['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit]);
    }

    /** POST /api/v1/comments/post —— 发表文章评论（需登录） */
    public function storePost(Request $request)
    {
        $validated = $request->validate([
            'post_id' => 'required|integer',
            'content' => 'required|string|min:2|max:1000',
        ]);

        $post = DB::table('posts')
            ->where('id', $validated['post_id'])
            ->whereNull('deleted_at')
            ->first();

        if (!$post) {
            return $this->error('内容不存在', 404);
        }
        if ((int) $post->status !== 1) {
            return $this->error('该内容尚未发布，不能评论', 422);
        }

        $userId = (int) $request->user()->id;

        // 防刷：同一用户对同一内容 60 秒内只能发一条
        $recent = DB::table('product_comments')
            ->where('user_id', $userId)
            ->where('post_id', $validated['post_id'])
            ->where('comment_type', 'post')
            ->where('created_at', '>=', now()->subSeconds(60))
            ->exists();

        if ($recent) {
            return $this->error('发言太频繁，请稍后再试', 429);
        }

        $id = DB::table('product_comments')->insertGetId([
            'user_id'      => $userId,
            'product_id'   => 0,
            'post_id'      => $validated['post_id'],
            'comment_type' => 'post',
            'order_id'     => 0,
            'rating'       => 0,
            'content'      => $validated['content'],
            'images'       => '[]',
            'is_show'      => 1,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        return $this->success(['id' => $id], '评论成功');
    }
}
