<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 内容类型系统（地基 G-05）
 *
 * posts       统一承载文章 / 页面 / 模块自定义类型
 * terms       分类与标签共用（taxonomy 区分）
 * term_relationships  内容与分类的多对多
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('posts')) {
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->string('post_type', 32)->default('post')->comment('内容类型：post/page/自定义');
                $table->string('title', 255);
                $table->string('slug', 191)->nullable()->comment('URL 标识，同类型内唯一');
                $table->string('summary', 500)->nullable();
                $table->longText('content')->nullable();
                $table->unsignedBigInteger('cover_media_id')->nullable()->comment('封面媒体（G-04）');
                $table->unsignedBigInteger('author_id')->default(0);
                $table->unsignedBigInteger('parent_id')->default(0)->comment('层级内容（页面父子）');
                $table->tinyInteger('status')->default(0)->comment('0草稿 1发布 2待审 3回收站');
                $table->tinyInteger('is_top')->default(0);
                $table->integer('sort')->default(0);
                $table->unsignedInteger('views')->default(0);
                $table->string('seo_title', 255)->nullable();
                $table->string('seo_keywords', 255)->nullable();
                $table->string('seo_description', 500)->nullable();
                $table->json('meta')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['post_type', 'slug'], 'uk_type_slug');
                $table->index(['post_type', 'status', 'published_at'], 'idx_type_status_pub');
                $table->index('author_id');
            });
        }

        if (!Schema::hasTable('terms')) {
            Schema::create('terms', function (Blueprint $table) {
                $table->id();
                $table->string('taxonomy', 32)->default('post_category')->comment('post_category/post_tag/自定义');
                $table->unsignedBigInteger('parent_id')->default(0);
                $table->string('name', 100);
                $table->string('slug', 191);
                $table->string('description', 500)->nullable();
                $table->string('icon', 255)->nullable();
                $table->integer('sort')->default(0);
                $table->unsignedInteger('count')->default(0)->comment('关联内容数，写入时维护');
                $table->timestamps();

                $table->unique(['taxonomy', 'slug'], 'uk_taxonomy_slug');
                $table->index('parent_id');
            });
        }

        if (!Schema::hasTable('term_relationships')) {
            Schema::create('term_relationships', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('term_id');
                $table->unsignedBigInteger('post_id');
                $table->timestamp('created_at')->nullable();

                $table->unique(['term_id', 'post_id'], 'uk_term_post');
                $table->index('post_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('term_relationships');
        Schema::dropIfExists('terms');
        Schema::dropIfExists('posts');
    }
};
