<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 通用内容译文表（多语言地基 G-I18N-3）
 *
 * 为什么不再「每种内容建一张译文表」：
 *   post_translations / product_translations / term_translations 三张表字段各不相同，
 *   每加一种内容（案例、下载、活动…）就要再建一张表、再写一套读写代码。
 *   这里收敛为一张 (entity_type, entity_id, locale, field) 的键值表：
 *     · 新内容类型零建表，只要写 entity_type；
 *     · 加字段不用改表结构；
 *     · 批量读取一次查询搞定（按 entity_type + locale + id in (...)）。
 *
 * 老的三张表继续保留（历史数据与 i18n:export/import 还在用），
 * 读取侧统一走 App\Core\I18n\TranslationStore，它会先去这张表、再回落老表。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('content_translations')) {
            return;
        }

        Schema::create('content_translations', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 32)->comment('内容类型：product / category / post / term / user_level …');
            $table->unsignedBigInteger('entity_id');
            $table->string('locale', 16);
            $table->string('field', 32)->comment('字段名：name / subtitle / description / title / summary …');
            $table->text('value')->nullable();
            $table->timestamps();

            $table->unique(['entity_type', 'entity_id', 'locale', 'field'], 'content_tr_unique');
            $table->index(['entity_type', 'locale'], 'content_tr_lookup');
            $table->index(['entity_type', 'entity_id'], 'content_tr_entity');
        });

        // 把历史 *_en 列灌进来，这样英语立即从新链路可读，老列先留着做兼容
        $this->adoptLegacy();
    }

    public function down(): void
    {
        Schema::dropIfExists('content_translations');
    }

    /** 历史英文列 → content_translations（幂等，可重复跑） */
    protected function adoptLegacy(): void
    {
        $map = [
            ['products', 'product', ['name']],
            ['product_categories', 'category', ['name']],
            ['user_levels', 'user_level', ['name']],
        ];

        foreach ($map as [$table, $type, $fields]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($fields as $field) {
                $col = $field . '_en';
                if (! Schema::hasColumn($table, $col)) {
                    continue;
                }

                DB::table($table)
                    ->whereNotNull($col)
                    ->where($col, '!=', '')
                    ->orderBy('id')
                    ->chunk(500, function ($rows) use ($type, $field, $col) {
                        $now = now();
                        $insert = [];
                        foreach ($rows as $r) {
                            $insert[] = [
                                'entity_type' => $type,
                                'entity_id' => (int) $r->id,
                                'locale' => 'en',
                                'field' => $field,
                                'value' => (string) $r->{$col},
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                        if ($insert !== []) {
                            DB::table('content_translations')->insertOrIgnore($insert);
                        }
                    });
            }
        }
    }
};
