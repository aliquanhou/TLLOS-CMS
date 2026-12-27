<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 补齐「表结构残缺」的几张表。
 *
 * 背景：闭环测试发现 delivery_types / logistics_configs / organizations / departments
 * 四张表只有 id + sort + 时间戳，控制器却在写 name/type/fee 等业务列，
 * 任何一次「新增」都直接 500。dicts 表缺 name，但控制器接受 name 入参。
 *
 * 这里全部按「列不存在才加」处理，可重复执行。
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('delivery_types')) {
            Schema::table('delivery_types', function (Blueprint $t) {
                if (!Schema::hasColumn('delivery_types', 'name')) {
                    $t->string('name', 50)->default('')->comment('配送方式名');
                }
                if (!Schema::hasColumn('delivery_types', 'type')) {
                    $t->string('type', 20)->default('express')->comment('类型');
                }
                if (!Schema::hasColumn('delivery_types', 'fee')) {
                    $t->decimal('fee', 10, 2)->default(0)->comment('运费');
                }
                if (!Schema::hasColumn('delivery_types', 'free_amount')) {
                    $t->decimal('free_amount', 10, 2)->default(0)->comment('满额免运费');
                }
                if (!Schema::hasColumn('delivery_types', 'icon')) {
                    $t->string('icon', 255)->default('')->comment('图标');
                }
                if (!Schema::hasColumn('delivery_types', 'status')) {
                    $t->tinyInteger('status')->default(1)->comment('1启用0停用');
                }
            });
        }

        if (Schema::hasTable('logistics_configs')) {
            Schema::table('logistics_configs', function (Blueprint $t) {
                if (!Schema::hasColumn('logistics_configs', 'name')) {
                    $t->string('name', 50)->default('')->comment('物流名称');
                }
                if (!Schema::hasColumn('logistics_configs', 'code')) {
                    $t->string('code', 50)->default('')->comment('物流编码');
                }
                if (!Schema::hasColumn('logistics_configs', 'config')) {
                    $t->text('config')->nullable()->comment('配置内容');
                }
                if (!Schema::hasColumn('logistics_configs', 'status')) {
                    $t->tinyInteger('status')->default(1)->comment('1启用0停用');
                }
            });
        }

        if (Schema::hasTable('organizations')) {
            Schema::table('organizations', function (Blueprint $t) {
                if (!Schema::hasColumn('organizations', 'parent_id')) {
                    $t->unsignedBigInteger('parent_id')->default(0)->comment('上级');
                }
                if (!Schema::hasColumn('organizations', 'name')) {
                    $t->string('name', 100)->default('')->comment('组织名');
                }
                if (!Schema::hasColumn('organizations', 'type')) {
                    $t->string('type', 20)->default('company')->comment('类型');
                }
                if (!Schema::hasColumn('organizations', 'leader')) {
                    $t->string('leader', 50)->default('')->comment('负责人');
                }
                if (!Schema::hasColumn('organizations', 'status')) {
                    $t->tinyInteger('status')->default(1)->comment('1启用0停用');
                }
            });
        }

        if (Schema::hasTable('departments')) {
            Schema::table('departments', function (Blueprint $t) {
                if (!Schema::hasColumn('departments', 'parent_id')) {
                    $t->unsignedBigInteger('parent_id')->default(0)->comment('上级');
                }
                if (!Schema::hasColumn('departments', 'name')) {
                    $t->string('name', 100)->default('')->comment('部门名');
                }
                if (!Schema::hasColumn('departments', 'leader')) {
                    $t->string('leader', 50)->default('')->comment('负责人');
                }
                if (!Schema::hasColumn('departments', 'phone')) {
                    $t->string('phone', 20)->default('')->comment('联系电话');
                }
                if (!Schema::hasColumn('departments', 'status')) {
                    $t->tinyInteger('status')->default(1)->comment('1启用0停用');
                }
            });
        }

        if (Schema::hasTable('dicts') && !Schema::hasColumn('dicts', 'name')) {
            Schema::table('dicts', function (Blueprint $t) {
                $t->string('name', 100)->default('')->comment('字典名（控制器按 name 写入）');
            });
        }
    }

    public function down(): void
    {
        // 只补不删：这些列已与代码契约绑定，回滚会再次 500
    }
};
