<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * P1-REFUND-FOUNDATION-R1: UNIQUE(provider, provider_refund_no)
 *
 * 不同支付渠道的退款单号空间可能重叠，所以唯一约束按渠道划分。
 * 幂等：表或索引不存在时按需创建/跳过，可在空库与已有库上重复执行。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('order_refunds')) {
            return;
        }

        // 旧的单列普通索引让位给复合唯一索引
        if (self::hasIndex('order_refunds', 'order_refunds_provider_refund_no_index')) {
            Schema::table('order_refunds', function (Blueprint $table) {
                $table->dropIndex('order_refunds_provider_refund_no_index');
            });
        }

        if (!self::hasIndex('order_refunds', 'order_refunds_provider_refund_no_unique')) {
            Schema::table('order_refunds', function (Blueprint $table) {
                $table->unique(['provider', 'provider_refund_no'], 'order_refunds_provider_refund_no_unique');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('order_refunds')) {
            return;
        }
        if (self::hasIndex('order_refunds', 'order_refunds_provider_refund_no_unique')) {
            Schema::table('order_refunds', function (Blueprint $table) {
                $table->dropUnique('order_refunds_provider_refund_no_unique');
            });
        }
        if (!self::hasIndex('order_refunds', 'order_refunds_provider_refund_no_index')) {
            Schema::table('order_refunds', function (Blueprint $table) {
                $table->index('provider_refund_no', 'order_refunds_provider_refund_no_index');
            });
        }
    }

    private static function hasIndex(string $table, string $index): bool
    {
        return (bool) DB::selectOne(
            'SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [$table, $index]
        );
    }
};
