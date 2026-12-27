<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 会员登录/注册轨迹表
 *
 * 登录即注册之后，「注册」与「登录」是同一个动作，必须有独立流水才能：
 * 1. 后台查某个会员从哪来、在哪登、有没有被撞库；
 * 2. 风控判断同一账号/同一 IP 是否在被脚本刷；
 * 3. 后期做会员互动、分层时回溯行为。
 *
 * 只记必要字段，不存密码、不存 token。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_login_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index()->comment('会员ID，失败时为 null');
            $table->string('account', 64)->index()->comment('登录输入的手机号或邮箱');
            $table->string('channel', 16)->default('mobile')->comment('mobile|email|order');
            $table->string('result', 16)->default('success')->comment('success|new|fail|blocked|throttled');
            $table->string('ip', 45)->nullable();
            $table->string('ua', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['account', 'created_at']);
            $table->index(['ip', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_login_logs');
    }
};
