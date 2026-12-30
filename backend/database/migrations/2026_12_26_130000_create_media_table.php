<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 媒体库（地基 G-04）
 *
 * 全站上传统一登记：文件内容 hash 去重、缩略图、引用计数。
 * 商品图 / 文章封面 / 主题资源都引用 media.id，删除时按引用保护。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('media')) {
            return;
        }

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('disk', 20)->default('public');
            $table->string('path', 500)->comment('相对 storage/app/{disk} 的路径');
            $table->string('url', 500);
            $table->string('name', 255)->nullable()->comment('原始文件名');
            $table->string('mime', 100)->nullable();
            $table->string('ext', 10)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('hash', 40)->comment('sha1 文件内容，用于去重');
            $table->string('thumb_path', 500)->nullable();
            $table->unsignedBigInteger('uploader_id')->default(0);
            $table->unsignedInteger('ref_count')->default(0)->comment('被业务引用次数');
            $table->timestamps();

            $table->unique('hash', 'uk_media_hash');
            $table->index(['mime']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
