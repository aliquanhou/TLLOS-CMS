<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 结构化正文：posts.content_blocks
 *
 * 关键取舍：不把块结构序列化成 HTML 注释串（那样每次渲染都要解析），
 * 而是把块存成 JSON 数组，读出即结构。
 *
 * content 列保留并继续由渲染器写回（兜底 / SEO / 站内检索 / 旧前台），
 * 所以这是一次"新增结构、不破坏旧读法"的迁移。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('posts', 'content_blocks')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->longText('content_blocks')->nullable()->after('content');
            });
        }
        // 供"哪些内容已经结构化"的筛选与统计
        DB::statement("UPDATE posts SET content_blocks = NULL WHERE content_blocks = ''");
    }

    public function down(): void
    {
        if (Schema::hasColumn('posts', 'content_blocks')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->dropColumn('content_blocks');
            });
        }
    }
};
