<?php

namespace App\Core\Theme;

use Illuminate\Support\Facades\View;
use Throwable;

/**
 * 模板层级解析（2026-12-26）
 *
 *
 * 「按候选链逐个试，第一个存在的就是答案」。这里把它做成一个可复用的解析器：
 *
 *   resolve([...候选视图名...])  →  第一个真实存在的视图名
 *   locate('content.single')     →  实际落盘的绝对路径（用于后台/调试显示到底用了哪个模板）
 *
 * 优先级由 ThemeServiceProvider 保证：当前主题的 views 目录被 prepend 到 View Finder，
 * 所以同名视图「主题覆盖核心」天然生效，解析器不需要自己判断主题层。
 */
class TemplateResolver
{
    /**
     * 最近一次解析的轨迹（供模板调试面板读取）。
     *
     * 形如：['hit' => 'content.single', 'owner' => 'core', 'candidates' => [
     *     ['name' => 'content.single-post-42', 'exists' => false, 'owner' => null], ...
     * ]]
     *
     * 为什么要记：想知道「这个页面到底用了哪个模板」，靠调试开关或插件才查得到；
     * 我们把这件事做成渲染期自带的痕迹，一个查询参数就能查。
     */
    protected array $trail = [];

    /**
     * 按候选链返回第一个存在的视图名。
     *
     * @param string[] $candidates 从最具体到最通用，例：
     *   ['content.single-post-42', 'content.single-post', 'content.single', 'content.single-default']
     */
    public function resolve(array $candidates): ?string
    {
        $trail = [];
        $hit = null;

        foreach ($candidates as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $exists = $this->exists($name);
            $trail[] = ['name' => $name, 'exists' => $exists, 'owner' => $exists ? $this->owner($name) : null];
            if ($exists && $hit === null) {
                $hit = $name;
            }
        }

        $this->trail = [
            'hit' => $hit,
            'owner' => $hit !== null ? $this->owner($hit) : null,
            'path' => $hit !== null ? $this->locate($hit) : null,
            'candidates' => $trail,
        ];

        return $hit;
    }

    /** 最近一次解析的轨迹 */
    public function trail(): array
    {
        return $this->trail;
    }

    /** 与 resolve 相同，但找不到时用兜底视图名，保证调用方永远拿到可渲染的东西 */
    public function resolveOr(array $candidates, string $fallback): string
    {
        return $this->resolve($candidates) ?? $fallback;
    }

    public function exists(string $name): bool
    {
        return $this->locate($name) !== null;
    }

    /** 视图实际文件路径；不存在返回 null（不抛异常） */
    public function locate(string $name): ?string
    {
        try {
            $path = View::getFinder()->find($name);
        } catch (Throwable $e) {
            return null;
        }

        return is_string($path) && $path !== '' ? $path : null;
    }

    /** 该视图是来自主题目录还是核心 resources/views（给后台/调试用，便于回答「谁在管这个页」） */
    public function owner(string $name): ?string
    {
        $path = $this->locate($name);
        if ($path === null) {
            return null;
        }

        return str_contains(str_replace('\\', '/', $path), '/themes/') ? 'theme' : 'core';
    }

    /**
     * 分页变体（paged 模板）
     *
     * 第 2 页及以后，候选链前面插入一层 `-paged` 变体：
     * 主题只做 `content.list-paged` 就能给「翻页后的列表」单独一套版式
     * （例如去掉首屏大图、只留卡片），不用改控制器。
     */
    public function withPaged(array $candidates, int $page): array
    {
        if ($page < 2) {
            return $candidates;
        }

        $paged = [];
        foreach ($candidates as $c) {
            $paged[] = $c . '-paged';
        }

        return array_merge($paged, $candidates);
    }

    /**
     * 生成内容页候选链（post_type + slug + id 三级特化）。
     *
     * @return string[]
     */
    public function contentCandidates(string $prefix, string $postType, string $slug = '', ?int $id = null): array
    {
        $out = [];
        $type = preg_replace('/[^a-z0-9_\-]/i', '', $postType) ?: 'post';

        if ($id) {
            $out[] = "{$prefix}.{$type}-{$id}";
        }
        if ($slug !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
            $out[] = "{$prefix}.{$type}-{$slug}";
        }
        $out[] = "{$prefix}.{$type}";
        $out[] = $prefix;

        return array_values(array_unique($out));
    }
}
