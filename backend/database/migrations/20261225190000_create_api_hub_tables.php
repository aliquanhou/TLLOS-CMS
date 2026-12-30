<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API 总成 · 总台账
 *
 * 两条表：
 *  api_endpoints —— 全站接口台账，一条接口一行，记录归属模块、鉴权、风险、当前销账状态
 *  api_test_runs —— 每次实测的执行记录，保留最近若干次，用于回溯
 *
 * 设计意图：不靠人记「哪些接口测过了」，让系统自己记账，逐一销账。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('api_endpoints')) {
            Schema::create('api_endpoints', function (Blueprint $table) {
                $table->id();
                $table->string('method', 10);
                $table->string('uri', 255);
                $table->string('name', 150)->nullable()->comment('路由名');
                $table->string('module', 40)->nullable()->index()->comment('归属模块 key');
                $table->string('controller', 200)->nullable();
                $table->string('action', 80)->nullable();
                $table->string('auth', 20)->default('public')->comment('public|user|admin|merchant');
                $table->tinyInteger('is_write')->default(0)->comment('非 GET 视为写');
                $table->tinyInteger('risk')->default(0)->comment('0安全 1谨慎 2危险');
                $table->tinyInteger('status')->default(0)->index()->comment('0未验证 1通过 2失败 3跳过');
                $table->integer('last_code')->nullable();
                $table->integer('last_ms')->nullable();
                $table->timestamp('last_tested_at')->nullable();
                $table->string('last_message', 500)->nullable();
                $table->string('note', 255)->nullable()->comment('人工备注');
                $table->timestamps();

                $table->unique(['method', 'uri']);
            });
        }

        if (!Schema::hasTable('api_test_runs')) {
            Schema::create('api_test_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('endpoint_id')->index();
                $table->string('method', 10);
                $table->string('uri', 255);
                $table->integer('status_code')->nullable();
                $table->integer('duration_ms')->nullable();
                $table->tinyInteger('ok')->default(0);
                $table->string('message', 500)->nullable();
                $table->text('response')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('api_test_runs');
        Schema::dropIfExists('api_endpoints');
    }
};
