<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 字段的三个「可检索属性」：可筛选 / 可排序 / 可搜索（C-03）
 *
 * 为什么放在字段定义上而不是写死在代码里：
 *   内容类型是数据、字段也是数据，那么「这个字段能不能当筛选维度」也必须是数据。
 *   否则后台加一个类型，前台想按它筛，就得改 PHP —— 又退回硬编码字段的老路。
 *
 * 三列默认 0：不声明就当业务字段，不在前台露出来，避免把内部字段（成本、备注）
 * 误当公开筛选条件。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('field_defs', function (Blueprint $table) {
            if (!Schema::hasColumn('field_defs', 'filterable')) {
                $table->tinyInteger('filterable')->default(0)->after('show_in_front')
                    ->comment('1=前台可作为筛选维度');
            }
            if (!Schema::hasColumn('field_defs', 'sortable')) {
                $table->tinyInteger('sortable')->default(0)->after('filterable')
                    ->comment('1=前台可作为排序维度');
            }
            if (!Schema::hasColumn('field_defs', 'searchable')) {
                $table->tinyInteger('searchable')->default(0)->after('sortable')
                    ->comment('1=纳入站内搜索（当前 site.search 已覆盖全部元数据，此列用于 API 与索引）');
            }
        });

        // 既有数据按现状回填：前台已展示的数字/枚举字段默认允许筛选与排序，
        // 这样升级后不用手工点一遍就能用。
        foreach (['number', 'select', 'date', 'bool'] as $type) {
            \Illuminate\Support\Facades\DB::table('field_defs')
                ->where('type', $type)
                ->where('show_in_front', 1)
                ->update(['filterable' => 1, 'sortable' => 1, 'searchable' => 1]);
        }
        \Illuminate\Support\Facades\DB::table('field_defs')
            ->where('type', 'text')
            ->where('show_in_front', 1)
            ->update(['searchable' => 1]);
    }

    public function down(): void
    {
        Schema::table('field_defs', function (Blueprint $table) {
            foreach (['filterable', 'sortable', 'searchable'] as $col) {
                if (Schema::hasColumn('field_defs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
