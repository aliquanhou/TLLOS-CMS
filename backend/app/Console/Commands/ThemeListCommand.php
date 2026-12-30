<?php

namespace App\Console\Commands;

use App\Core\Theme\ThemeManager;
use Illuminate\Console\Command;

/** 看当前主题与继承链（T-03） */
class ThemeListCommand extends Command
{
    protected $signature = 'tllos:theme:list';

    protected $description = '列出全部主题，并显示当前主题的继承链';

    public function handle(ThemeManager $theme): int
    {
        $all = $theme->all();
        $active = $theme->activeKey();
        $chain = $theme->chain();

        $rows = [];
        foreach ($all as $key => $meta) {
            $rows[] = [
                $key === $active ? '●' : '',
                $key,
                (string) ($meta['title'] ?? ''),
                (string) ($meta['version'] ?? ''),
                (string) ($meta['parent'] ?? ''),
                $meta['has_views'] ? '有' : '—',
            ];
        }

        $this->table(['', 'key', '名称', '版本', '父主题', '视图'], $rows);

        $this->line('当前主题：' . $active);
        if (count($chain) > 1) {
            $this->line('继承链：' . implode(' → ', $chain) . ' → 内核');
        } else {
            $this->line('继承链：' . $active . ' → 内核（无父主题）');
        }

        $prev = $theme->previousKey();
        if ($prev !== null) {
            $this->line('可回滚到：' . $prev . '（tllos:theme:rollback）');
        }

        return self::SUCCESS;
    }
}
