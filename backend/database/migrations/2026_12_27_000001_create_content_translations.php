<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 内容翻译附表（多语言 P1）
 *
 * 设计口径：
 *   - 主表（posts / products / terms）保留与语言无关的字段：状态、价格、库存、图片、时间；
 *   - 翻译表一行一个语言，只存「会随语言变」的文本；
 *   - (对象 id, locale) 唯一，保证一个对象一种语言只有一条翻译；
 *   - 删除主对象时翻译随之删除（外键 cascade，老库不支持外键时由应用层清理）。
 *
 * 为什么不给主表加 title_en 这种列：加第三种语言就要改表结构、改所有查询，
 * 而翻译附表加语言只是多插几行。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('post_translations')) {
            Schema::create('post_translations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('post_id');
                $table->string('locale', 10);
                $table->string('title')->nullable();
                $table->text('summary')->nullable();
                $table->longText('content')->nullable();
                $table->longText('content_blocks')->nullable();
                $table->string('seo_title')->nullable();
                $table->string('seo_keywords')->nullable();
                $table->string('seo_description', 500)->nullable();
                $table->timestamps();

                $table->unique(['post_id', 'locale']);
                $table->index('locale');
            });
        }

        if (!Schema::hasTable('product_translations')) {
            Schema::create('product_translations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->string('locale', 10);
                $table->string('name')->nullable();
                $table->string('subtitle')->nullable();
                $table->text('description')->nullable();
                $table->longText('detail')->nullable();
                $table->string('seo_title')->nullable();
                $table->string('seo_keywords')->nullable();
                $table->string('seo_description', 500)->nullable();
                $table->timestamps();

                $table->unique(['product_id', 'locale']);
                $table->index('locale');
            });
        }

        if (!Schema::hasTable('term_translations')) {
            Schema::create('term_translations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('term_id');
                $table->string('locale', 10);
                $table->string('name')->nullable();
                $table->string('description', 500)->nullable();
                $table->timestamps();

                $table->unique(['term_id', 'locale']);
                $table->index('locale');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('term_translations');
        Schema::dropIfExists('product_translations');
        Schema::dropIfExists('post_translations');
    }
};
