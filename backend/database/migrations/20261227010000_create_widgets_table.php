<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 小工具（widget）：页面上的可配置组件块
 *
 * 每个 widget 实例一行，而不是塞进一条巨大的序列化数组；
 * 否则改一条要整条读改写，也没法按区域查。
 * 这里一列一行，区域、排序、启停、设置都是独立字段，能直接按区域查、能排序、能审计。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('widgets', function (Blueprint $table) {
            $table->id();
            $table->string('area', 32)->index()->comment('区域键：sidebar / after_content / footer1-3');
            $table->string('type', 32)->comment('组件类型：text / html / links / recent / categories / search');
            $table->string('title', 120)->nullable()->comment('块标题，可空');
            $table->json('settings')->nullable()->comment('类型相关配置');
            $table->unsignedInteger('sort')->default(0);
            $table->tinyInteger('status')->default(1)->comment('1 显示 0 隐藏');
            $table->timestamps();
            $table->index(['area', 'status', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('widgets');
    }
};
