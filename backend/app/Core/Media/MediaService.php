<?php

namespace App\Core\Media;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 媒体库服务（地基 G-04）
 *
 * 职责：
 *  1. 登记：文件落盘后记入 media 表，按内容 sha1 去重（同一文件只存一份）；
 *  2. 缩略图：图片自动生成 480px 宽缩略图，供后台列表使用；
 *  3. 引用：业务侧通过 attach / detach 维护 ref_count，删除时按引用保护。
 */
class MediaService
{
    /**
     * 多尺寸规格（W-08）：
     * thumbnail 150 / medium 300 / large 1024，另加 1536 与 2048 两档大图。
     * 按宽度等比缩放，原图小于目标宽度则跳过该档。
     */
    public const SIZES = [
        'thumbnail' => 150,
        'medium'    => 300,
        'large'     => 1024,
        'w1536'     => 1536,
        'w2048'     => 2048,
    ];

    /** @var string */
    protected string $disk = 'public';

    /**
     * 登记一份已落盘的文件。
     *
     * @param string      $relativePath 相对 storage/app/public 的路径
     * @param string      $mime
     * @param int         $size
     * @param string|null $originalName
     * @param int         $uploaderId
     * @return array{id:int,url:string,duplicated:bool,thumb:string|null}
     */
    public function record(string $relativePath, string $mime, int $size, ?string $originalName = null, int $uploaderId = 0): array
    {
        $absolute = Storage::disk($this->disk)->path($relativePath);
        $hash = @sha1_file($absolute) ?: sha1($relativePath . $size);

        $existing = DB::table('media')->where('hash', $hash)->first();
        if ($existing) {
            // 命中已有媒体：删掉这次重复落盘的文件，复用原记录
            if ($existing->path !== $relativePath) {
                @Storage::disk($this->disk)->delete($relativePath);
            }

            return [
                'id'         => (int) $existing->id,
                'url'        => $existing->url,
                'duplicated' => true,
                'thumb'      => $existing->thumb_path ? '/storage/' . $existing->thumb_path : null,
            ];
        }

        [$width, $height] = $this->dimensions($absolute, $mime);
        $thumb = $this->makeThumb($relativePath, $absolute, $mime);
        $sizes = $this->makeSizes($relativePath, $absolute, $mime);

        $id = DB::table('media')->insertGetId([
            'disk'        => $this->disk,
            'path'        => $relativePath,
            'url'         => '/storage/' . $relativePath,
            'name'        => $originalName,
            'mime'        => $mime,
            'ext'         => pathinfo($relativePath, PATHINFO_EXTENSION),
            'size'        => $size,
            'width'       => $width,
            'height'      => $height,
            'hash'        => $hash,
            'thumb_path'  => $thumb,
            'sizes'       => $sizes ? json_encode($sizes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'uploader_id' => $uploaderId,
            'ref_count'   => 0,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return [
            'id'         => $id,
            'url'        => '/storage/' . $relativePath,
            'duplicated' => false,
            'thumb'      => $thumb ? '/storage/' . $thumb : null,
        ];
    }

    /**
     * 业务引用 +1（商品主图、文章封面等挂上时调用）
     */
    public function attach(int $mediaId, int $delta = 1): void
    {
        if ($mediaId <= 0) {
            return;
        }

        DB::table('media')->where('id', $mediaId)->increment('ref_count', $delta);
        DB::table('media')->where('id', $mediaId)->update(['updated_at' => now()]);
    }

    /**
     * 业务解除引用 -1（不允许减到负数）
     */
    public function detach(int $mediaId, int $delta = 1): void
    {
        if ($mediaId <= 0) {
            return;
        }

        DB::table('media')
            ->where('id', $mediaId)
            ->where('ref_count', '>=', $delta)
            ->decrement('ref_count', $delta);
    }

    /**
     * 删除媒体：仍被引用时拒绝（返回 false）。
     */
    public function delete(int $mediaId, bool $force = false): bool
    {
        $row = DB::table('media')->where('id', $mediaId)->first();
        if (!$row) {
            return false;
        }

        if ((int) $row->ref_count > 0 && !$force) {
            return false;
        }

        @Storage::disk($row->disk)->delete($row->path);
        if (!empty($row->thumb_path)) {
            @Storage::disk($row->disk)->delete($row->thumb_path);
        }

        DB::table('media')->where('id', $mediaId)->delete();

        return true;
    }

    /**
     * 按 SIZES 生成多档尺寸图，返回 [尺寸名 => ['file','width','height']]。
     * 非图片或 GD 不可用时返回空数组。
     */
    protected function makeSizes(string $relativePath, string $absolute, string $mime): array
    {
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !function_exists('imagecreatetruecolor')) {
            return [];
        }

        $info = @getimagesize($absolute);
        if (!$info) {
            return [];
        }

        [$w, $h] = $info;
        $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($absolute),
            'image/png'  => @imagecreatefrompng($absolute),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolute) : null,
            default      => null,
        };
        if (!$src) {
            return [];
        }

        $out = [];
        foreach (self::SIZES as $name => $targetWidth) {
            if ($w <= $targetWidth) {
                continue;
            }

            $nw = $targetWidth;
            $nh = max(1, (int) round($h * ($targetWidth / $w)));
            $dst = imagecreatetruecolor($nw, $nh);

            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
            }

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

            $sizedRelative = preg_replace('/\.[a-z0-9]+$/i', '-' . $targetWidth . '.' . $ext, $relativePath);
            if (!$sizedRelative || $sizedRelative === $relativePath) {
                $sizedRelative = $relativePath . '-' . $targetWidth . '.' . $ext;
            }

            $sizedAbsolute = Storage::disk($this->disk)->path($sizedRelative);
            @mkdir(dirname($sizedAbsolute), 0755, true);

            $ok = match ($ext) {
                'jpg', 'jpeg' => @imagejpeg($dst, $sizedAbsolute, 86),
                'png'         => @imagepng($dst, $sizedAbsolute, 6),
                'webp'        => function_exists('imagewebp') ? @imagewebp($dst, $sizedAbsolute, 86) : false,
                default       => false,
            };

            // M-03：JPEG/PNG 尺寸图同时出一份同宽 WebP（必须在 imagedestroy 之前编码）。
            // 只多做一次编码，前台就能用 <picture> 让支持 WebP 的浏览器省三到五成流量，
            // 原图保持不动（用户下载的仍是原格式）。
            $webpRelative = null;
            if ($ok && in_array($ext, ['jpg', 'jpeg', 'png'], true) && function_exists('imagewebp')) {
                $candidate = preg_replace('/\.[a-z0-9]+$/i', '.webp', $sizedRelative);
                $candidateAbsolute = Storage::disk($this->disk)->path($candidate);
                if ($candidateAbsolute && @imagewebp($dst, $candidateAbsolute, 82) && file_exists($candidateAbsolute)) {
                    $webpRelative = $candidate;
                }
            }

            imagedestroy($dst);

            if ($ok && file_exists($sizedAbsolute)) {
                $entry = [
                    'file'   => $sizedRelative,
                    'width'  => $nw,
                    'height' => $nh,
                ];
                if ($webpRelative) {
                    $entry['webp'] = $webpRelative;
                }

                $out[$name] = $entry;
            }
        }

        imagedestroy($src);

        return $out;
    }

    /**
     * @return array{0:int|null,1:int|null}
     */
    protected function dimensions(string $absolute, string $mime): array
    {
        if (!str_starts_with($mime, 'image/') || !function_exists('getimagesize')) {
            return [null, null];
        }

        $info = @getimagesize($absolute);

        return $info ? [(int) $info[0], (int) $info[1]] : [null, null];
    }

    /**
     * 生成 480px 宽缩略图（JPEG），非图片返回 null。
     */
    protected function makeThumb(string $relativePath, string $absolute, string $mime): ?string
    {
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || !function_exists('imagecreatetruecolor')) {
            return null;
        }

        $info = @getimagesize($absolute);
        if (!$info) {
            return null;
        }

        [$w, $h] = $info;
        if ($w <= 480) {
            return null; // 小图不需要缩略图
        }

        $src = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($absolute),
            'image/png'  => @imagecreatefrompng($absolute),
            'image/webp' => @imagecreatefromwebp($absolute),
            default      => null,
        };
        if (!$src) {
            return null;
        }

        $nw = 480;
        $nh = (int) round($h * (480 / $w));
        $dst = imagecreatetruecolor($nw, $nh);

        // PNG 保留透明
        if ($mime === 'image/png') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $thumbRelative = preg_replace('/\.(jpe?g|png|webp)$/i', '-thumb.jpg', $relativePath);
        if ($thumbRelative === $relativePath) {
            $thumbRelative = $relativePath . '-thumb.jpg';
        }

        $thumbAbsolute = Storage::disk($this->disk)->path($thumbRelative);
        @mkdir(dirname($thumbAbsolute), 0755, true);
        imagejpeg($dst, $thumbAbsolute, 82);

        imagedestroy($src);
        imagedestroy($dst);

        return file_exists($thumbAbsolute) ? $thumbRelative : null;
    }
}
