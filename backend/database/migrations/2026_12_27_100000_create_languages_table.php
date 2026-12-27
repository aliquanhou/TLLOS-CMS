<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 语言注册表（多语言地基 G-I18N-2）
 *
 * 为什么要有这张表：
 *   以前"代码认识哪些语言"写死在 config/i18n.php，加一种语言要改代码 + 重新发版。
 *   站点的语言是运营配置，不该是代码常量。落库之后：
 *     · 后台能直接开/关语言、设默认、调顺序；
 *     · 加语言 = 插一行 + 准备 PO，不动代码；
 *     · 多租户各开各的语言，互不影响。
 *   config/i18n.php 保留为「种子与兜底」：表为空或读不到时仍能跑起来。
 *
 * 状态语义：
 *   seed     —— 系统预置，未启用（界面词条还没有，不开给访客）
 *   active   —— 已启用并在前台可见
 *   preview  —— 已启用但仅管理员可见（给译者校对用）
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('languages')) {
            Schema::create('languages', function (Blueprint $table) {
                $table->id();
                $table->string('locale', 16)->unique()->comment('Laravel locale，如 zh_CN / en / pt_BR');
                $table->string('code', 12)->index()->comment('URL 段，如 zh / en / pt');
                $table->string('name', 64)->comment('英文名，给后台与日志看');
                $table->string('native', 64)->comment('本地名，给语言切换器看');
                $table->string('direction', 3)->default('ltr')->comment('ltr / rtl');
                $table->boolean('enabled')->default(false)->comment('本站是否启用');
                $table->boolean('is_default')->default(false)->comment('是否本站默认语言（全局唯一）');
                $table->string('status', 16)->default('seed')->comment('seed / active / preview');
                $table->string('source', 16)->default('seed')->comment('seed / manual');
                $table->integer('sort')->default(0);
                $table->timestamps();

                $table->index(['enabled', 'sort']);
            });
        }

        if (DB::table('languages')->count() > 0) {
            return;
        }

        // 预置全球市场常用语言。默认只开中文与英文，其余等词条齐了再一键启用。
        $rows = [
            ['zh_CN', 'zh', 'Chinese (Simplified)', '简体中文', 'ltr', true, true, 'active', 10],
            ['en', 'en', 'English', 'English', 'ltr', true, false, 'active', 20],
            ['zh_TW', 'zh-tw', 'Chinese (Traditional)', '繁體中文', 'ltr', false, false, 'seed', 30],
            ['ja', 'ja', 'Japanese', '日本語', 'ltr', false, false, 'seed', 40],
            ['ko', 'ko', 'Korean', '한국어', 'ltr', false, false, 'seed', 50],
            ['de', 'de', 'German', 'Deutsch', 'ltr', false, false, 'seed', 60],
            ['fr', 'fr', 'French', 'Français', 'ltr', false, false, 'seed', 70],
            ['es', 'es', 'Spanish', 'Español', 'ltr', false, false, 'seed', 80],
            ['pt', 'pt', 'Portuguese', 'Português', 'ltr', false, false, 'seed', 90],
            ['ru', 'ru', 'Russian', 'Русский', 'ltr', false, false, 'seed', 100],
            ['it', 'it', 'Italian', 'Italiano', 'ltr', false, false, 'seed', 110],
            ['ar', 'ar', 'Arabic', 'العربية', 'rtl', false, false, 'seed', 120],
            ['tr', 'tr', 'Turkish', 'Türkçe', 'ltr', false, false, 'seed', 130],
            ['vi', 'vi', 'Vietnamese', 'Tiếng Việt', 'ltr', false, false, 'seed', 140],
            ['th', 'th', 'Thai', 'ไทย', 'ltr', false, false, 'seed', 150],
            ['id', 'id', 'Indonesian', 'Bahasa Indonesia', 'ltr', false, false, 'seed', 160],
            ['hi', 'hi', 'Hindi', 'हिन्दी', 'ltr', false, false, 'seed', 170],
            ['nl', 'nl', 'Dutch', 'Nederlands', 'ltr', false, false, 'seed', 180],
            ['pl', 'pl', 'Polish', 'Polski', 'ltr', false, false, 'seed', 190],
            ['he', 'he', 'Hebrew', 'עברית', 'rtl', false, false, 'seed', 200],
        ];

        $now = now();
        foreach ($rows as [$locale, $code, $name, $native, $dir, $enabled, $isDefault, $status, $sort]) {
            DB::table('languages')->insert([
                'locale' => $locale,
                'code' => $code,
                'name' => $name,
                'native' => $native,
                'direction' => $dir,
                'enabled' => $enabled,
                'is_default' => $isDefault,
                'status' => $status,
                'source' => 'seed',
                'sort' => $sort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('languages');
    }
};
