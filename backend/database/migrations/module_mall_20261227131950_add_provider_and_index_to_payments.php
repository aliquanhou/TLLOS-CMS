<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * P1-REFUND-PROVIDER-PRECONDITION: Payment Identity
 *
 * 给 payments 表补 provider 字段，并用 UNIQUE(provider, third_payment_no)
 * 作为「某渠道某笔交易」的唯一身份。
 *
 * pay_type 映射：1=wechat 2=alipay 3=balance 4=points
 *
 * 本迁移幂等：字段与索引已存在时跳过，因此可以安全地在
 * 「结构基线已含 provider」的库上重复执行。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('payments', 'provider')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('provider', 20)->nullable()->after('pay_type')
                    ->comment('Payment provider: wechat/alipay/balance/points');
            });
        }

        if (!self::hasIndex('payments', 'payments_provider_index')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->index('provider', 'payments_provider_index');
            });
        }

        DB::statement("UPDATE payments SET provider = CASE pay_type
            WHEN 1 THEN 'wechat'
            WHEN 2 THEN 'alipay'
            WHEN 3 THEN 'balance'
            WHEN 4 THEN 'points'
            ELSE NULL
        END WHERE provider IS NULL");

        if (!self::hasIndex('payments', 'payments_provider_third_payment_no_unique')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unique(['provider', 'third_payment_no'], 'payments_provider_third_payment_no_unique');
            });
        }
    }

    public function down(): void
    {
        if (self::hasIndex('payments', 'payments_provider_third_payment_no_unique')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropUnique('payments_provider_third_payment_no_unique');
            });
        }
        if (self::hasIndex('payments', 'payments_provider_index')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropIndex('payments_provider_index');
            });
        }
        if (Schema::hasColumn('payments', 'provider')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropColumn('provider');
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
