<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 补齐「业务代码一直在用、建表迁移却从没定义」的列。
 *
 * 来由（2026-12-30 查实）：tenant_demo 当年是手工 ALTER 加的这几列，迁移里没有；
 * 于是每开一个新租户，装完首页就 500 —— Unknown column 'c2.name_en'。
 * hmi 租户是靠临时 DDL 救回来的，那是掩盖问题，不是修问题。
 *
 * 规矩两条：
 *   1. 只加「缺的」列：已有这些列的库（demo/shop/hmi）跑这条迁移是空操作，可重复执行；
 *   2. down() 只删本迁移真正加过的列（记在 storage/app/drift-columns-added.json），
 *      绝不删别人手工加过的 —— 删错列比不删更糟。
 *
 * 不加 after()：SQLite 不认列位置，加了会让本地 sqlite 回归跑不通，
 * 而列序对 Laravel 与业务都无影响。
 */
return new class extends Migration
{
    /**
     * 表 => [列名 => 定义]
     *
     * 类型/长度/默认值都对齐 tenant_demo 的实况（information_schema 逐列核过），
     * 让新租户与历史租户结构完全一致。
     */
    private function columns(): array
    {
        return [
            'products' => [
                'name_en' => fn (Blueprint $t) => $t->string('name_en', 255)->nullable(),
            ],
            'product_categories' => [
                'name_en' => fn (Blueprint $t) => $t->string('name_en', 128)->nullable(),
            ],
            'user_levels' => [
                'name_en' => fn (Blueprint $t) => $t->string('name_en', 64)->nullable(),
            ],
            'order_refunds' => [
                // 这个列当初被加到了 orders，refund 表一直没有
                'settled_at' => fn (Blueprint $t) => $t->timestamp('settled_at')->nullable(),
            ],
            'merchant_categories' => [
                'parent_id' => fn (Blueprint $t) => $t->bigInteger('parent_id')->default(0),
                // 默认 '/' 而不是 '':与 tenant_demo 这个标准租户对齐,
                // 空串会让"根分类"的 path 语义变成空路径,新租户一上来就是脏的
                'path' => fn (Blueprint $t) => $t->string('path', 255)->default('/'),
                'level' => fn (Blueprint $t) => $t->integer('level')->nullable(),
                'deposit' => fn (Blueprint $t) => $t->decimal('deposit', 10, 2)->default(0),
                'qualifications' => fn (Blueprint $t) => $t->text('qualifications')->nullable(),
            ],
        ];
    }

    private function journal(): string
    {
        return storage_path('app/drift-columns-added.json');
    }

    /** @return array<int,string> */
    private function loadAdded(): array
    {
        $file = $this->journal();
        if (!is_file($file)) {
            return [];
        }

        $rows = json_decode((string) file_get_contents($file), true);

        return is_array($rows) ? array_values(array_filter($rows, 'is_string')) : [];
    }

    /** @param array<int,string> $added */
    private function saveAdded(array $added): void
    {
        $added = array_values(array_unique($added));
        $dir = dirname($this->journal());
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        file_put_contents($this->journal(), json_encode($added, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function up(): void
    {
        $added = $this->loadAdded();

        foreach ($this->columns() as $table => $cols) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($cols as $name => $def) {
                if (Schema::hasColumn($table, $name)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $t) use ($def) {
                    $def($t);
                });

                $added[] = $table . '.' . $name;
            }
        }

        $this->saveAdded($added);
    }

    public function down(): void
    {
        $added = $this->loadAdded();

        foreach ($added as $one) {
            $parts = explode('.', $one, 2);
            if (count($parts) !== 2) {
                continue;
            }

            [$table, $col] = $parts;
            if (Schema::hasTable($table) && Schema::hasColumn($table, $col)) {
                Schema::table($table, function (Blueprint $t) use ($col) {
                    $t->dropColumn($col);
                });
            }
        }

        @unlink($this->journal());
    }
};
