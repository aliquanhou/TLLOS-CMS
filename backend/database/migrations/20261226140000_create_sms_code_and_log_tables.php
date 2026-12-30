<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 短信通道完整化：验证码表 + 发送日志表 + 网关扩展字段
 *
 * sms_codes  验证码：落库而非放缓存，重启不丢，可审计（存 sha256，不存明文）
 * sms_logs   发送日志：手机号打码 + hash，便于排查而不泄露号码
 * sms_configs.extra  网关个性参数（腾讯云 SmsSdkAppId/region、自定义网关字段名、模板变量名）
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sms_codes')) {
            Schema::create('sms_codes', function (Blueprint $table) {
                $table->id();
                $table->string('mobile', 20)->comment('完整手机号（仅内部校验用）');
                $table->string('scene', 30)->default('reset')->comment('reset/login/bind/test');
                $table->string('code_hash', 64)->comment('sha256(code)');
                $table->unsignedTinyInteger('attempts')->default(0)->comment('已尝试次数');
                $table->timestamp('expires_at')->nullable();
                $table->timestamp('used_at')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();

                $table->index(['mobile', 'scene']);
                $table->index('created_at');
            });
        }

        if (!Schema::hasTable('sms_logs')) {
            Schema::create('sms_logs', function (Blueprint $table) {
                $table->id();
                $table->string('mobile', 20)->comment('打码手机号');
                $table->string('mobile_hash', 16)->nullable()->comment('手机号 sha256 前16位，用于关联排查');
                $table->string('scene', 30)->nullable();
                $table->string('gateway', 30)->nullable();
                $table->string('template_code', 100)->nullable();
                $table->string('status', 10)->default('fail')->comment('success/fail');
                $table->string('message', 255)->nullable();
                $table->text('response')->nullable()->comment('网关原始返回（截断）');
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['status', 'created_at']);
                $table->index('mobile_hash');
            });
        }

        if (Schema::hasTable('sms_configs') && !Schema::hasColumn('sms_configs', 'extra')) {
            Schema::table('sms_configs', function (Blueprint $table) {
                $table->json('extra')->nullable()->comment('网关个性参数 JSON');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('sms_codes');
    }
};
