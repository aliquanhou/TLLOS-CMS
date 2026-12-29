<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 心跳小时聚合表。
 *
 * 明细心跳只留 3 天，趋势用这张表撑：一台机一年也就 8760 行。
 * hmi:aggregate 用 updateOrInsert 写，同一小时重复跑只是覆盖。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hmi_beats_hourly', function (Blueprint $table) {
            $table->id();
            $table->string('machine', 32);
            $table->timestamp('hour_at');
            $table->unsignedInteger('beats')->default(0);
            $table->unsignedInteger('ok_beats')->default(0);
            $table->decimal('avg_rpm', 8, 2)->nullable();
            $table->decimal('max_rpm', 8, 2)->nullable();
            $table->timestamps();
            $table->unique(['machine', 'hour_at']);
        });
    }

    public function down(): void
    {
        // 与其它 hmi 表一致：聚合结果是趋势证据，不随卸载回滚
    }
};
