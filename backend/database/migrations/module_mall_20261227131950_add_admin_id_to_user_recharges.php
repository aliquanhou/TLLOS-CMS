<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * user_recharges 补 admin_id
 *
 * 背景：UserCenterController::rechargeConfirm() 一直在写 admin_id，
 * 但表里没有这一列 —— 后台「人工补单」必然 500。
 * 这里补列（可空，前台自助充值没有 admin），同时补索引方便按操作员审计。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_recharges')) {
            return;
        }

        Schema::table('user_recharges', function (Blueprint $table) {
            if (!Schema::hasColumn('user_recharges', 'admin_id')) {
                $table->unsignedBigInteger('admin_id')->nullable()->after('status')->comment('后台补单操作员，自助充值为空');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('user_recharges') && Schema::hasColumn('user_recharges', 'admin_id')) {
            Schema::table('user_recharges', function (Blueprint $table) {
                $table->dropColumn('admin_id');
            });
        }
    }
};
