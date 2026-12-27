<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 导出待翻译文本（多语言 P1）
 *
 * 用法：
 *   php artisan i18n:export --locale=en --out=/tmp/en.json          # 只导出没译文的
 *   php artisan i18n:export --locale=en --all --out=/tmp/en-all.json
 *
 * 产物是给人/机翻看的 JSON：
 *   { "posts": [ {"id":1,"slug":"x","title":"…","summary":"…"} ], "products": [...] }
 * 翻好之后用 i18n:import 灌回去，id 是唯一对应关系，不要改。
 */
class I18nExportCommand extends Command
{
    protected $signature = 'i18n:export
        {--locale=en : 目标语言}
        {--type=all : post / product / term / all}
        {--all : 连已有译文的也一起导出}
        {--limit=0 : 最多导出多少条，0 表示不限}
        {--out= : 输出文件路径，不填直接打印}';

    protected $description = '导出待翻译的内容文本（JSON）';

    public function handle(): int
    {
        $locale = (string) $this->option('locale');
        $type = (string) $this->option('type');
        $all = (bool) $this->option('all');
        $limit = (int) $this->option('limit');

        $payload = [];

        if (in_array($type, ['post', 'all'], true)) {
            $rows = $this->posts($locale, $all, $limit);
            $payload['posts'] = $rows;
            $this->info('posts: ' . count($rows));
        }

        if (in_array($type, ['product', 'all'], true)) {
            $rows = $this->products($locale, $all, $limit);
            $payload['products'] = $rows;
            $this->info('products: ' . count($rows));
        }

        if (in_array($type, ['term', 'all'], true)) {
            $rows = $this->terms($locale, $all, $limit);
            $payload['terms'] = $rows;
            $this->info('terms: ' . count($rows));
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $out = (string) $this->option('out');

        if ($out !== '') {
            file_put_contents($out, $json);
            $this->info('written: ' . $out);
        } else {
            $this->line($json);
        }

        return self::SUCCESS;
    }

    protected function posts(string $locale, bool $all, int $limit): array
    {
        $q = DB::table('posts')
            ->whereNull('deleted_at')
            ->whereIn('post_type', ['post', 'page', 'product'])
            ->orderBy('id');

        if (!$all) {
            $q->whereNotIn('id', DB::table('post_translations')->where('locale', $locale)->select('post_id'));
        }

        if ($limit > 0) {
            $q->limit($limit);
        }

        return $q->get(['id', 'post_type', 'slug', 'title', 'summary'])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'post_type' => $r->post_type,
                'slug' => $r->slug,
                'title' => (string) $r->title,
                'summary' => (string) ($r->summary ?? ''),
            ])
            ->all();
    }

    protected function products(string $locale, bool $all, int $limit): array
    {
        $q = DB::table('products')->whereNull('deleted_at')->orderBy('id');

        if (!$all) {
            $q->whereNotIn('id', DB::table('product_translations')->where('locale', $locale)->select('product_id'));
        }

        if ($limit > 0) {
            $q->limit($limit);
        }

        return $q->get(['id', 'name', 'subtitle'])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'name' => (string) $r->name,
                'subtitle' => (string) ($r->subtitle ?? ''),
            ])
            ->all();
    }

    protected function terms(string $locale, bool $all, int $limit): array
    {
        $q = DB::table('terms')->orderBy('id');

        if (!$all) {
            $q->whereNotIn('id', DB::table('term_translations')->where('locale', $locale)->select('term_id'));
        }

        if ($limit > 0) {
            $q->limit($limit);
        }

        return $q->get(['id', 'name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->all();
    }
}
