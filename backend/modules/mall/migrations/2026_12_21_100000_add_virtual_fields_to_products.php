<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 数字商品（图案商城）支持：
 * - is_virtual     标记该商品为可在线下载的虚拟商品
 * - download_file  私有目录 storage/app/private/patterns/ 下的源文件相对路径
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'is_virtual')) {
                $table->tinyInteger('is_virtual')->default(0)->after('is_free_shipping')->comment('虚拟商品：1=可在线下载');
            }
            if (!Schema::hasColumn('products', 'download_file')) {
                $table->string('download_file', 255)->nullable()->after('is_virtual')->comment('虚拟商品源文件相对路径');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'download_file')) {
                $table->dropColumn('download_file');
            }
            if (Schema::hasColumn('products', 'is_virtual')) {
                $table->dropColumn('is_virtual');
            }
        });
    }
};
