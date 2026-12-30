<?php

namespace App\Core\Content;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 自动相关（C-08）
 *
 * 常见的相关内容算法是「同分类取最新」，
 * 结果就是每篇文章下面都是同样几篇。这里按三个可解释的信号打分，并把依据写进
 * basis 列，后台/前台都能说清「为什么推荐它」：
 *
 *   taxonomy  同分类/同标签，每个共同项 3 分（最强信号）
 *   同类型    同为文章或同为花型，1 分（避免文章下推商品）
 *   field     可筛选数字字段越接近分越高，最多 2 分（花型的花宽、色数这类）
 *
 * 结果写进 post_relations，读取时只走索引；内容更新时按需重建。
 */
class RelatedService
{
    /** 参与相似度计算的字段数上限，防止字段多时把 CPU 吃光 */
    protected const FIELD_LIMIT = 4;

    /** 候选池上限 */
    protected const CANDIDATE_LIMIT = 200;

    public function __construct(protected FieldFilter $filter)
    {
    }

    /** 取相关内容：先读物化表，没有就建一次 */
    public function for(object $post, int $limit = 4): array
    {
        $postId = (int) $post->id;

        if (!Schema::hasTable('post_relations')) {
            return [];
        }

        $ids = DB::table('post_relations')
            ->where('post_id', $postId)
            ->orderByDesc('score')
            ->limit($limit)
            ->pluck('related_id')
            ->all();

        if ($ids === []) {
            $this->rebuild($postId);
            $ids = DB::table('post_relations')
                ->where('post_id', $postId)
                ->orderByDesc('score')
                ->limit($limit)
                ->pluck('related_id')
                ->all();
        }

        if ($ids === []) {
            return [];
        }

        $rows = DB::table('posts')
            ->whereIn('id', $ids)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->get(['id', 'title', 'slug', 'post_type', 'summary', 'published_at', 'cover_media_id'])
            ->keyBy('id');

        // 保持打分顺序
        $out = [];
        foreach ($ids as $id) {
            if (isset($rows[$id])) {
                $out[] = $rows[$id];
            }
        }

        return $out;
    }

    /**
     * 重建某条内容的相关项
     *
     * @return int 写入条数
     */
    public function rebuild(int $postId, int $limit = 8): int
    {
        if (!Schema::hasTable('post_relations')) {
            return 0;
        }

        $post = DB::table('posts')->where('id', $postId)->whereNull('deleted_at')
            ->first(['id', 'post_type']);
        if (!$post) {
            return 0;
        }

        $terms = DB::table('term_relationships')->where('post_id', $postId)->pluck('term_id')->all();

        $scores = [];   // id => [score, basis[]]

        // 1) 分类法重合
        if ($terms !== []) {
            $shared = DB::table('term_relationships as r')
                ->join('posts as p', 'p.id', '=', 'r.post_id')
                ->whereIn('r.term_id', $terms)
                ->where('r.post_id', '<>', $postId)
                ->where('p.status', 1)
                ->whereNull('p.deleted_at')
                ->select('r.post_id', DB::raw('count(*) as shared'))
                ->groupBy('r.post_id')
                ->limit(self::CANDIDATE_LIMIT)
                ->get();

            foreach ($shared as $row) {
                $id = (int) $row->post_id;
                $scores[$id] = [3 * (int) $row->shared, ['tax:' . (int) $row->shared]];
            }
        }

        // 2) 候选池：同类型最近的若干条（保证冷启动也有结果）
        $sameType = DB::table('posts')
            ->where('post_type', $post->post_type)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->where('id', '<>', $postId)
            ->orderByDesc('published_at')
            ->limit(self::CANDIDATE_LIMIT)
            ->pluck('id')
            ->all();

        foreach ($sameType as $id) {
            $id = (int) $id;
            if (!isset($scores[$id])) {
                $scores[$id] = [1, ['type']];
            } else {
                $scores[$id][0] += 1;
                $scores[$id][1][] = 'type';
            }
        }

        // 3) 字段相近：只比可筛选的数字字段，差距按比例衰减
        $this->addFieldScores($post, array_keys($scores), $scores);

        if ($scores === []) {
            DB::table('post_relations')->where('post_id', $postId)->delete();

            return 0;
        }

        uasort($scores, fn ($a, $b) => $b[0] <=> $a[0]);
        $top = array_slice($scores, 0, $limit, true);

        DB::table('post_relations')->where('post_id', $postId)->delete();

        $now = now();
        $rows = [];
        foreach ($top as $id => [$score, $basis]) {
            $rows[] = [
                'post_id' => $postId,
                'related_id' => (int) $id,
                'score' => round($score, 3),
                'basis' => mb_substr(implode(',', array_unique($basis)), 0, 255),
                'built_at' => $now,
            ];
        }

        if ($rows !== []) {
            DB::table('post_relations')->insert($rows);
        }

        return count($rows);
    }

    /** 把数字字段的接近度加到候选分上（最多 2 分） */
    protected function addFieldScores(object $post, array $candidateIds, array &$scores): void
    {
        $defs = array_slice($this->filter->sortDefs((string) $post->post_type), 0, self::FIELD_LIMIT, true);
        if ($defs === [] || $candidateIds === []) {
            return;
        }

        $keys = [];
        foreach ($defs as $key => $def) {
            if (in_array($def['type'] ?? '', ['number', 'computed'], true)) {
                $keys[] = $key;
            }
        }
        if ($keys === []) {
            return;
        }

        $meta = DB::table('post_meta')
            ->whereIn('post_id', array_merge([(int) $post->id], $candidateIds))
            ->whereIn('meta_key', $keys)
            ->get(['post_id', 'meta_key', 'meta_value']);

        $byPost = [];
        foreach ($meta as $m) {
            $byPost[(int) $m->post_id][(string) $m->meta_key] = (float) $m->meta_value;
        }

        $mine = $byPost[(int) $post->id] ?? [];
        if ($mine === []) {
            return;
        }

        foreach ($candidateIds as $cid) {
            $cid = (int) $cid;
            $theirs = $byPost[$cid] ?? [];
            $sum = 0.0;
            $n = 0;
            foreach ($keys as $k) {
                if (!isset($mine[$k], $theirs[$k])) {
                    continue;
                }
                $a = $mine[$k];
                $b = $theirs[$k];
                $denom = max(1.0, abs($a), abs($b));
                $sum += 1 - min(1.0, abs($a - $b) / $denom);
                $n++;
            }
            if ($n === 0) {
                continue;
            }
            // 平均相似度 0..1，折算最多 2 分
            $bonus = 2 * ($sum / $n);
            $scores[$cid][0] += $bonus;
            $scores[$cid][1][] = 'field:' . round($bonus, 2);
        }
    }

    /** 批量重建（命令用） */
    public function rebuildAll(int $chunk = 200): int
    {
        $n = 0;
        DB::table('posts')->where('status', 1)->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById($chunk, function ($rows) use (&$n) {
                foreach ($rows as $row) {
                    $n += $this->rebuild((int) $row->id) > 0 ? 1 : 0;
                }
            });

        return $n;
    }

    /** 内容变更后清掉相关项，下次访问自动重建 */
    public function invalidate(int $postId): void
    {
        if (!Schema::hasTable('post_relations')) {
            return;
        }
        DB::table('post_relations')->where('post_id', $postId)->delete();
    }
}
