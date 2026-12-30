<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEO 模块 · 页面级配置与跳转表（module seo）
 *
 * 为什么单独建表而不是塞进 settings：
 *   页面级配置是「一行一个路径」的记录，会到几千条（花型页 1144 条、机型页 30 条、
 *   产区页 46 条），塞进 key-value 会退化成扫全表字符串匹配。
 *   全局默认仍然走 settings（group=seo），复用平台既有的 Setting 机制。
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('seo_pages')) {
            Schema::create('seo_pages', function (Blueprint $table) {
                $table->id();
                $table->string('path', 255)->unique()->comment('站内路径，支持结尾 * 通配，如 /shop/industries/*');
                $table->string('title', 255)->nullable()->comment('留空则用站点原值');
                $table->string('description', 500)->nullable();
                $table->string('keywords', 255)->nullable();
                $table->string('canonical', 500)->nullable()->comment('留空=自指；填了按填写值输出');
                $table->string('robots', 100)->nullable()->comment('index,follow / noindex,follow 等；留空用全局默认');
                $table->string('og_image', 500)->nullable();
                $table->string('og_title', 255)->nullable();
                $table->string('og_description', 500)->nullable();
                $table->text('jsonld_extra')->nullable()->comment('附加 JSON-LD，填一段合法 JSON 对象或数组');
                $table->unsignedTinyInteger('priority')->default(1)->comment('0=精确(最高) 1=前缀 2=通配(最低)，由路径写法自动判定');
                $table->tinyInteger('status')->default(1)->comment('1 启用 0 停用');
                $table->string('note', 500)->nullable()->comment('给自己看的备注，如「合并 6 个场景词」');
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();

                $table->index(['status', 'priority']);
            });
        }

        if (! Schema::hasTable('seo_redirects')) {
            Schema::create('seo_redirects', function (Blueprint $table) {
                $table->id();
                $table->string('from_path', 255)->unique();
                $table->string('to_url', 500)->comment('可填站内绝对路径或完整 URL');
                $table->unsignedSmallInteger('code')->default(301)->comment('301 永久 / 302 临时');
                $table->unsignedBigInteger('hits')->default(0);
                $table->tinyInteger('enabled')->default(1);
                $table->string('note', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_pages');
        Schema::dropIfExists('seo_redirects');
    }
};
