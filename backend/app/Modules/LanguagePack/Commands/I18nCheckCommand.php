<?php

namespace App\Modules\LanguagePack\Commands;

use App\Core\I18n\LanguageRegistry;
use App\Modules\LanguagePack\Services\PackService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 多语言门禁：上线前跑一遍，防止「新加了界面但没补译文」这种慢性病。
 *
 * 用法：
 *   php artisan i18n:check                      界面词条覆盖率（启用语言必须 100%）
 *   php artisan i18n:check --content            连内容层（文章/商品/分类）一起看
 *   php artisan i18n:check --min=95             允许少量未译（发布期临时放宽）
 *   php artisan i18n:check --json               机读输出，给流水线用
 *
 * 退出码：0 通过；1 有未达标项（可直接当 CI 卡点）。
 */
class I18nCheckCommand extends Command
{
    protected $signature = 'i18n:check
        {--content : 同时检查内容翻译覆盖率}
        {--min=100 : 界面词条覆盖率下限（百分比）}
        {--content-min=0 : 内容翻译覆盖率下限，0 表示只报告不拦截}
        {--json : 输出 JSON}';

    protected $description = '多语言覆盖率门禁：界面词条 + 内容翻译';

    public function handle(PackService $packs, LanguageRegistry $registry): int
    {
        $min = (float) $this->option('min');
        $contentMin = (float) $this->option('content-min');
        $json = (bool) $this->option('json');

        $enabled = $registry->enabled();
        $coverage = $packs->coverage('zh_CN', 0);

        $report = ['languages' => [], 'content' => [], 'failed' => []];

        foreach ($enabled as $locale => $meta) {
            $domains = $coverage[$locale] ?? [];
            unset($domains['_total']);
            $total = $coverage[$locale]['_total'] ?? ['base' => 0, 'translated' => 0, 'percent' => 0.0];

            $row = [
                'locale' => $locale,
                'code' => $meta['code'],
                'native' => $meta['native'],
                'percent' => (float) $total['percent'],
                'base' => (int) $total['base'],
                'translated' => (int) $total['translated'],
                'domains' => [],
            ];

            foreach ($domains as $domain => $d) {
                $row['domains'][$domain] = [
                    'base' => $d['base'],
                    'translated' => $d['translated'],
                    'percent' => $d['percent'],
                ];
            }

            // 基准语言本身就是原文，不参与覆盖率门禁
            if ($locale !== 'zh_CN' && $row['percent'] < $min) {
                $report['failed'][] = "{$locale} 界面词条覆盖率 {$row['percent']}% < {$min}%";
            }

            // 启用了却没有 PO 目录，等于整个界面都回落英语，必须拦住
            if ($locale !== 'zh_CN' && $row['base'] === 0) {
                $report['failed'][] = "{$locale} 已启用但没有语言包（po/{$locale}/ 不存在）";
            }

            $report['languages'][] = $row;
        }

        if ($this->option('content')) {
            $report['content'] = $this->contentCoverage($enabled, $contentMin, $report);
        }

        if ($json) {
            $this->line(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            $this->render($report);
        }

        return $report['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }

    protected function render(array $report): void
    {
        $rows = [];
        foreach ($report['languages'] as $l) {
            $rows[] = [
                $l['locale'],
                $l['code'],
                $l['native'],
                $l['translated'] . '/' . $l['base'],
                $l['percent'] . '%',
                implode(' · ', array_map(
                    fn ($d, $v) => $d . ' ' . $v['percent'] . '%',
                    array_keys($l['domains']),
                    $l['domains']
                )),
            ];
        }
        $this->table(['语言', 'URL 段', '本地名', '已译/总数', '覆盖率', '分域'], $rows);

        if (! empty($report['content'])) {
            $crows = [];
            foreach ($report['content'] as $c) {
                $crows[] = [$c['type'], $c['total'], $c['translated_avg'], $c['percent'] . '%'];
            }
            $this->table(['内容类型', '条目数', '平均已译语言数', '覆盖率'], $crows);
        }

        if ($report['failed'] === []) {
            $this->info('✓ 多语言门禁通过');

            return;
        }

        $this->error('✗ 未达标：');
        foreach ($report['failed'] as $f) {
            $this->line('  - ' . $f);
        }
    }

    /** 内容层覆盖率：每种内容类型里，有多少条已经有译文 */
    protected function contentCoverage(array $enabled, float $contentMin, array &$report): array
    {
        $out = [];
        $locales = array_keys($enabled);
        $targets = array_values(array_filter($locales, fn ($l) => $l !== 'zh_CN'));

        $map = [
            'post' => ['posts', 'post_translations', 'post_id', ['post_type', ['post', 'page', 'product']]],
            'product' => ['products', 'product_translations', 'product_id', []],
            'term' => ['terms', 'term_translations', 'term_id', []],
        ];

        foreach ($map as $type => [$table, $trans, $fk, $where]) {
            try {
                if (! Schema::hasTable($table) || ! Schema::hasTable($trans)) {
                    continue;
                }

                $q = DB::table($table);
                if ($where !== []) {
                    [$col, $vals] = $where;
                    $q->whereIn($col, $vals);
                }
                if (Schema::hasColumn($table, 'deleted_at')) {
                    $q->whereNull('deleted_at');
                }
                $total = $q->count();

                $translatedAvg = 0.0;
                if ($total > 0 && $targets !== []) {
                    $counts = DB::table($trans)
                        ->select('locale', DB::raw('count(distinct ' . $fk . ') as c'))
                        ->whereIn('locale', $targets)
                        ->groupBy('locale')
                        ->pluck('c', 'locale');

                    $sum = 0;
                    foreach ($targets as $t) {
                        $sum += (int) ($counts[$t] ?? 0);
                    }
                    $translatedAvg = round($sum / count($targets), 1);
                }

                $percent = $total > 0 ? round($translatedAvg / $total * 100, 1) : 0.0;
                $out[] = [
                    'type' => $type,
                    'total' => $total,
                    'translated_avg' => $translatedAvg,
                    'percent' => $percent,
                ];

                if ($contentMin > 0 && $percent < $contentMin) {
                    $report['failed'][] = "内容 {$type} 翻译覆盖率 {$percent}% < {$contentMin}%";
                }
            } catch (Throwable $e) {
                // 内容表结构因站点而异，缺表就跳过，不让门禁因环境差异崩掉
            }
        }

        return $out;
    }
}
