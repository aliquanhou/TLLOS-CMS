<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 自动相关内容的物化表（C-08）
 *
 * 为什么不每次现算：相关度要按分类法重合 + 字段相近算，一次要扫几百条候选；
 * 文章页是最高频的页面，每次请求都算等于把数据库当计算器用。
 * 这里把结果存下来，内容变更时重建，读的时候只走一次索引。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('post_relations')) {
            return;
        }

        Schema::create('post_relations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id')->index()->comment('主体内容');
            $table->unsignedBigInteger('related_id')->index()->comment('推荐内容');
            $table->decimal('score', 8, 3)->default(0)->comment('相关度分值');
            $table->string('basis', 255)->nullable()->comment('打分依据：tax:3,type:1,field:0.8');
            $table->timestamp('built_at')->nullable();

            $table->unique(['post_id', 'related_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_relations');
    }
};
