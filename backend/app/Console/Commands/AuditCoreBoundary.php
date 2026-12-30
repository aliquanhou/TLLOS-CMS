<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Finder\Finder;

/**
 * 内核边界审计：内核目录里不许直接碰商城的表和模块
 *
 * 为什么要这条门禁：商城是内容系统上的一个可停用模块，内核（内容 / 外观 / 字段 / API / 权限）
 * 必须离开商城也能跑。一旦内核代码里出现 DB::table('orders')，商城就从"模块"退化成了"地基"，
 * 以后想单独发布内核、想开源给别人用，都得先回来拆线。
 *
 * 判据只有两条：
 *   1. 内核文件里出现商城表名（products / orders / payments …）
 *   2. 内核文件里 use 了商城模块的类（App\Modules\Order\…）
 *
 * 确实无法避免的关联（例如商品归档要取价格），在那一行写注释
 *   // core-boundary-ok: 说明为什么允许
 * 审计会跳过带标记的行——不是给个豁免就完了，是强制把理由写在代码里。
 *
 * 用法：php artisan core:audit [--strict]
 *   默认只报告；--strict 时有越界就以退出码 1 结束（给 CI / 发布脚本用）
 */
class AuditCoreBoundary extends Command
{
    protected $signature = 'core:audit {--strict : 有越界时以非 0 退出}';

    protected $description = '检查内核是否直接依赖商城表或商城模块（保证商城可整体停用）';

    /** 内核目录：这些是"内容系统本体"，必须能脱离商城运行 */
    protected const CORE_PATHS = [
        'app/Core',
        'app/Modules/Content',
        'app/Modules/Decorate',
        'app/Modules/Permission',
        'app/Modules/ApiHub',
    ];

    /** 商城表名：内核不许直接查 */
    protected const SHOP_TABLES = [
        'products', 'orders', 'order_items', 'payments', 'refunds',
        'coupons', 'cart_items', 'merchants', 'user_addresses',
        'product_skus', 'seckills', 'group_buys', 'distributors',
    ];

    /** 商城模块：内核不许 use */
    protected const SHOP_MODULES = [
        'Product', 'Order', 'Cart', 'Pay', 'Payment', 'Refund', 'AfterSale',
        'Marketing', 'Distribute', 'Inventory', 'ShopCenter', 'Channel',
        'Finance', 'Merchant',
    ];

    public function handle(): int
    {
        $base = base_path();
        $hits = [];
        $scanned = 0;

        foreach (self::CORE_PATHS as $rel) {
            $dir = $base . '/' . $rel;
            if (!is_dir($dir)) {
                continue;
            }

            $finder = (new Finder())->files()->in($dir)->name('*.php');
            foreach ($finder as $file) {
                $scanned++;
                $lines = file($file->getRealPath(), FILE_IGNORE_NEW_LINES) ?: [];

                foreach ($lines as $i => $line) {
                    if (str_contains($line, 'core-boundary-ok')) {
                        continue;
                    }

                    $why = null;

                    foreach (self::SHOP_TABLES as $table) {
                        if (preg_match("/table\\(\\s*['\"]" . preg_quote($table, '/') . "['\"]/", $line)
                            || preg_match("/\\bjoin\\(\\s*['\"]" . preg_quote($table, '/') . "\\b/", $line)) {
                            $why = '表 ' . $table;
                            break;
                        }
                    }

                    if ($why === null) {
                        foreach (self::SHOP_MODULES as $mod) {
                            if (str_contains($line, 'App\\Modules\\' . $mod . '\\')) {
                                $why = '模块 ' . $mod;
                                break;
                            }
                        }
                    }

                    if ($why !== null) {
                        $hits[] = [
                            'file' => str_replace($base . '/', '', $file->getRealPath()),
                            'line' => $i + 1,
                            'why' => $why,
                            'code' => trim($line),
                        ];
                    }
                }
            }
        }

        $this->newLine();
        $this->line('内核边界审计 · 扫描 ' . $scanned . ' 个文件（' . implode(' / ', self::CORE_PATHS) . '）');

        if ($hits === []) {
            $this->info('通过：内核没有直接依赖商城表或商城模块。');
            return self::SUCCESS;
        }

        $this->warn('发现 ' . count($hits) . ' 处越界（内核直接摸到了商城）：');
        $this->newLine();

        foreach ($hits as $h) {
            $this->line(sprintf(
                '  <fg=yellow>%s:%d</>  [%s]',
                $h['file'],
                $h['line'],
                $h['why']
            ));
            $this->line('      ' . mb_substr($h['code'], 0, 120));
        }

        $this->newLine();
        $this->line('处理方式二选一：');
        $this->line('  1. 改成经接口 / 事件取数，把商城细节留在商城模块里；');
        $this->line('  2. 确实必须在核心里读商城数据时，在该行加注释 // core-boundary-ok: 理由。');

        return $this->option('strict') ? self::FAILURE : self::SUCCESS;
    }
}
