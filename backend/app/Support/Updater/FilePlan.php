<?php

namespace App\Support\Updater;

/**
 * 文件计划（纯函数）：把「更新包说要放这些文件」翻译成「具体要做哪些动作」
 *
 * 这一层是升级器唯一的写前闸门，凡是路径不安全、动到不该动的文件，
 * 都在这里被拦住，而不是等到 file_put_contents 已经把线上覆盖了才发现。
 */
final class FilePlan
{
    /**
     * 更新包永远不许碰的东西（相对安装根目录，即 backend/）。
     * 这些是「环境身份」与「用户数据」，只能由人自己改。
     */
    public const PROTECTED_PATHS = [
        '.env',
        'version.json',
        'database/database.sqlite',
    ];

    /** 这些目录整体受保护（数据/密钥/上传物/仓库元信息） */
    public const PROTECTED_DIRS = [
        '.git',
        'storage',
        'public/uploads',
        'public/storage',
    ];

    /**
     * 相对路径安全判定：只允许 a/b/c.php 这种形式。
     * 拒绝绝对路径、盘符、反斜杠、空段、. 与 ..
     */
    public static function isSafeRelative(string $path): bool
    {
        if ($path === '' || $path !== trim($path)) {
            return false;
        }
        if (str_contains($path, "\0") || str_contains($path, '\\')) {
            return false;
        }
        if ($path[0] === '/' || preg_match('/^[A-Za-z]:/', $path)) {
            return false;
        }

        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                return false;
            }
        }

        return true;
    }

    public static function isProtected(string $path): bool
    {
        $p = str_replace('\\', '/', $path);
        while (str_starts_with($p, './')) {
            $p = substr($p, 2);
        }
        $p = ltrim($p, '/');

        if (in_array($p, self::PROTECTED_PATHS, true)) {
            return true;
        }

        foreach (self::PROTECTED_DIRS as $dir) {
            if ($p === $dir || str_starts_with($p, $dir . '/')) {
                return true;
            }
        }

        // .env 与 .env.local 之类；.env.example 是模板，允许随包更新
        if (preg_match('#^\.env(\..+)?$#', $p) && $p !== '.env.example') {
            return true;
        }
        if (preg_match('#\.bak(-|$)|~$|\.swp$#', $p)) {
            return true;
        }

        return false;
    }

    /**
     * 解析安装根目录下的相对路径，并拒绝穿过任何现存符号链接。
     *
     * 词法路径检查无法识别 root/link -> /outside 这种目录链接；
     * 因此每次计划和实际写入前都逐段检查，避免沿链接写到安装目录之外。
     */
    public static function resolve(string $root, string $rel): string
    {
        if (!self::isSafeRelative($rel)) {
            throw new \RuntimeException('非法相对路径：' . $rel);
        }

        $realRoot = realpath($root);
        if ($realRoot === false || !is_dir($realRoot)) {
            throw new \RuntimeException('安装根目录不存在：' . $root);
        }

        $rootPath = rtrim(str_replace('\\', '/', $realRoot), '/');
        $segments = explode('/', $rel);
        $cursor = $rootPath;
        $last = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            $cursor .= '/' . $segment;

            if (is_link($cursor)) {
                throw new \RuntimeException('路径经过符号链接，拒绝操作：' . $rel);
            }

            if ($index < $last && file_exists($cursor) && !is_dir($cursor)) {
                throw new \RuntimeException('路径父级不是目录：' . $rel);
            }
        }

        return $cursor;
    }

    /** 折叠 ./ 与 a/../b，不依赖文件是否存在 */
    public static function normalizePath(string $path): string
    {
        $abs = str_starts_with($path, '/');
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $seg;
        }

        return ($abs ? '/' : '') . implode('/', $out);
    }

    /**
     * 生成计划。
     *
     * @param  array<int,array{path:string,sha256:string}>  $entries  要写入的文件（含 sha256）
     * @param  array<int,string>  $deletes  要删除的相对路径
     * @return array{create:array,replace:array,same:array,delete:array,delete_missing:array,errors:array,bytes:int,files:int}
     */
    public static function build(array $entries, array $deletes, string $root): array
    {
        $plan = [
            'create' => [],
            'replace' => [],
            'same' => [],
            'delete' => [],
            'delete_missing' => [],
            'errors' => [],
            'bytes' => 0,
            'files' => count($entries),
        ];

        $seen = [];

        foreach ($entries as $e) {
            $path = (string) ($e['path'] ?? '');
            $sha = strtolower((string) ($e['sha256'] ?? ''));

            if (!self::isSafeRelative($path)) {
                $plan['errors'][] = '非法路径：' . ($path ?: '(空)');
                continue;
            }
            if (!preg_match('/^[0-9a-f]{64}$/', $sha)) {
                $plan['errors'][] = 'sha256 格式不对：' . $path;
                continue;
            }
            if (isset($seen[$path])) {
                $plan['errors'][] = '重复文件：' . $path;
                continue;
            }
            $seen[$path] = true;

            if (self::isProtected($path)) {
                $plan['errors'][] = '试图覆盖受保护文件：' . $path;
                continue;
            }

            $target = self::resolve($root, $path);
            $size = (int) ($e['size'] ?? 0);

            if (!is_file($target)) {
                $plan['create'][] = ['path' => $path, 'sha256' => $sha, 'size' => $size];
                $plan['bytes'] += $size;
                continue;
            }

            $cur = hash_file('sha256', $target);
            if ($cur === $sha) {
                $plan['same'][] = ['path' => $path];
                continue;
            }

            $plan['replace'][] = ['path' => $path, 'sha256' => $sha, 'size' => $size, 'before' => $cur];
            $plan['bytes'] += $size;
        }

        foreach ($deletes as $path) {
            $path = (string) $path;
            if (!self::isSafeRelative($path)) {
                $plan['errors'][] = '非法删除路径：' . ($path ?: '(空)');
                continue;
            }
            if (self::isProtected($path)) {
                $plan['errors'][] = '试图删除受保护文件：' . $path;
                continue;
            }

            $target = self::resolve($root, $path);
            if (is_file($target)) {
                $plan['delete'][] = ['path' => $path];
            } else {
                $plan['delete_missing'][] = ['path' => $path];
            }
        }

        return $plan;
    }

    /** 计划里所有会改动文件的动作（用于快照） */
    public static function touchedPaths(array $plan): array
    {
        $paths = [];
        foreach (array_merge($plan['create'], $plan['replace'], $plan['delete']) as $item) {
            $paths[] = $item['path'];
        }

        return $paths;
    }

    public static function hasChanges(array $plan): bool
    {
        return $plan['create'] !== [] || $plan['replace'] !== [] || $plan['delete'] !== [];
    }
}
