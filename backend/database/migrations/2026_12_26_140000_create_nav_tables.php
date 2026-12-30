<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 前台导航（地基 G-06）
 *
 * admin_menus 只负责后台菜单；这里存前台导航，与主题解耦。
 * 一个 key 对应一套导航（main / footer / mobile…），items 支持树形与外链。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nav_menus')) {
            Schema::create('nav_menus', function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->unique('uk_nav_key')->comment('main/footer/mobile');
                $table->string('name', 100);
                $table->string('description', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('nav_items')) {
            Schema::create('nav_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('menu_id');
                $table->unsignedBigInteger('parent_id')->default(0);
                $table->string('type', 20)->default('link')->comment('link/post/page/category/custom');
                $table->unsignedBigInteger('object_id')->default(0)->comment('type 对应的对象 id');
                $table->string('title', 100);
                $table->string('url', 500)->nullable();
                $table->string('icon', 255)->nullable();
                $table->string('target', 10)->default('_self');
                $table->integer('sort')->default(0);
                $table->tinyInteger('status')->default(1);
                $table->timestamps();

                $table->index(['menu_id', 'parent_id', 'sort'], 'idx_nav_items');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nav_items');
        Schema::dropIfExists('nav_menus');
    }
};
