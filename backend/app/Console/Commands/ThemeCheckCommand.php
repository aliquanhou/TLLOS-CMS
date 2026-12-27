<?php

namespace App\Console\Commands;

use App\Core\Theme\ThemeManager;
use Illuminate\Console\Command;

/**
 * T-08：主题兼容性检查
 *
 * 主题市场里最容易踩的坑是「装上发现侧栏没了、菜单没了」——因为主题没声明支持什么。
 * 这里把要求写死成可检查的清单：主题必须能回答「你支持菜单/小工具/模板片段/定制器吗」，
 * 答不上来就是不合格主题，装之前就该拦住。
 */
class ThemeCheckCommand extends Command
{
    protected $signature = 'tllos:theme:check {--key= : 只检查某个主题}';

    protected $description = '检查已安装主题的清单与兼容声明（T-08）';

    protected const REQUIRED = ['key', 'title', 'version'];

    protected const KNOWN_SUPPORTS = [
        'menus', 'widgets', 'sidebar', 'footer-widgets',
        'template-parts', 'customizer', 'block-styles',
        'featured-image', 'site-logo', 'comments', 'search',
    ];

    public function handle(ThemeManager $manager): int
    {
        $only = (string) $this->option('key');
        $themes = $manager->all();
        $bad = 0;

        if ($only !== '') {
            $themes = array_intersect_key($themes, [$only => true]);
            if ($themes === []) {
                $this->error('没有这个主题：' . $only);

                return self::FAILURE;
            }
        }

        $rows = [];
        foreach ($themes as $key => $meta) {
            $problems = [];

            foreach (self::REQUIRED as $field) {
                if (empty($meta[$field])) {
                    $problems[] = '缺少清单字段 ' . $field;
                }
            }

            $supports = $meta['supports'] ?? null;
            if (!is_array($supports) || $supports === []) {
                $problems[] = '未声明 supports（支持哪些能力）';
            } else {
                $unknown = array_diff($supports, self::KNOWN_SUPPORTS);
                if ($unknown) {
                    $problems[] = '未知能力：' . implode('、', $unknown);
                }
            }

            $viewsDir = base_path('themes/' . $key . '/views');
            $hasViews = is_dir($viewsDir);

            $rows[] = [
                $key,
                (string) ($meta['title'] ?? ''),
                (string) ($meta['version'] ?? ''),
                $hasViews ? '有视图' : '纯配置',
                is_array($supports) ? count($supports) : 0,
                $problems ? implode('；', $problems) : 'OK',
            ];

            if ($problems) {
                $bad++;
            }
        }

        $this->table(['key', '名称', '版本', '形态', 'supports', '检查结果'], $rows);

        if ($bad > 0) {
            $this->warn($bad . ' 个主题不满足兼容声明要求');

            return self::FAILURE;
        }

        $this->info('全部主题检查通过（' . count($rows) . ' 个）');

        return self::SUCCESS;
    }
}
