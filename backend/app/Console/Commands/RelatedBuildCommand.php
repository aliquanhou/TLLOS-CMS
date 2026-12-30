<?php

namespace App\Console\Commands;

use App\Core\Content\RelatedService;
use Illuminate\Console\Command;

class RelatedBuildCommand extends Command
{
    protected $signature = 'tllos:related:build {--post= : 只重建某条内容} {--limit=8 : 每条保留几个相关项}';

    protected $description = '重建自动相关内容（前台的「相关内容」由这张表驱动）';

    public function handle(RelatedService $related): int
    {
        $post = $this->option('post');
        $limit = max(1, (int) $this->option('limit'));

        if ($post !== null) {
            $n = $related->rebuild((int) $post, $limit);
            $this->info("内容 #{$post} 写入 {$n} 条相关项");

            return self::SUCCESS;
        }

        $start = microtime(true);
        $n = $related->rebuildAll();
        $this->info(sprintf('重建 %d 条内容的相关项，用时 %.1fs', $n, microtime(true) - $start));

        return self::SUCCESS;
    }
}
