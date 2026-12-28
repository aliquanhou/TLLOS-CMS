<?php

namespace Tllos;

class Files
{
    public static function put(string $path, string $content, int $mode = 0644): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("无法创建目录：{$dir}");
        }
        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException("写入失败：{$path}");
        }
        @chmod($path, $mode);
    }

    public static function mkdir(string $path, int $mode = 0755): void
    {
        if (!is_dir($path) && !mkdir($path, $mode, true) && !is_dir($path)) {
            throw new \RuntimeException("无法创建目录：{$path}");
        }
    }

    public static function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    /** 目录占用字节数 */
    public static function dirSize(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $total = 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $total += $f->getSize();
            }
        }
        return $total;
    }

    /**
     * 租户实际数据占用：用户资产 + 归档日志，排除可再生的框架缓存。
     * storage/framework 是编译缓存与 session，重建即可，不该计入计费口径。
     */
    public static function tenantUsage(string $root): int
    {
        $root = rtrim($root, '/');
        $paths = [
            'storage/app',
            'storage/logs',
            'public/images',
            'public/uploads',
            'public/files',
            'public/media',
        ];
        $total = 0;
        foreach ($paths as $p) {
            $dir = $root . '/' . $p;
            if (is_dir($dir)) {
                $total += self::dirSize($dir);
            }
        }
        // 兜底：一个都没命中时退回 storage 全量，避免显示 0
        return $total > 0 ? $total : self::dirSize($root . '/storage');
    }
}
