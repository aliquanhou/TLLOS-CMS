<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 模块安装记录（E-03）
 *
 * 记「这个模块是从哪儿来的」：上传包名、sha256、安装人、装了多少文件。
 * 有了这张表，才能回答「服务器上的模块是不是我装的那一个」，卸载时也知道要清什么。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('module_installs')) {
            return;
        }

        Schema::create('module_installs', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('title', 100)->default('');
            $table->string('version', 30)->default('');
            $table->string('type', 20)->default('business');
            $table->string('source', 20)->default('upload');   // upload / market / builtin
            $table->string('package_name', 200)->default('');
            $table->char('checksum', 64)->default('');          // 安装包 sha256
            $table->unsignedInteger('files')->default(0);
            $table->unsignedBigInteger('installed_by')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_installs');
    }
};
