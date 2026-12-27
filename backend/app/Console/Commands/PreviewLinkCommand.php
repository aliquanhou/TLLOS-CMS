<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * 生成内容预览链接（2026-12-27）
 *
 *   php artisan tllos:preview-link 760
 *   php artisan tllos:preview-link 760 --ttl=2
 *
 * 草稿、待审、定时、私有的内容在公开 URL 上一律 404（这是对的）。
 * 但发布前总得有人看一眼。前台没有登录态（商城是 token 的 SPA），所以用签名 URL：
 * 链接本身带签名，改一个字符就失效；默认 24 小时过期；页面 noindex、不涨浏览量。
 *
 * 也可以在后台调用接口生成（后续接后台按钮），命令行是同一个签名逻辑。
 */
class PreviewLinkCommand extends Command
{
    protected $signature = 'tllos:preview-link {id : 内容 ID}
        {--ttl=24 : 有效期（小时）}';

    protected $description = '生成内容的预览签名链接（草稿/待审/定时/私有内容发布前查看）';

    public function handle(): int
    {
        $id = (int) $this->argument('id');
        $ttl = max(1, min(720, (int) $this->option('ttl')));

        $post = DB::table('posts')->where('id', $id)->whereNull('deleted_at')->first(['id', 'title', 'post_type', 'status']);

        if (!$post) {
            $this->error("没有找到 ID 为 {$id} 的内容。");

            return self::FAILURE;
        }

        $labels = [0 => '草稿', 1 => '已发布', 2 => '待审核', 3 => '回收站', 4 => '定时发布', 5 => '私有'];

        $url = URL::temporarySignedRoute('content.preview', now()->addHours($ttl), ['id' => $id]);

        $this->newLine();
        $this->line("  内容：{$post->title}（{$post->post_type}，ID {$id}）");
        $this->line('  状态：' . ($labels[(int) $post->status] ?? $post->status));
        $this->line("  有效期：{$ttl} 小时");
        $this->newLine();
        $this->info($url);
        $this->newLine();
        $this->line('  提示：这条链接自带签名，转发给哪个审稿人都能看；过期后重新生成即可。');

        return self::SUCCESS;
    }
}
