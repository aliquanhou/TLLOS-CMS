<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 把历史 articles / article_categories 收编进 posts / terms（地基 G-05）
 *
 *  - 文章分类 → terms(taxonomy=post_category)
 *  - 关于我们/帮助中心/用户协议/隐私政策 → posts(post_type=page)
 *  - 其余 → posts(post_type=post)
 *  - 幂等：按 meta.legacy_id 判重，重复执行不产生重复内容
 */
class MigrateLegacyContent extends Command
{
    protected $signature = 'content:migrate-legacy {--dry : 只统计不写库}';

    protected $description = '把旧 articles/article_categories 收编进统一内容表 posts/terms';

    /** 这些分类名被视为「页面」而非「文章」 */
    protected array $pageCategories = ['about', 'help', 'user_agreement', 'privacy_policy'];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry');
        $articles = DB::table('articles')->whereNull('deleted_at')->orderBy('id')->get();

        if ($articles->isEmpty()) {
            $this->warn('articles 表为空，无需迁移。');

            return self::SUCCESS;
        }

        // 1. 按 category_name 收集分类（页面类不建分类）
        $termNames = [];
        foreach ($articles as $a) {
            $name = trim((string) ($a->category_name ?? ''));
            if ($name !== '' && !in_array($name, $this->pageCategories, true)) {
                $termNames[$name] = true;
            }
        }

        $this->info('待迁移：' . $articles->count() . ' 条内容，' . count($termNames) . ' 个分类');
        if ($dry) {
            foreach (array_keys($termNames) as $n) {
                $this->line('  分类：' . $n);
            }

            return self::SUCCESS;
        }

        $createdTerms = 0;
        $createdPosts = 0;
        $skipped = 0;
        $relations = 0;

        DB::beginTransaction();
        try {
            // 2. 建 terms
            $termMap = [];
            foreach (array_keys($termNames) as $name) {
                $slug = $this->makeSlug($name);
                $existing = DB::table('terms')
                    ->where('taxonomy', 'post_category')
                    ->where(function ($q) use ($name, $slug) {
                        $q->where('name', $name)->orWhere('slug', $slug);
                    })
                    ->first();

                if ($existing) {
                    $termMap[$name] = (int) $existing->id;
                    continue;
                }

                $termId = DB::table('terms')->insertGetId([
                    'taxonomy'    => 'post_category',
                    'parent_id'   => 0,
                    'name'        => $name,
                    'slug'        => $slug,
                    'description' => null,
                    'sort'        => 0,
                    'count'       => 0,
                    'created_at'  => now(),
                    'updated_at'  => now(),
                ]);
                $termMap[$name] = $termId;
                $createdTerms++;
            }

            // 3. 建 posts
            foreach ($articles as $a) {
                $legacyId = (int) $a->id;

                $exists = DB::table('posts')
                    ->where('meta->legacy_id', $legacyId)
                    ->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $catName = trim((string) ($a->category_name ?? ''));
                $isPage = in_array($catName, $this->pageCategories, true);
                $type = $isPage ? 'page' : 'post';

                $slug = $this->uniqueSlug($type, $isPage ? $catName : $a->title, $legacyId);

                $postId = DB::table('posts')->insertGetId([
                    'post_type'        => $type,
                    'title'            => (string) $a->title,
                    'slug'             => $slug,
                    'summary'          => $a->summary,
                    'content'          => $a->content,
                    'cover_media_id'   => null,
                    'author_id'        => 0,
                    'parent_id'        => 0,
                    'status'           => (int) $a->status === 1 ? 1 : 0,
                    'is_top'           => 0,
                    'sort'             => (int) ($a->sort ?? 0),
                    'views'            => (int) ($a->views ?? 0),
                    'seo_title'        => null,
                    'seo_keywords'     => null,
                    'seo_description'  => null,
                    'meta'             => json_encode([
                        'legacy_id'          => $legacyId,
                        'legacy_author'      => $a->author ?? null,
                        'legacy_source'      => $a->source ?? null,
                        'legacy_category_id' => $a->category_id ?? null,
                        'legacy_cover'       => $a->cover_image ?? null,
                    ], JSON_UNESCAPED_UNICODE),
                    'published_at'     => $a->created_at,
                    'created_at'       => $a->created_at,
                    'updated_at'       => $a->updated_at ?? $a->created_at,
                ]);
                $createdPosts++;

                // 4. 关联分类
                if ($catName !== '' && isset($termMap[$catName])) {
                    DB::table('term_relationships')->insertOrIgnore([
                        'term_id'    => $termMap[$catName],
                        'post_id'    => $postId,
                        'created_at' => now(),
                    ]);
                    $relations++;
                }
            }

            // 5. 回填 terms.count
            foreach ($termMap as $termId) {
                $c = DB::table('term_relationships')->where('term_id', $termId)->count();
                DB::table('terms')->where('id', $termId)->update(['count' => $c]);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('迁移失败：' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("完成：新增 terms {$createdTerms}，新增 posts {$createdPosts}，关联 {$relations}，跳过（已存在）{$skipped}");
        $this->line('posts 总数：' . DB::table('posts')->count());
        foreach (['post', 'page'] as $t) {
            $this->line("  {$t}：" . DB::table('posts')->where('post_type', $t)->count());
        }

        return self::SUCCESS;
    }

    /** 中文名转不了 slug，用 md5 短码兜底 */
    protected function makeSlug(string $name): string
    {
        $slug = Str::slug($name);
        if ($slug === '') {
            $slug = 'term-' . substr(md5($name), 0, 8);
        }

        return $slug;
    }

    protected function uniqueSlug(string $type, string $title, int $legacyId): string
    {
        $slug = Str::slug((string) $title);

        // 中文标题经 Str::slug 后常只剩空串或纯数字（如「...2026年...」→「2026」），
        // 这类 slug 无意义且易冲突，统一退回 {type}-{legacy_id}
        if ($slug === '' || preg_match('/^\d+$/', $slug) || mb_strlen($slug) < 2) {
            $slug = $type . '-' . $legacyId;
        }

        $base = $slug;
        $i = 1;
        while (DB::table('posts')->where('post_type', $type)->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $legacyId . ($i > 1 ? '-' . $i : '');
            $i++;
        }

        return $slug;
    }
}
