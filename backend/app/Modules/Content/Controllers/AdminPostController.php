<?php

namespace App\Modules\Content\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Content\BlockRegistry;
use App\Core\Content\BlockRenderer;
use App\Core\Content\MetaRepository;
use App\Core\Content\PdfExportService;
use App\Core\Content\PostTypeManager;
use App\Core\Content\RevisionDiff;
use App\Core\Content\RevisionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 后台内容管理（地基 G-05）
 *
 * 统一管理 post / page / 模块自定义类型，接口一套、表单按类型动态渲染。
 */
class AdminPostController extends BaseController
{
    /** GET /admin/posts?type=&status=&keyword=&page=1 */
    public function index(Request $request)
    {
        $query = $this->baseQuery($request);

        $pageSize = min(max((int) $request->input('page_size', 20), 1), 100);
        $total = (clone $query)->count();

        $rows = $query->orderByDesc('id')
            ->forPage((int) $request->input('page', 1), $pageSize)
            ->get();

        // 附带分类名
        $ids = $rows->pluck('id')->all();
        $termMap = [];
        if ($ids) {
            $rel = DB::table('term_relationships as r')
                ->join('terms as t', 't.id', '=', 'r.term_id')
                ->whereIn('r.post_id', $ids)
                ->get(['r.post_id', 't.id', 't.name', 't.taxonomy']);
            foreach ($rel as $item) {
                $termMap[$item->post_id][] = $item;
            }
        }

        // P-02：列表要如实告诉前端「这一行你能不能改/能不能删」，
        // 让按钮的显隐和后端的拦截是同一套判据，而不是点下去才 403。
        $uid = (int) (auth()->id() ?? 0);
        $canOthers = $this->can('edit_others_posts');
        $canDelete = $this->can('delete_posts');

        $list = $rows->map(function ($row) use ($termMap, $uid, $canOthers, $canDelete) {
            $item = (array) $row;
            $item['terms'] = $termMap[$row->id] ?? [];

            $ownOrFree = (int) $row->author_id === 0 || (int) $row->author_id === $uid;
            $item['can_edit'] = $canOthers || $ownOrFree;
            $item['can_delete'] = $item['can_edit'] && $canDelete;

            return $item;
        });

        return $this->success([
            'list'      => $list,
            'total'     => $total,
            'page'      => (int) $request->input('page', 1),
            'page_size' => $pageSize,
        ]);
    }

    /** GET /admin/posts/{id} */
    public function show(int $id)
    {
        $post = DB::table('posts')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        $termIds = DB::table('term_relationships')->where('post_id', $id)->pluck('term_id')->all();

        $row = (array) $post;
        // 结构化正文：给出解析后的块数组 + 原始 JSON，编辑器按 blocks 渲染
        $row['blocks'] = $this->decodeBlocks($row['content_blocks'] ?? null);
        $row['blocks_count'] = count($row['blocks']);

        // C-09：密码只回「有没有」，不回哈希，更不回明文
        $row['has_password'] = (string) ($row['password'] ?? '') !== '';
        unset($row['password']);

        return $this->success(array_merge($row, ['term_ids' => $termIds]));
    }

    /** POST /admin/posts */
    public function store(Request $request)
    {
        $data = $this->validated($request);
        if (is_string($data)) {
            return $this->error($data, 422);
        }

        // P-02：没有该类型的编辑能力就不能建（页面要 edit_pages，其余要 edit_posts）
        if (!$this->can($this->capFor((string) $data['post_type'], 'edit'))) {
            return $this->error('没有创建该类型内容的权限（缺少 ' . $this->capFor((string) $data['post_type'], 'edit') . '）', 403);
        }

        // 发布权限（W-09 / P-02）：没有 publish_posts(pages) 只能存草稿
        if ((int) $data['status'] === 1 && !$this->can($this->capFor((string) $data['post_type'], 'publish'))) {
            $data['status'] = 0;
        }

        $data['slug'] = $this->uniqueSlug($data['post_type'], $data['slug'] ?? '', $data['title']);
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $data['author_id'] = (int) (auth()->id() ?? 0);
        if ((int) $data['status'] === 1) {
            $data['published_at'] = $data['published_at'] ?? now();
        } elseif ((int) $data['status'] === 4) {
            $data['published_at'] = $data['published_at'] ?? now()->addHour();
        } else {
            $data['published_at'] = null;
        }

        $termIds = $data['term_ids'] ?? [];
        unset($data['term_ids']);

        $id = DB::table('posts')->insertGetId($data);
        $this->syncTerms($id, $termIds);

        // W-01：首版留档
        $created = DB::table('posts')->where('id', $id)->first();
        if ($created) {
            RevisionService::snapshot($id, $created, (int) (auth()->id() ?? 0), '初始版本');
        }

        return $this->success(['id' => $id, 'slug' => $data['slug']], '创建成功');
    }

    /** PUT /admin/posts/{id} */
    public function update(Request $request, int $id)
    {
        $post = DB::table('posts')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        // W-09：他人稿件需要 edit_others_posts；P-02：该类型还要有编辑能力
        if (!$this->canEditOthers($post)) {
            return $this->error('只能编辑自己创建的内容（缺少 edit_others_posts 权限）', 403);
        }
        if (!$this->can($this->capFor((string) $post->post_type, 'edit'))) {
            return $this->error('没有编辑该类型内容的权限（缺少 ' . $this->capFor((string) $post->post_type, 'edit') . '）', 403);
        }

        $data = $this->validated($request, $post);
        if (is_string($data)) {
            return $this->error($data, 422);
        }

        // W-09 / P-02：发布动作需要 publish_posts(pages)
        if (array_key_exists('status', $data) && (int) $data['status'] === 1
            && (int) $post->status !== 1
            && !$this->can($this->capFor((string) $post->post_type, 'publish'))) {
            return $this->error('没有发布权限（' . $this->capFor((string) $post->post_type, 'publish') . '）', 403);
        }

        // W-01：保存前给旧内容留一版
        RevisionService::snapshot($id, $post, (int) (auth()->id() ?? 0), '内容更新前');

        if (!empty($data['slug']) && $data['slug'] !== $post->slug) {
            $data['slug'] = $this->uniqueSlug($data['post_type'] ?? $post->post_type, $data['slug'], $data['title'] ?? $post->title, $id);
        }

        if (array_key_exists('status', $data)) {
            if ((int) $data['status'] === 1 && empty($post->published_at)) {
                $data['published_at'] = now();
            }
            // 定时发布：published_at 用请求传来的时间
            if ((int) $data['status'] === 4) {
                $data['published_at'] = $data['published_at'] ?? $post->published_at ?? now()->addHour();
            }
        }

        $termIds = $data['term_ids'] ?? null;
        unset($data['term_ids']);

        $data['updated_at'] = now();
        DB::table('posts')->where('id', $id)->update($data);

        if (is_array($termIds)) {
            DB::table('term_relationships')->where('post_id', $id)->delete();
            $this->syncTerms($id, $termIds);
        }

        // C-08：内容改过之后，它自己与别人的相关项都可能失效。
        // 这里只清自己的，下一次有人访问这页时按需重建（不在保存请求里做重计算）。
        app(\App\Core\Content\RelatedService::class)->invalidate($id);

        return $this->success(['id' => $id], '保存成功');
    }

    /**
     * DELETE /admin/posts/{id} —— 移入回收站（W-05）
     *
     * 同时写 status=3 与 deleted_at，兼容只认其中一种口径的旧代码。
     */
    public function destroy(int $id)
    {
        $post = DB::table('posts')->where('id', $id)->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        if (!$this->canEditOthers($post)) {
            return $this->error('只能删除自己创建的内容（缺少 edit_others_posts 权限）', 403);
        }
        if (!$this->can($this->capFor((string) $post->post_type, 'delete'))) {
            return $this->error('没有删除内容的权限（delete_posts）', 403);
        }

        DB::table('posts')->where('id', $id)->update([
            'status'     => 3,
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->success(null, '已移入回收站');
    }

    /** POST /admin/posts/{id}/restore —— 从回收站还原（W-05） */
    public function restore(int $id)
    {
        $post = DB::table('posts')->where('id', $id)->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }
        if ((int) $post->status !== 3 && $post->deleted_at === null) {
            return $this->error('该内容不在回收站', 422);
        }
        // P-02：还原等于重新可编辑，权限口径与编辑一致
        if (!$this->canEditOthers($post)) {
            return $this->error('只能还原自己创建的内容（缺少 edit_others_posts 权限）', 403);
        }

        DB::table('posts')->where('id', $id)->update([
            'status'     => 0,
            'deleted_at' => null,
            'updated_at' => now(),
        ]);

        return $this->success(['id' => $id, 'status' => 0], '已还原为草稿');
    }

    /** DELETE /admin/posts/{id}/force —— 彻底删除（W-05） */
    public function forceDelete(int $id)
    {
        $post = DB::table('posts')->where('id', $id)->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        // P-02：彻底删除是最重的一档，既要有 delete_posts，也不能越权删他人稿件
        if (!$this->canEditOthers($post)) {
            return $this->error('只能彻底删除自己创建的内容（缺少 edit_others_posts 权限）', 403);
        }
        if (!$this->can($this->capFor((string) $post->post_type, 'delete'))) {
            return $this->error('没有彻底删除内容的权限（delete_posts）', 403);
        }

        DB::transaction(function () use ($id) {
            DB::table('term_relationships')->where('post_id', $id)->delete();
            DB::table('post_revisions')->where('post_id', $id)->delete();
            DB::table('post_meta')->where('post_id', $id)->delete();
            DB::table('product_comments')->where('post_id', $id)->delete();
            DB::table('posts')->where('id', $id)->delete();
        });

        return $this->success(null, '已彻底删除');
    }

    // ------------------------------------------------------------------ 修订版本（W-01）

    /** GET /admin/posts/{id}/revisions */
    public function revisions(int $id)
    {
        if (!DB::table('posts')->where('id', $id)->exists()) {
            return $this->error('内容不存在', 404);
        }

        return $this->success(RevisionService::listFor($id));
    }

    /** GET /admin/posts/{id}/revisions/{revId} */
    public function revisionShow(int $id, int $revId)
    {
        $rev = RevisionService::find($id, $revId);
        if (!$rev) {
            return $this->error('版本不存在', 404);
        }

        return $this->success($rev);
    }

    /**
     * GET /admin/posts/{id}/revisions/{revId}/diff?against=current|{revId}
     *
     * 默认拿这一版和「当前内容」比；传 against=<revId> 则是两版之间比。
     * 方向固定为「旧 → 新」，所以前端不用管谁前谁后。
     */
    public function revisionDiff(Request $request, int $id, int $revId)
    {
        $rev = RevisionService::find($id, $revId);
        if (!$rev) {
            return $this->error('版本不存在', 404);
        }

        $against = (string) $request->input('against', 'current');

        if ($against === 'current') {
            $target = DB::table('posts')->where('id', $id)->first();
            $targetLabel = '当前内容';
        } else {
            $target = RevisionService::find($id, (int) $against);
            $targetLabel = 'r' . (int) $against;
        }

        if (!$target) {
            return $this->error('对比目标不存在', 404);
        }

        return $this->success([
            'from' => 'r' . $rev->revision_no,
            'to' => $targetLabel,
            'created_at' => (string) ($rev->created_at ?? ''),
            'diff' => RevisionDiff::between($rev, $target),
        ]);
    }

    /** POST /admin/posts/{id}/revisions/{revId}/restore */
    public function revisionRestore(Request $request, int $id, int $revId)
    {
        $post = DB::table('posts')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }
        if (!$this->canEditOthers($post)) {
            return $this->error('只能回滚自己创建的内容', 403);
        }

        $result = RevisionService::restore($id, $revId, (int) (auth()->id() ?? 0));
        if (!$result['changed']) {
            return $this->error('版本不存在或内容未变化', 422);
        }

        return $this->success($result, '已回滚到该版本');
    }

    // ------------------------------------------------------------------ 元数据（W-02）

    /** GET /admin/posts/{id}/meta */
    public function meta(int $id)
    {
        return $this->success(app(MetaRepository::class)->get('post', $id));
    }

    /** PUT /admin/posts/{id}/meta  body: { key: value, ... } */
    public function metaUpdate(Request $request, int $id)
    {
        if (!DB::table('posts')->where('id', $id)->exists()) {
            return $this->error('内容不存在', 404);
        }

        $pairs = (array) $request->all();
        unset($pairs['_token']);

        app(MetaRepository::class)->sync('post', $id, $pairs);

        return $this->success(app(MetaRepository::class)->get('post', $id), '已保存');
    }

    /** DELETE /admin/posts/{id}/meta/{key} */
    public function metaDelete(int $id, string $key)
    {
        app(MetaRepository::class)->delete('post', $id, $key);

        return $this->success(null, '已删除');
    }

    // ------------------------------------------------------------------ 导出（W-11）

    /** GET /admin/posts/export?type=post —— CSV 导出 */
    public function export(Request $request)
    {
        $rows = $this->baseQuery($request)
            ->orderBy('id')
            ->limit(20000)
            ->get(['id', 'post_type', 'title', 'slug', 'summary', 'status', 'views', 'published_at', 'created_at']);

        $filename = 'posts-' . ($request->input('type') ?: 'all') . '-' . date('YmdHis') . '.csv';

        $callback = function () use ($rows) {
            $out = fopen('php://output', 'w');
            // BOM，Excel 打开中文不乱码
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', '类型', '标题', '别名', '摘要', '状态', '浏览量', '发布时间', '创建时间']);
            $statusMap = [0 => '草稿', 1 => '已发布', 2 => '待审核', 3 => '回收站', 4 => '定时', 5 => '私有'];
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->id, $r->post_type, $r->title, $r->slug, $r->summary,
                    $statusMap[(int) $r->status] ?? $r->status,
                    $r->views, $r->published_at, $r->created_at,
                ]);
            }
            fclose($out);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** GET /admin/post-types —— 供后台表单按类型渲染 */
    public function types()
    {
        return $this->success(app(PostTypeManager::class)->types());
    }

    // ------------------------------------------------------------ 内容块 / PDF

    /** GET /admin/blocks —— 块注册表（后台插入器按此渲染表单，不硬编码块类型） */
    public function blocks()
    {
        return $this->success([
            'version' => (int) config('blocks.version', 1),
            'groups'  => BlockRegistry::groups(),
            'blocks'  => BlockRegistry::registry(),
        ]);
    }

    /** GET /admin/posts/{id}/pdf —— 内容导出 PDF（打样单/报价单） */
    public function pdf(Request $request, int $id)
    {
        $post = DB::table('posts')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        $row = (array) $post;
        $blocks = $this->decodeBlocks($row['content_blocks'] ?? null);

        try {
            $service = app(PdfExportService::class);
            $path = $service->fromPost($row, $blocks, [
                'base_url' => rtrim((string) config('app.url'), '/'),
                'doc_name' => (string) $request->input('doc_name', '图案资料'),
            ]);
        } catch (\Throwable $e) {
            return $this->error('PDF 生成失败：' . $e->getMessage(), 500);
        }

        $filename = Str::slug((string) $row['title']) ?: ('post-' . $id);
        $filename .= '-' . date('Ymd') . '.pdf';

        return response()->download($path, $filename, ['Content-Type' => 'application/pdf'])
            ->deleteFileAfterSend(true);
    }

    /** content_blocks 列 → 块数组（兼容 null / JSON 字符串 / 数组） */
    protected function decodeBlocks($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    // ------------------------------------------------------------------ 分类

    /** GET /admin/terms?taxonomy=post_category */
    public function terms(Request $request)
    {
        $taxonomy = (string) $request->input('taxonomy', 'post_category');

        return $this->success(
            DB::table('terms')->where('taxonomy', $taxonomy)->orderBy('sort')->orderBy('id')->get()
        );
    }

    /** POST /admin/terms */
    public function termStore(Request $request)
    {
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            return $this->error('分类名称必填', 422);
        }

        $taxonomy = (string) $request->input('taxonomy', 'post_category');
        $slug = trim((string) $request->input('slug', ''));
        if ($slug === '') {
            $slug = Str::slug($name) ?: 'term-' . substr(md5($name . microtime()), 0, 8);
        }

        if (DB::table('terms')->where('taxonomy', $taxonomy)->where('slug', $slug)->exists()) {
            return $this->error('该标识已存在', 422);
        }

        $id = DB::table('terms')->insertGetId([
            'taxonomy'    => $taxonomy,
            'parent_id'   => (int) $request->input('parent_id', 0),
            'name'        => $name,
            'slug'        => $slug,
            'description' => $request->input('description'),
            'icon'        => $request->input('icon'),
            'sort'        => (int) $request->input('sort', 0),
            'count'       => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return $this->success(['id' => $id, 'slug' => $slug], '创建成功');
    }

    /** PUT /admin/terms/{id} */
    public function termUpdate(Request $request, int $id)
    {
        $term = DB::table('terms')->where('id', $id)->first();
        if (!$term) {
            return $this->error('分类不存在', 404);
        }

        $data = [];
        foreach (['name', 'slug', 'description', 'icon'] as $field) {
            if ($request->filled($field)) {
                $data[$field] = (string) $request->input($field);
            }
        }
        foreach (['parent_id', 'sort'] as $field) {
            if ($request->filled($field)) {
                $data[$field] = (int) $request->input($field);
            }
        }

        if (!empty($data['slug']) && $data['slug'] !== $term->slug) {
            $dup = DB::table('terms')
                ->where('taxonomy', $term->taxonomy)
                ->where('slug', $data['slug'])
                ->where('id', '!=', $id)
                ->exists();
            if ($dup) {
                return $this->error('该标识已存在', 422);
            }
        }

        $data['updated_at'] = now();
        DB::table('terms')->where('id', $id)->update($data);

        return $this->success(['id' => $id], '保存成功');
    }

    /** DELETE /admin/terms/{id} */
    public function termDestroy(int $id)
    {
        $term = DB::table('terms')->where('id', $id)->first();
        if (!$term) {
            return $this->error('分类不存在', 404);
        }

        if (DB::table('terms')->where('parent_id', $id)->exists()) {
            return $this->error('该分类下还有子分类，不能删除', 422);
        }

        DB::table('term_relationships')->where('term_id', $id)->delete();
        DB::table('terms')->where('id', $id)->delete();

        return $this->success(null, '已删除');
    }

    /**
     * POST /admin/terms/{id}/convert
     *
     * 分类 ↔ 标签 互转（taxonomy 迁移），关联文章原样保留。
     * 目标类型下已有同 slug 时自动合并：关联迁到已有项、子项改挂过去、旧项删除。
     * 带子项的项不允许转标签（标签无层级），避免父子关系跨类型错乱。
     */
    public function termConvert(Request $request, int $id)
    {
        $term = DB::table('terms')->where('id', $id)->first();
        if (!$term) {
            return $this->error('分类不存在', 404);
        }

        $target = (string) $request->input('taxonomy', '');
        if (!in_array($target, ['post_category', 'post_tag', 'product_cat'], true)) {
            return $this->error('目标类型不合法', 422);
        }
        if ($target === $term->taxonomy) {
            return $this->error('目标类型与当前相同', 422);
        }

        if ($target === 'post_tag' && DB::table('terms')->where('parent_id', $id)->exists()) {
            return $this->error('该项下还有子项，请先处理子项再转标签', 422);
        }

        $dup = DB::table('terms')
            ->where('taxonomy', $target)
            ->where('slug', $term->slug)
            ->where('id', '!=', $id)
            ->first();

        if ($dup) {
            $this->moveTermRelations($id, (int) $dup->id);

            DB::table('terms')->where('parent_id', $id)->update([
                'parent_id'  => $dup->id,
                'updated_at' => now(),
            ]);

            DB::table('terms')->where('id', $id)->delete();
            $this->refreshTermCount((int) $dup->id);

            return $this->success(['id' => (int) $dup->id, 'merged' => true], '已合并到同名项');
        }

        $data = ['taxonomy' => $target, 'updated_at' => now()];
        if ($target === 'post_tag') {
            $data['parent_id'] = 0;
        }

        DB::table('terms')->where('id', $id)->update($data);
        $this->refreshTermCount($id);

        return $this->success(['id' => $id, 'merged' => false], '已转换');
    }

    /** 把 source 的关联整体迁到 target；同一篇已挂在 target 上的先删掉，避免主键冲突 */
    protected function moveTermRelations(int $source, int $target): void
    {
        $postIds = DB::table('term_relationships')->where('term_id', $source)->pluck('post_id')->all();

        foreach ($postIds as $postId) {
            $exists = DB::table('term_relationships')
                ->where('term_id', $target)
                ->where('post_id', $postId)
                ->exists();

            if ($exists) {
                DB::table('term_relationships')->where('term_id', $source)->where('post_id', $postId)->delete();
            }
        }

        DB::table('term_relationships')->where('term_id', $source)->update(['term_id' => $target]);
    }

    protected function refreshTermCount(int $termId): void
    {
        DB::table('terms')->where('id', $termId)->update([
            'count'      => DB::table('term_relationships')->where('term_id', $termId)->count(),
            'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ 内部

    /**
     * 列表查询条件统一出口（列表与导出共用）
     *
     * 回收站口径（W-05）：显式传 status=3 才查回收站；默认一律排除回收站内容，
     * 兼容历史上只写 deleted_at、没写 status=3 的行。
     */
    protected function baseQuery(Request $request)
    {
        $query = DB::table('posts');
        $status = $request->filled('status') ? (int) $request->input('status') : null;

        if ($status === 3) {
            $query->where(function ($q) {
                $q->where('status', 3)->orWhereNotNull('deleted_at');
            });
        } else {
            $query->whereNull('deleted_at');
            if ($status !== null) {
                $query->where('status', $status);
            } else {
                $query->where('status', '!=', 3);
            }
        }

        if ($type = $request->input('type')) {
            $query->where('post_type', $type);
        }

        if ($kw = trim((string) $request->input('keyword', ''))) {
            $query->where(function ($q) use ($kw) {
                $q->where('title', 'like', '%' . $kw . '%')
                    ->orWhere('slug', 'like', '%' . $kw . '%');
            });
        }

        return $query;
    }

    /** 当前管理员是否具备某项能力（W-09）；超管与无 role 的旧账号放行 */
    protected function can(string $cap): bool
    {
        $uid = (int) (auth()->id() ?? 0);
        if (!$uid) {
            return false;
        }

        $roleId = (int) (DB::table('admins')->where('id', $uid)->value('role_id') ?? 0);
        if ($roleId === 1) {
            return true;
        }

        return app(\App\Core\Permission\CapabilityService::class)->has($roleId, $cap);
    }

    /**
     * 类型对应的能力名（P-02）
     *
     * 双套 cap：页面走 *_pages，文章、自定义类型、
     * 商品（都挂在内容骨架上）走 *_posts。这样给客服只发 edit_posts 时，
     * 他写得了文章却建不了页面，粒度是真能用的。
     */
    protected function capFor(string $type, string $action = 'edit'): string
    {
        $isPage = $type === 'page';

        return match ($action) {
            'publish' => $isPage ? 'publish_pages' : 'publish_posts',
            'delete'  => 'delete_posts',
            default   => $isPage ? 'edit_pages' : 'edit_posts',
        };
    }

    /** 他人稿件保护：作者为空或本人时不拦，否则要 edit_others_posts */
    protected function canEditOthers(object $post): bool
    {
        $authorId = (int) ($post->author_id ?? 0);
        $uid = (int) (auth()->id() ?? 0);

        if ($authorId === 0 || $authorId === $uid) {
            return true;
        }

        return $this->can('edit_others_posts');
    }

    /** @return array|string 校验通过返回数据，失败返回错误信息 */
    protected function validated(Request $request, $existing = null)
    {
        $isCreate = $existing === null;

        $title = trim((string) $request->input('title', $existing->title ?? ''));
        if ($title === '') {
            return '标题必填';
        }

        $type = (string) $request->input('post_type', $existing->post_type ?? 'post');
        if (!app(PostTypeManager::class)->has($type)) {
            return '未知的内容类型：' . $type;
        }

        $status = $request->has('status') ? (int) $request->input('status') : (int) ($existing->status ?? 0);
        // W-03：0 草稿 / 1 已发布 / 2 待审核 / 3 回收站 / 4 定时发布 / 5 私有
        if (!in_array($status, [0, 1, 2, 3, 4, 5], true)) {
            return '状态不合法';
        }

        $data = [
            'post_type'       => $type,
            'title'           => $title,
            'slug'            => (string) $request->input('slug', $existing->slug ?? ''),
            'summary'         => $request->input('summary', $existing->summary ?? null),
            'content'         => $request->input('content', $existing->content ?? null),
            'status'          => $status,
            'sort'            => (int) $request->input('sort', $existing->sort ?? 0),
            'is_top'          => (int) $request->input('is_top', $existing->is_top ?? 0),
            'parent_id'       => (int) $request->input('parent_id', $existing->parent_id ?? 0),
            'seo_title'       => $request->input('seo_title', $existing->seo_title ?? null),
            'seo_keywords'    => $request->input('seo_keywords', $existing->seo_keywords ?? null),
            'seo_description' => $request->input('seo_description', $existing->seo_description ?? null),
        ];

        // C-09：访问密码。
        //  - 不传 password 字段：保持原值（老客户端不受影响）
        //  - 传空串：清除密码
        //  - 传明文：哈希后存，库里永不出现明文
        //  - 传 __keep__：显式表示「不改」
        if ($request->has('password')) {
            $pwd = (string) $request->input('password');
            if ($pwd === '__keep__') {
                // 不动
            } elseif ($pwd === '') {
                $data['password'] = null;
            } else {
                $data['password'] = password_hash($pwd, PASSWORD_DEFAULT);
            }
        }

        // ===== 结构化正文（content_blocks） =====
        // 约定：请求里出现 blocks 或 content_blocks 才动结构化正文；
        // 只传 content 的老客户端行为完全不变（向后兼容）。
        if ($request->has('blocks') || $request->has('content_blocks')) {
            $input = $request->has('blocks') ? $request->input('blocks') : $request->input('content_blocks');
            $result = BlockRegistry::validate($input);
            if (!empty($result['errors'])) {
                return '内容块校验失败：' . json_encode($result['errors'], JSON_UNESCAPED_UNICODE);
            }
            if (!empty($result['rejected'])) {
                return '存在未注册的内容块：' . json_encode(array_column($result['rejected'], 'type'), JSON_UNESCAPED_UNICODE);
            }
            $blocks = $result['blocks'];
            $data['content_blocks'] = $blocks ? json_encode($blocks, JSON_UNESCAPED_UNICODE) : null;
            // content 由渲染器写回，保证旧前台、SEO、检索仍有内容；显式传了 content 则以 blocks 为准
            $data['content'] = $blocks
                ? BlockRenderer::render($blocks, ['base_url' => rtrim((string) config('app.url'), '/')])
                : ($request->input('content') ?? null);
        }

        // 定时发布时间
        if ($request->filled('published_at')) {
            $data['published_at'] = $request->input('published_at');
        }
        if ($status === 4) {
            if (empty($data['published_at']) && empty($existing->published_at)) {
                return '定时发布需要填写发布时间';
            }
            if (!empty($data['published_at']) && strtotime((string) $data['published_at']) <= time()) {
                return '定时发布时间必须晚于当前时间';
            }
        }

        if ($request->has('term_ids')) {
            $data['term_ids'] = array_map('intval', (array) $request->input('term_ids', []));
        } elseif ($isCreate) {
            $data['term_ids'] = [];
        }

        if ($request->has('cover_media_id')) {
            $data['cover_media_id'] = (int) $request->input('cover_media_id') ?: null;
        }

        return $data;
    }

    protected function uniqueSlug(string $type, string $slug, string $title, ?int $ignoreId = null): string
    {
        $slug = trim($slug);
        if ($slug === '') {
            $slug = Str::slug($title);
        }
        if ($slug === '' || preg_match('/^\d+$/', $slug) || mb_strlen($slug) < 2) {
            $slug = $type . '-' . substr(md5($title . microtime()), 0, 8);
        }

        $base = $slug;
        $i = 2;
        while (true) {
            $q = DB::table('posts')->where('post_type', $type)->where('slug', $slug);
            if ($ignoreId) {
                $q->where('id', '!=', $ignoreId);
            }
            if (!$q->exists()) {
                return $slug;
            }
            $slug = $base . '-' . $i;
            $i++;
        }
    }

    protected function syncTerms(int $postId, array $termIds): void
    {
        if (!$termIds) {
            return;
        }

        $valid = DB::table('terms')->whereIn('id', $termIds)->pluck('id')->all();
        foreach ($valid as $termId) {
            DB::table('term_relationships')->insertOrIgnore([
                'term_id'    => $termId,
                'post_id'    => $postId,
                'created_at' => now(),
            ]);
            DB::table('terms')->where('id', $termId)->update([
                'count'      => DB::table('term_relationships')->where('term_id', $termId)->count(),
                'updated_at' => now(),
            ]);
        }
    }
}
