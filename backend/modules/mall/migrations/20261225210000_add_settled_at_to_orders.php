<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 订单账务结算打标：orders.settled_at
 *
 * 用途：作为「支付成功后账务结算」的幂等键。
 * 非空 = 该订单的累计消费/积分/等级/销量已经结算过，重复回调不再累加。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'settled_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('settled_at')->nullable()->after('pay_time')->comment('账务结算时间');
                $table->index('settled_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'settled_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropIndex(['settled_at']);
                $table->dropColumn('settled_at');
            });
        }
    }
};
