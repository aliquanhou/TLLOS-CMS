<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 会员档案的运营字段
 *
 * remark：后台客服/运营给会员写的备注（谁介绍来的、投诉记录、特殊约定）
 * tags  ：会员标签，逗号分隔，用于后台筛选与分组运营
 * source：注册来源（pc / 手机号下单 / 邮箱 / 后台导入），做增长分析用
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'remark')) {
                $table->string('remark', 255)->nullable()->comment('后台备注');
            }
            if (!Schema::hasColumn('users', 'tags')) {
                $table->string('tags', 255)->nullable()->comment('会员标签，逗号分隔');
            }
            if (!Schema::hasColumn('users', 'source')) {
                $table->string('source', 20)->nullable()->comment('注册来源');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['remark', 'tags', 'source'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
