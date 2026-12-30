<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 烟雾弹执行留痕表
 *
 * 用途：需要第三方交互才能闭环的链路（支付回调、发货、收货、退款），
 * 在测试期由后台主动"点火"。每次点火都记一条，谁点的、点了谁、结果如何。
 * 这不是业务表，是测试审计表 —— 上线后可以整体清空，不影响业务数据。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('smoke_runs')) {
            return;
        }

        Schema::create('smoke_runs', function (Blueprint $table) {
            $table->id();
            $table->string('action', 32)->comment('pay/ship/confirm/refund/recharge');
            $table->string('target', 64)->comment('订单号/充值单号等目标标识');
            $table->text('payload')->nullable()->comment('入参快照');
            $table->string('result', 16)->default('ok')->comment('ok/fail');
            $table->string('message', 255)->nullable();
            $table->unsignedBigInteger('operator_id')->nullable()->comment('操作的后台账号');
            $table->timestamps();

            $table->index(['action', 'created_at']);
            $table->index('target');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('smoke_runs');
    }
};
