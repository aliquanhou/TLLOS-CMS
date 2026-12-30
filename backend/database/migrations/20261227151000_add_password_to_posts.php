<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * C-09：内容密码（密码保护的单篇内容）
 *
 * 只存哈希，不存明文；前台解锁状态放 session，不写 cookie 明文。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('posts') || Schema::hasColumn('posts', 'password')) {
            return;
        }

        Schema::table('posts', function (Blueprint $table) {
            $table->string('password', 255)->nullable()->after('status')->comment('访问密码哈希，空表示公开');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('posts') && Schema::hasColumn('posts', 'password')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->dropColumn('password');
            });
        }
    }
};
