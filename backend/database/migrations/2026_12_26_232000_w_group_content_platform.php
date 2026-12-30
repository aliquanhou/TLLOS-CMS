<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 内容平台数据层一次性迁移
 *
 * W-01 修订版本：post_revisions
 * W-02 元数据：post_meta / term_meta / user_meta
 * W-04 通用评论：product_comments 增加 post_id + comment_type
 * W-08 媒体尺寸：media 增加 sizes（JSON）
 * W-09 权限粒度：admin_role_caps
 *
 * 一律用 hasTable/hasColumn 保护，可重复执行。
 */
return new class extends Migration
{
    public function up(): void
    {
        // W-01 修订版本
        if (!Schema::hasTable('post_revisions')) {
            Schema::create('post_revisions', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('post_id')->index();
                $t->unsignedInteger('revision_no')->default(1);
                $t->string('title', 500)->nullable();
                $t->text('summary')->nullable();
                $t->longText('content')->nullable();
                $t->tinyInteger('status')->default(0);
                $t->string('seo_title', 255)->nullable();
                $t->string('seo_keywords', 255)->nullable();
                $t->string('seo_description', 500)->nullable();
                $t->unsignedBigInteger('author_id')->default(0);
                $t->string('note', 100)->nullable();
                $t->timestamp('created_at')->nullable();
                $t->unique(['post_id', 'revision_no'], 'uk_post_revision_no');
            });
        }

        // W-02 元数据（三张 meta 表）
        if (!Schema::hasTable('post_meta')) {
            Schema::create('post_meta', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('post_id')->index();
                $t->string('meta_key', 191);
                $t->longText('meta_value')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unique(['post_id', 'meta_key'], 'uk_post_meta_key');
            });
        }

        if (!Schema::hasTable('term_meta')) {
            Schema::create('term_meta', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('term_id')->index();
                $t->string('meta_key', 191);
                $t->longText('meta_value')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unique(['term_id', 'meta_key'], 'uk_term_meta_key');
            });
        }

        if (!Schema::hasTable('user_meta')) {
            Schema::create('user_meta', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('user_id')->index();
                $t->string('meta_key', 191);
                $t->longText('meta_value')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->timestamp('updated_at')->nullable();
                $t->unique(['user_id', 'meta_key'], 'uk_user_meta_key');
            });
        }

        // W-04 通用评论
        if (Schema::hasTable('product_comments')) {
            if (!Schema::hasColumn('product_comments', 'post_id')) {
                Schema::table('product_comments', function (Blueprint $t) {
                    $t->unsignedBigInteger('post_id')->default(0)->index();
                });
            }
            if (!Schema::hasColumn('product_comments', 'comment_type')) {
                Schema::table('product_comments', function (Blueprint $t) {
                    $t->string('comment_type', 20)->default('product')->index();
                });
            }
        }

        // W-08 媒体尺寸
        if (Schema::hasTable('media') && !Schema::hasColumn('media', 'sizes')) {
            Schema::table('media', function (Blueprint $t) {
                $t->longText('sizes')->nullable();
            });
        }

        // W-09 权限能力
        if (!Schema::hasTable('admin_role_caps')) {
            Schema::create('admin_role_caps', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('role_id')->index();
                $t->string('cap', 64);
                $t->timestamp('created_at')->nullable();
                $t->unique(['role_id', 'cap'], 'uk_role_cap');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_role_caps');
        if (Schema::hasTable('media') && Schema::hasColumn('media', 'sizes')) {
            Schema::table('media', function (Blueprint $t) {
                $t->dropColumn('sizes');
            });
        }
        if (Schema::hasTable('product_comments')) {
            foreach (['post_id', 'comment_type'] as $col) {
                if (Schema::hasColumn('product_comments', $col)) {
                    Schema::table('product_comments', function (Blueprint $t) use ($col) {
                        $t->dropColumn($col);
                    });
                }
            }
        }
        Schema::dropIfExists('user_meta');
        Schema::dropIfExists('term_meta');
        Schema::dropIfExists('post_meta');
        Schema::dropIfExists('post_revisions');
    }
};
