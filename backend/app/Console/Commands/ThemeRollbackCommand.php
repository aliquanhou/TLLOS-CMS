<?php

namespace App\Console\Commands;

use App\Core\Theme\ThemeManager;
use Illuminate\Console\Command;

/**
 * 主题回滚（T-07）
 *
 * 换主题前会记下原主题（storage/app/previous_theme），这条命令切回去。
 * 来回切也成立：回滚会再记一次"切换前"，所以连续 rollback 等于在最近两个主题间切换。
 */
class ThemeRollbackCommand extends Command
{
    protected $signature = 'tllos:theme:rollback';

    protected $description = '切回上一个主题（换主题前的那一个）';

    public function handle(ThemeManager $theme): int
    {
        $current = $theme->activeKey();
        $previous = $theme->previousKey();

        if ($previous === null) {
            $this->error('没有可回滚的主题（还没切换过，或者上一个主题已被删除）。');
            $this->line('当前主题：' . $current);

            return self::FAILURE;
        }

        if (!$theme->setActive($previous)) {
            $this->error('回滚失败：主题目录不见了。');

            return self::FAILURE;
        }

        $this->info("已从 {$current} 切回 {$previous}");

        return self::SUCCESS;
    }
}
