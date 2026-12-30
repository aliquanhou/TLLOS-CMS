<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 内容类型 + 字段定义
 *
 * 为什么要两张表：
 *   content_types 决定「有哪些内容形态」（文章 / 页面 / 花型商品 / 之后的任何新类型），
 *   field_defs    决定「每种形态有哪些字段」。
 * 两者都是数据而不是代码，装好就能在后台加类型、加字段，不用改 PHP、不用重发布。
 *
 * 这套设计的意义：
 *   如果自定义字段只是「一个 id + 一堆 key/value」，没有任何地方声明这个 key 是什么类型、
 *   谁能看、要不要显示在前台。类型信息全靠约定，写错就悄悄坏。
 *   这里字段先声明（类型 / 选项 / 是否前台展示 / 计算公式），值只是声明下的实例，
 *   computed 类型还能由公式从别的字段算出来。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique()->comment('落库值，对应 posts.post_type');
            $table->string('label', 64)->comment('后台显示名');
            $table->string('icon', 32)->nullable();
            $table->string('description', 255)->nullable();
            $table->json('supports')->nullable()->comment('启用的编辑能力：title/editor/excerpt/thumbnail/seo');
            $table->tinyInteger('is_builtin')->default(0)->comment('内置类型不允许删除');
            $table->tinyInteger('has_archive')->default(1)->comment('是否出现在前台归档的类型切换里');
            $table->unsignedInteger('sort')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('field_defs', function (Blueprint $table) {
            $table->id();
            $table->string('post_type', 32)->index()->comment('所属内容类型 key');
            $table->string('key', 64)->comment('meta key，小写下划线');
            $table->string('label', 120);
            $table->string('type', 24)->default('text')->comment('text/textarea/number/select/date/bool/computed');
            $table->json('options')->nullable()->comment('select 选项；number 的单位/上下限');
            $table->string('formula', 255)->nullable()->comment('computed 的表达式，只能用数字字段与四则运算');
            $table->text('default_value')->nullable();
            $table->tinyInteger('required')->default(0);
            $table->tinyInteger('show_in_front')->default(0)->comment('是否在前台参数表里显示');
            $table->unsignedInteger('sort')->default(0);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();

            $table->unique(['post_type', 'key']);
        });

        // 现有三种内容形态先登记，保证老数据语义不变
        $now = now();
        DB::table('content_types')->insert([
            [
                'key' => 'post', 'label' => '文章', 'icon' => 'Document', 'description' => '资讯、说明、教程类内容',
                'supports' => json_encode(['title', 'editor', 'excerpt', 'thumbnail', 'seo'], JSON_UNESCAPED_UNICODE),
                'is_builtin' => 1, 'has_archive' => 1, 'sort' => 10, 'status' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'key' => 'page', 'label' => '页面', 'icon' => 'Files', 'description' => '单页内容，如关于我们、使用帮助',
                'supports' => json_encode(['title', 'editor', 'seo'], JSON_UNESCAPED_UNICODE),
                'is_builtin' => 1, 'has_archive' => 1, 'sort' => 20, 'status' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'key' => 'product', 'label' => '花型商品', 'icon' => 'Goods', 'description' => '可交付的数字商品（BMP 花型）',
                'supports' => json_encode(['title', 'editor', 'excerpt', 'thumbnail', 'seo'], JSON_UNESCAPED_UNICODE),
                'is_builtin' => 1, 'has_archive' => 1, 'sort' => 30, 'status' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('field_defs');
        Schema::dropIfExists('content_types');
    }
};
