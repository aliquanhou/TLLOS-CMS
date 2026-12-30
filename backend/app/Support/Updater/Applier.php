<?php

namespace App\Support\Updater;

/**
 * 落地动作（只碰文件系统，不认识 Laravel）
 *
 * 单独拆出来的理由和 FilePlan 一样：这是真正会改线上字节的一层，
 * 必须能在没有框架的环境里被直接打——用真 tar 包、真文件、真 sha 校验跑一遍，
 * 而不是「命令跑起来看着没报错」就算完。
 */
final class Applier
{
    /**
     * 原子写：先写同目录临时文件，再 rename 覆盖。
     * 目的只有一个——不留半截 PHP。写一半断电，线上仍然读到完整的旧文件。
     */
    public static function put(string $dst, string $content): void
    {
        $dir = dirname($dst);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('建不了目录：' . $dir);
        }

        $tmp = $dst . '.tllos-new-' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $content) !== strlen($content)) {
            @unlink($tmp);
            throw new \RuntimeException('写不进去：' . $dst);
        }
        if (!@rename($tmp, $dst)) {
            @unlink($tmp);
            throw new \RuntimeException('替换失败：' . $dst);
        }
    }

    /**
     * 按计划把 staging 里的文件写到安装根目录。
     * 每个文件写前都重算 sha256，和清单不符就整批中止（此时前面的写入由调用方按快照回滚）。
     */
    public static function applyWrites(string $root, string $staging, array $plan): int
    {
        $count = 0;

        foreach (array_merge($plan['create'] ?? [], $plan['replace'] ?? []) as $item) {
            $rel = (string) $item['path'];
            $src = $staging . '/files/' . $rel;

            if (!is_file($src)) {
                throw new \RuntimeException('包里缺文件：' . $rel);
            }
            if (hash_file('sha256', $src) !== (string) $item['sha256']) {
                throw new \RuntimeException('sha256 不符：' . $rel);
            }

            self::put(FilePlan::resolve($root, $rel), (string) file_get_contents($src));
            $count++;
        }

        foreach ($plan['delete'] ?? [] as $item) {
            $rel = (string) $item['path'];
            $dst = FilePlan::resolve($root, $rel);
            if (!@unlink($dst)) {
                throw new \RuntimeException('删不掉：' . $rel);
            }
            $count++;
        }

        return $count;
    }

    /**
     * 按快照把代码恢复到升级前：
     *   原来有的 → 拷回原字节并核对 sha；原来没有的 → 删掉。
     * 返回实际处理的文件数。
     */
    public static function restoreFromSnapshot(string $root, string $snapshot, array $paths): int
    {
        $state = json_decode((string) @file_get_contents($snapshot . '/state.json'), true) ?: [];
        $map = [];
        foreach (($state['ops'] ?? []) as $op) {
            $map[(string) $op['path']] = $op;
        }

        $done = 0;

        foreach (array_unique($paths) as $rel) {
            $rel = (string) $rel;
            $dst = FilePlan::resolve($root, $rel);
            $op = $map[$rel] ?? null;

            if ($op === null) {
                continue;
            }

            if (!empty($op['existed'])) {
                $backup = $snapshot . '/files/' . $rel;
                if (!is_file($backup)) {
                    continue;
                }
                $dir = dirname($dst);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                if (!@copy($backup, $dst)) {
                    throw new \RuntimeException('回滚拷不回：' . $rel);
                }
                if (!empty($op['sha256']) && hash_file('sha256', $dst) !== $op['sha256']) {
                    throw new \RuntimeException('回滚后 sha 不符：' . $rel);
                }
                $done++;
                continue;
            }

            if (is_file($dst)) {
                @unlink($dst);
                $done++;
            }
        }

        return $done;
    }
}
