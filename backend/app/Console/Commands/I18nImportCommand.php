<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 导入译文（多语言 P1）
 *
 * 用法：
 *   php artisan i18n:import --file=/tmp/en.json --locale=en
 *   php artisan i18n:import --file=/tmp/en.json --locale=en --dry
 *
 * 输入就是 i18n:export 的产物，按 id 对应，缺的字段不会覆盖已有值：
 *   { "posts": [ {"id":1,"title":"…","summary":"…","content":"…"} ],
 *     "products": [ {"id":9,"name":"…","subtitle":"…"} ],
 *     "terms": [ {"id":3,"name":"…"} ] }
 *
 * 只写 *_translations 附表，不动主表原文——原文永远是中文底稿。
 */
class I18nImportCommand extends Command
{
    protected $signature = 'i18n:import
        {--file= : JSON 文件路径}
        {--locale=en : 目标语言}
        {--dry : 只校验不落库}';

    protected $description = '导入译文 JSON 到翻译附表';

    public function handle(): int
    {
        $file = (string) $this->option('file');
        $locale = (string) $this->option('locale');
        $dry = (bool) $this->option('dry');

        if ($file === '' || !is_file($file)) {
            $this->error('缺少 --file 或文件不存在');

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data)) {
            $this->error('JSON 解析失败');

            return self::FAILURE;
        }

        $stat = ['posts' => 0, 'products' => 0, 'terms' => 0];

        foreach (['posts' => ['post_translations', 'post_id', ['title', 'summary', 'content', 'content_blocks', 'seo_title', 'seo_keywords', 'seo_description']],
                  'products' => ['product_translations', 'product_id', ['name', 'subtitle', 'description', 'detail', 'seo_title', 'seo_keywords', 'seo_description']],
                  'terms' => ['term_translations', 'term_id', ['name', 'description']]] as $key => [$table, $fk, $fields]) {
            foreach ((array) ($data[$key] ?? []) as $item) {
                $id = (int) ($item['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }

                $values = [];
                foreach ($fields as $f) {
                    if (array_key_exists($f, $item) && trim((string) $item[$f]) !== '') {
                        $values[$f] = (string) $item[$f];
                    }
                }
                if (!$values) {
                    continue;
                }

                $stat[$key]++;

                if ($dry) {
                    continue;
                }

                $this->upsert($table, $fk, $id, $locale, $values);
            }
        }

        $this->info(sprintf(
            '%s posts=%d products=%d terms=%d',
            $dry ? '[dry]' : 'imported',
            $stat['posts'],
            $stat['products'],
            $stat['terms']
        ));

        return self::SUCCESS;
    }

    protected function upsert(string $table, string $fk, int $id, string $locale, array $values): void
    {
        $exists = DB::table($table)->where($fk, $id)->where('locale', $locale)->first();

        if ($exists) {
            $values['updated_at'] = now();
            DB::table($table)->where('id', $exists->id)->update($values);

            return;
        }

        $values[$fk] = $id;
        $values['locale'] = $locale;
        $values['created_at'] = now();
        $values['updated_at'] = now();
        DB::table($table)->insert($values);
    }
}
