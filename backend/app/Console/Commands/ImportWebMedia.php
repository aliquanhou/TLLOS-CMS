<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 把 public/ 下已有的静态图片登记进媒体库。
 *
 * 背景：G-04 上线了媒体库，但素材都还是老路径直连（/images/patterns/...），
 * media 表一条记录都没有，后果是后台无法统一浏览/检索/替换商品图，
 * 封面字段 cover_media_id 也全空。
 *
 * 做法：不复制文件。给 public/ 配一个 web 磁盘，按内容 sha1 去重登记，
 * url 保持原样，前台引用不变；随后回填商品封面并重算引用计数。
 */
class ImportWebMedia extends Command
{
    protected $signature = 'media:import-web
                            {--dir=images : 相对 public 的目录，默认 images}
                            {--dry : 只统计不写库}';

    protected $description = '把 public 下已有静态图片登记进媒体库，并回填商品封面引用';

    /** @var string[] */
    protected array $imageExt = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];

    public function handle(): int
    {
        $dir = trim((string) $this->option('dir'), '/');
        $dry = (bool) $this->option('dry');

        $disk = Storage::disk('web');
        if (!$disk->exists($dir)) {
            $this->error("目录不存在：public/{$dir}");
            return self::FAILURE;
        }

        $files = $disk->allFiles($dir);
        $this->info("扫描 public/{$dir}：共 " . count($files) . ' 个文件');

        $added = 0;
        $skipped = 0;
        $ignored = 0;
        $failed = 0;

        foreach ($files as $path) {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (!in_array($ext, $this->imageExt, true)) {
                $ignored++;
                continue;
            }

            $absolute = $disk->path($path);
            $hash = @sha1_file($absolute);
            if (!$hash) {
                $failed++;
                continue;
            }

            // 内容相同即同一份素材：媒体库按 hash 去重，不重复登记
            if (DB::table('media')->where('hash', $hash)->exists()) {
                $skipped++;
                continue;
            }

            if ($dry) {
                $added++;
                continue;
            }

            $info = @getimagesize($absolute);
            $mime = $info['mime'] ?? ('image/' . ($ext === 'jpg' ? 'jpeg' : $ext));

            DB::table('media')->insert([
                'disk'        => 'web',
                'path'        => $path,
                'url'         => '/' . $path,
                'name'        => basename($path),
                'mime'        => $mime,
                'ext'         => $ext,
                'size'        => @filesize($absolute) ?: 0,
                'width'       => $info[0] ?? null,
                'height'      => $info[1] ?? null,
                'hash'        => $hash,
                'thumb_path'  => null,
                'uploader_id' => 0,
                'ref_count'   => 0,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            $added++;
        }

        $this->table(['项', '数量'], [
            ['新增登记', $added],
            ['已存在（同 hash）', $skipped],
            ['非图片跳过', $ignored],
            ['读取失败', $failed],
        ]);

        if ($dry) {
            $this->warn('dry-run：未写库');
            return self::SUCCESS;
        }

        // 回填封面引用。封面属于内容层，落点是 posts.cover_media_id；
        // 商品的价格库存等扩展字段在 products，两者同 id，按 products.main_image 匹配。
        $linked = DB::update(
            "update posts post
               join products p on p.id = post.id
               join media m on m.url = p.main_image and m.disk = 'web'
                set post.cover_media_id = m.id
              where post.post_type = 'product'
                and post.deleted_at is null
                and (post.cover_media_id is null or post.cover_media_id <> m.id)"
        );
        $this->info("回填内容封面：{$linked} 条");

        // 引用计数：主图或图集中出现即算一次引用
        $refreshed = DB::update(
            "update media m
                set m.ref_count = (
                    select count(*) from products p
                     where p.deleted_at is null
                       and (p.main_image = m.url or p.images like concat('%', m.url, '%'))
                )
              where m.disk = 'web'"
        );
        $this->info("重算引用计数：{$refreshed} 条");

        $total = DB::table('media')->count();
        $noCover = DB::table('posts')
            ->where('post_type', 'product')
            ->whereNull('deleted_at')
            ->whereNull('cover_media_id')
            ->count();

        $this->info("media 总数：{$total}；商品内容无封面：{$noCover} 条");

        if ($noCover > 0) {
            $this->warn('存在未能匹配到媒体记录的商品，检查 main_image 是否为非常规路径或图片文件缺失');
        }

        return self::SUCCESS;
    }
}
