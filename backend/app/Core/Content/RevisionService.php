<?php

namespace App\Core\Content;

use Illuminate\Support\Facades\DB;

/**
 * 内容修订版本服务（W-01）
 *
 * 口径：每次内容发生实质变化，先把**变化前**的正文留一版；
 * 回滚时同样先给当前内容留一版，保证"回滚"本身也可回滚。
 *
 * 只比较会影响阅读与 SEO 的字段，避免 sort/is_top 这类微调刷出版本噪音。
 */
class RevisionService
{
    /** 参与版本比较与快照的字段 */
    private const FIELDS = [
        'title', 'summary', 'content',
        'seo_title', 'seo_keywords', 'seo_description',
    ];

    /**
     * 给当前 post 快照一版。
     *
     * @param int    $postId
     * @param object $post       当前 posts 行（更新前的值）
     * @param int    $authorId   操作人 admin id
     * @param string $note
     * @return int|null 新版本号；内容与上一版完全相同则不落版本
     */
    public static function snapshot(int $postId, object $post, int $authorId = 0, string $note = ''): ?int
    {
        $last = DB::table('post_revisions')->where('post_id', $postId)->orderByDesc('revision_no')->first();

        $payload = self::payload($post);

        if ($last) {
            $same = true;
            foreach (self::FIELDS as $f) {
                if ((string) ($last->{$f} ?? '') !== (string) ($payload[$f] ?? '')) {
                    $same = false;
                    break;
                }
            }
            if ($same) {
                return null;
            }
        }

        $no = ($last->revision_no ?? 0) + 1;

        DB::table('post_revisions')->insert(array_merge($payload, [
            'post_id'     => $postId,
            'revision_no' => $no,
            'author_id'   => $authorId,
            'note'        => mb_substr($note, 0, 100),
            'created_at'  => now(),
        ]));

        return $no;
    }

    /** 列表（不含正文，避免列表过重） */
    public static function listFor(int $postId, int $limit = 50): array
    {
        return DB::table('post_revisions')
            ->where('post_id', $postId)
            ->orderByDesc('revision_no')
            ->limit($limit)
            ->get(['id', 'post_id', 'revision_no', 'title', 'status', 'author_id', 'note', 'created_at'])
            ->map(function ($r) {
                $row = (array) $r;
                $row['author'] = $row['author_id']
                    ? (DB::table('admins')->where('id', $row['author_id'])->value('username') ?: '')
                    : '系统';
                return $row;
            })
            ->all();
    }

    public static function find(int $postId, int $revisionId): ?object
    {
        return DB::table('post_revisions')
            ->where('post_id', $postId)
            ->where('id', $revisionId)
            ->first();
    }

    /**
     * 回滚到指定版本。
     *
     * @return array{changed:bool,revision_no:int|null}
     */
    public static function restore(int $postId, int $revisionId, int $authorId = 0): array
    {
        $rev = self::find($postId, $revisionId);
        if (!$rev) {
            return ['changed' => false, 'revision_no' => null];
        }

        $current = DB::table('posts')->where('id', $postId)->first();
        if (!$current) {
            return ['changed' => false, 'revision_no' => null];
        }

        // 先把当前内容留一版，再覆盖
        $no = self::snapshot($postId, $current, $authorId, '回滚前快照：r' . $rev->revision_no);

        $update = [];
        foreach (self::FIELDS as $f) {
            if (property_exists($rev, $f)) {
                $update[$f] = $rev->{$f};
            }
        }
        $update['updated_at'] = now();

        DB::table('posts')->where('id', $postId)->update($update);

        return ['changed' => true, 'revision_no' => $no];
    }

    /** 删帖时清掉它的历史版本 */
    public static function purge(int $postId): void
    {
        DB::table('post_revisions')->where('post_id', $postId)->delete();
    }

    private static function payload(object $post): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $out[$f] = $post->{$f} ?? null;
        }
        $out['status'] = (int) ($post->status ?? 0);

        return $out;
    }
}
