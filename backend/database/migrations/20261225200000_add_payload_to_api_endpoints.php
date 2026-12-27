<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API 总成 · 给台账加「测试参数」与「测试身份」
 *
 * 写接口（POST/PUT）不能盲打，必须带上构造好的请求体；
 * 会员态接口必须带会员 token，不能拿管理员 token 去测。
 * 这两个字段就是让每一条接口都能被「逐一销账」的关键。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_endpoints', function (Blueprint $table) {
            if (!Schema::hasColumn('api_endpoints', 'payload')) {
                $table->text('payload')->nullable()->after('note')->comment('测试用请求体 JSON');
            }
            if (!Schema::hasColumn('api_endpoints', 'test_as')) {
                $table->string('test_as', 20)->default('admin')->after('payload')->comment('用什么身份测：admin/user/merchant/public');
            }
            if (!Schema::hasColumn('api_endpoints', 'level')) {
                $table->string('level', 20)->nullable()->after('status')->comment('pass/need_data/need_auth/throttled/failed/blocked');
            }
        });
    }

    public function down(): void
    {
        Schema::table('api_endpoints', function (Blueprint $table) {
            $table->dropColumn(['payload', 'test_as', 'level']);
        });
    }
};
