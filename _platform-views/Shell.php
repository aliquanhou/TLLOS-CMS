<?php

namespace Tllos;

/**
 * 外部命令执行。全部走 exec，返回 [退出码, 输出]。
 */
class Shell
{
    /**
     * @param bool $keepStderr 为 true 时不自动追加 2>&1，由调用方自己决定 stderr 去向
     */
    public static function run(string $cmd, ?string $cwd = null, ?array $env = null, bool $keepStderr = false): array
    {
        $out = [];
        $code = 0;

        // php-fpm 的 clear_env 会把 PATH 清空，exec 就找不到 mysqldump/tar 这些命令
        $path = getenv('PATH');
        if ($path === false || trim((string) $path) === '') {
            putenv('PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin');
        }

        $prevCwd = null;
        if ($cwd !== null) {
            $prevCwd = getcwd();
            @chdir($cwd);
        }

        $prevEnv = null;
        if ($env !== null) {
            $prevEnv = [];
            foreach ($env as $k => $v) {
                $prevEnv[$k] = getenv($k);
                putenv($k . '=' . $v);
            }
        }

        exec($keepStderr ? $cmd : $cmd . ' 2>&1', $out, $code);

        if ($env !== null) {
            foreach ($prevEnv as $k => $v) {
                putenv($v === false ? $k : $k . '=' . $v);
            }
        }
        if ($prevCwd !== null) {
            @chdir($prevCwd);
        }

        return [$code, implode("\n", $out)];
    }

    public static function must(string $cmd, string $what): string
    {
        [$code, $out] = self::run($cmd);
        if ($code !== 0) {
            throw new \RuntimeException("{$what} 失败（退出码 {$code}）：\n{$out}");
        }
        return $out;
    }

    /** 后台启动一个 PHP 脚本，立即返回，不阻塞请求 */
    public static function detach(string $cmd, string $logFile): void
    {
        $full = sprintf('nohup %s >> %s 2>&1 &', $cmd, escapeshellarg($logFile));
        exec($full);
    }
}
