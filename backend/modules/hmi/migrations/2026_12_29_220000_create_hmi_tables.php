<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HMI 值守台的表。
 *
 * 表名一律加 hmi_ 前缀：同一个库里还住着内容、订单、会员，不能被 devices / actions
 * 这种通用词占掉。字段与《261 需求书》§4 对齐，只多两列：
 *   hmi_devices.rc_token_enc  远程令牌用 Crypt 加密存，页面上永不回显明文
 *   hmi_alarms.dup_count      HMI 离线补传会重复上报，用 dedup_key 吞掉重复并计数
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hmi_devices', function (Blueprint $table) {
            $table->id();
            $table->string('machine', 32)->unique();
            $table->string('name', 64)->nullable();
            // 上报 key 只存 HMAC，不存明文；key_hint 给人看得见的前 4 位
            $table->string('key_hash', 64);
            $table->string('key_hint', 16)->nullable();
            $table->string('state', 16)->nullable();
            $table->decimal('rpm', 8, 2)->nullable();
            $table->unsignedInteger('rev')->nullable();
            $table->timestamp('last_seen_at')->nullable()->index();
            // 远程处置通道
            $table->string('rc_host', 64)->nullable();
            $table->unsignedSmallInteger('rc_port')->nullable();
            $table->string('rc_allow_ip', 64)->nullable();
            $table->text('rc_token_enc')->nullable();
            $table->timestamps();
        });

        Schema::create('hmi_alarms', function (Blueprint $table) {
            $table->id();
            $table->string('machine', 32)->index();
            $table->string('code', 32);
            $table->string('item', 64)->nullable();
            // HMI 原文，一个字符都不翻译、不截断
            $table->string('text', 512);
            $table->unsignedInteger('rev')->nullable();
            $table->decimal('rpm', 8, 2)->nullable();
            // 设备侧发生时间（HMI 时钟）与站点收到时间，两个都留
            $table->timestamp('device_ts')->nullable();
            $table->timestamp('recv_at')->index();
            $table->string('dedup_key', 96)->unique();
            $table->unsignedInteger('dup_count')->default(1);
            $table->boolean('handled')->default(false)->index();
            $table->string('handled_by', 64)->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hmi_beats', function (Blueprint $table) {
            $table->id();
            $table->string('machine', 32);
            $table->decimal('rpm', 8, 2)->nullable();
            $table->unsignedInteger('rev')->nullable();
            $table->string('state', 16)->nullable();
            $table->timestamp('recv_at');
            $table->index(['machine', 'recv_at']);
        });

        Schema::create('hmi_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('device_id')->index();
            // cd83 / nd.cfg / nd.actpat / jcq
            $table->string('snap_key', 16);
            $table->longText('body');
            // 内容指纹：一字节没变就不写新版本
            $table->string('body_hash', 40);
            $table->timestamp('taken_at')->index();
            $table->index(['device_id', 'snap_key', 'taken_at']);
        });

        Schema::create('hmi_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('device_id')->index();
            $table->string('machine', 32)->nullable()->index();
            $table->string('actor', 64);
            $table->string('cmd', 64);
            // HMI 回的原文，不做翻译
            $table->text('result')->nullable();
            $table->boolean('ok')->default(false);
            $table->unsignedInteger('ms')->default(0);
            $table->timestamp('started_at')->index();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hmi_raw_posts', function (Blueprint $table) {
            $table->id();
            $table->string('machine', 32)->nullable();
            $table->string('kind', 16)->nullable();
            $table->unsignedInteger('body_len')->default(0);
            $table->string('src_ip', 64)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->timestamp('recv_at')->index();
        });
    }

    public function down(): void
    {
        // 数据表一律不随卸载回滚：值守记录是现场证据，宁可留着。
        // 真要清，由人显式 drop。
    }
};
