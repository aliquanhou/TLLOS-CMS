<?php

namespace App\Console\Commands;

use App\Core\Content\PatternAttrs;
use App\Models\FieldDef;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 花型工艺参数收口命令（2026-12-27）
 *
 * 把 products.specs 里的花型参数搬进字段系统（post_meta + field_defs），
 * 让内容内核的筛选 / 参数表只依赖内容表，不再 join products。
 *
 *   php artisan patterns:sync            补字段定义 + 全量回填
 *   php artisan patterns:sync --check    只校验两边是否一致（不一致退出码 1）
 *   php artisan patterns:sync --dry      只报告将要写多少行，不落库
 */
class SyncPatternAttrs extends Command
{
    protected $signature = 'patterns:sync {--check : 只校验，不写库} {--dry : 只统计，不写库}';

    protected $description = '把花型工艺参数从 products.specs 收口到字段系统（post_meta）';

    /** 字段定义：键 => [标签, 类型, 单位, 前台显示, 排序] */
    protected const DEFS = [
        'pattern_width'  => ['花宽', 'number', '针', 1, 10],
        'pattern_height' => ['花高', 'number', '针', 1, 20],
        'repeat_colors'  => ['色数', 'number', '色', 1, 30],
        'color_bits'     => ['位深', 'number', 'bit', 1, 40],
        'pattern_format' => ['格式', 'text', '', 1, 50],
        'file_bytes'     => ['文件大小', 'number', '字节', 0, 60],
    ];

    public function handle(): int
    {
        $check = (bool) $this->option('check');
        $dry = (bool) $this->option('dry') || $check;

        if (!Schema::hasTable('products') || !Schema::hasTable('post_meta')) {
            $this->error('缺表：products 或 post_meta 不存在，命令中止。');

            return self::FAILURE;
        }

        if (!$dry) {
            $this->seedDefs();
        }

        $rows = DB::table('products as p')
            ->join('posts as s', 's.id', '=', 'p.id')
            ->where('s.post_type', 'product')
            ->select(['p.id', 'p.specs'])
            ->orderBy('p.id')
            ->get();

        $written = 0;
        $skipped = 0;
        $drift = [];
        $samples = $rows->take(30)->pluck('id')->all();
        $existing = PatternAttrs::batch(array_map('intval', $rows->pluck('id')->all()));

        foreach ($rows as $row) {
            $specs = json_decode((string) $row->specs, true);
            if (!is_array($specs)) {
                $skipped++;
                continue;
            }

            $want = $this->sortKeys(PatternAttrs::normalize($specs));
            $have = $this->sortKeys($existing[(int) $row->id] ?? []);

            // 校验模式：只比差异，不动库
            if ($want !== $have) {
                $drift[] = (int) $row->id;
            }

            if ($dry) {
                if ($want !== $have) {
                    $written++;
                }
                continue;
            }

            PatternAttrs::save((int) $row->id, $specs);
            $written++;
        }

        if ($check) {
            $this->info(sprintf('校验完成：商品 %d 条，specs 与字段系统不一致 %d 条。', $rows->count(), count($drift)));
            if ($drift !== []) {
                $this->warn('前 20 个不一致的 id：' . implode(', ', array_slice($drift, 0, 20)));

                return self::FAILURE;
            }

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%s：商品 %d 条，需写 %d 条，跳过（specs 空）%d 条。',
            $dry ? '预演' : '回填完成',
            $rows->count(),
            $written,
            $skipped
        ));

        if (!$dry) {
            $this->info('字段定义已就绪（product 类型 ' . count(self::DEFS) . ' 个字段）。');
        }

        return self::SUCCESS;
    }

    /** 补齐 product 类型的花型参数字段定义，已存在则更新标签/排序/单位 */
    protected function seedDefs(): void
    {
        foreach (self::DEFS as $key => [$label, $type, $unit, $front, $sort]) {
            $options = $unit !== '' ? ['unit' => $unit] : null;

            FieldDef::updateOrCreate(
                ['post_type' => 'product', 'key' => $key],
                [
                    'label' => $label,
                    'type' => $type,
                    'options' => $options,
                    'show_in_front' => $front,
                    'sort' => $sort,
                    'status' => 1,
                ]
            );
        }
    }

    /** 键排序后再比，避免顺序差异被当成不一致 */
    protected function sortKeys(array $a): array
    {
        ksort($a);

        return $a;
    }
}
