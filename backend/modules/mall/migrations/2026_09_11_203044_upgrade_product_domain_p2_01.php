<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Task 1: SKU Identity Hardening - UNIQUE(sku_no) already exists
        // Verified: product_skus_sku_no_unique exists with Non_unique=0

        // Task 2: Product Agent Metadata
        // 2026-12-27 修：原来写 ->after('detail')，但 detail 列不在这套迁移里
        // （线上库是历史手工演化来的，空库照迁移建表没有 detail），
        // 导致新环境 migrate 直接报 1054。列位置对业务无意义，去掉 after。
        if (!Schema::hasColumn('products', 'agent_metadata')) {
            Schema::table('products', function (Blueprint $table) {
                $table->json('agent_metadata')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('agent_metadata');
        });
    }
};
