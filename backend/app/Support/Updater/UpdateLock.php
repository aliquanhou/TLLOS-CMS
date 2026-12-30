<?php

namespace App\Support\Updater;

/**
 * 升级互斥锁（纯文件操作）
 *
 * 升级过程中途被杀掉（ssh 掉线、Ctrl-C、运维手滑），锁文件会留下。
 * 所以锁里写 pid 与时间：超过 ttl 就视为僵锁可以抢，而不是让人手工去删文件。
 */
final class UpdateLock
{
    public function __construct(
        private string $file,
        private int $ttlSeconds = 1800
    ) {
    }

    public function path(): string
    {
        return $this->file;
    }

    /** 拿到锁返回 true；被活锁挡住返回 false */
    public function acquire(): bool
    {
        $dir = dirname($this->file);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('无法创建锁目录：' . $dir);
        }

        $fh = @fopen($this->file, 'c+');
        if ($fh === false) {
            throw new \RuntimeException('无法打开锁文件：' . $this->file);
        }

        try {
            if (!flock($fh, LOCK_EX | LOCK_NB)) {
                return false;
            }

            $raw = stream_get_contents($fh) ?: '';
            $info = json_decode($raw, true);

            if (is_array($info) && $this->isStale($info)) {
                // 僵锁：接管
            } elseif (is_array($info) && !empty($info['pid'])) {
                fclose($fh);
                return false;
            }

            $payload = json_encode([
                'pid' => getmypid(),
                'at' => date('c'),
                'host' => gethostname() ?: '',
                'command' => $_SERVER['argv'][0] ?? 'artisan',
            ], JSON_UNESCAPED_UNICODE);

            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) $payload);
            fflush($fh);
            flock($fh, LOCK_UN);
            fclose($fh);

            return true;
        } catch (\Throwable $e) {
            @fclose($fh);
            throw $e;
        }
    }

    public function release(): void
    {
        if (is_file($this->file)) {
            @unlink($this->file);
        }
    }

    /** 当前持锁者信息（没有返回空数组） */
    public function holder(): array
    {
        if (!is_file($this->file)) {
            return [];
        }

        $info = json_decode((string) file_get_contents($this->file), true);

        return is_array($info) ? $info : [];
    }

    /** 僵锁判定：时间超 ttl，或本机 pid 已不在 */
    public function isStale(array $info): bool
    {
        $at = strtotime((string) ($info['at'] ?? '')) ?: 0;
        if ($at > 0 && (time() - $at) > $this->ttlSeconds) {
            return true;
        }

        $pid = (int) ($info['pid'] ?? 0);
        $host = (string) ($info['host'] ?? '');
        $sameHost = $host === '' || $host === (gethostname() ?: '');

        if ($pid > 0 && $sameHost && function_exists('posix_kill')) {
            return !@posix_kill($pid, 0);
        }

        return false;
    }
}
