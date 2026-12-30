<?php

namespace App\Support\Updater;

/**
 * 更新包内的 manifest.json（纯数据，不碰文件系统）
 *
 * 外层清单（站点上那份 JSON）只负责「告诉你有没有新版、包在哪、包的 sha256」；
 * 包内这份才是「这一版到底改了什么」，必须由包自己带着，
 * 因为外层的说明可能过期，而包里的文件不会。
 */
final class Manifest
{
    public const REQUIRED = ['version', 'files'];

    private function __construct(
        public array $data,
        public array $errors
    ) {
    }

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return new self([], ['manifest 不是合法 JSON']);
        }

        $m = new self($data, []);
        $m->errors = $m->validate();

        return $m;
    }

    public static function fromArray(array $data): self
    {
        $m = new self($data, []);
        $m->errors = $m->validate();

        return $m;
    }

    public function isValid(): bool
    {
        return $this->errors === [];
    }

    public function version(): string
    {
        return VersionGate::normalize((string) ($this->data['version'] ?? ''));
    }

    public function released(): string
    {
        return (string) ($this->data['released'] ?? '');
    }

    public function channel(): string
    {
        return strtolower((string) ($this->data['channel'] ?? 'stable'));
    }

    public function minPhp(): string
    {
        return (string) ($this->data['min_php'] ?? '');
    }

    /** 允许从哪个版本起升（低于它要求先升中间版本） */
    public function requires(): string
    {
        return (string) ($this->data['requires'] ?? '');
    }

    public function notes(): string
    {
        return (string) ($this->data['notes'] ?? '');
    }

    public function fileEntries(): array
    {
        $out = [];
        foreach ((array) ($this->data['files'] ?? []) as $f) {
            if (!is_array($f)) {
                continue;
            }
            $out[] = [
                'path' => (string) ($f['path'] ?? ''),
                'sha256' => strtolower((string) ($f['sha256'] ?? '')),
                'size' => (int) ($f['size'] ?? 0),
            ];
        }

        return $out;
    }

    public function deleteEntries(): array
    {
        $out = [];
        foreach ((array) ($this->data['delete'] ?? []) as $p) {
            if (is_string($p) && $p !== '') {
                $out[] = $p;
            }
        }

        return $out;
    }

    /** 包里带的迁移文件（相对包根 migrations/ 的名字 + sha256） */
    public function migrations(): array
    {
        $out = [];
        foreach ((array) ($this->data['migrations'] ?? []) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $out[] = [
                'file' => (string) ($m['file'] ?? ''),
                'sha256' => strtolower((string) ($m['sha256'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * 校验：宁可多报一条，不要在「半信半疑」的状态下开写。
     */
    public function validate(): array
    {
        $e = [];

        foreach (self::REQUIRED as $k) {
            if (!array_key_exists($k, $this->data)) {
                $e[] = '缺少字段：' . $k;
            }
        }
        if ($e !== []) {
            return $e;
        }

        if (!VersionGate::isValid($this->version())) {
            $e[] = '版本号不合法：' . $this->version();
        }
        if (!VersionGate::isChannel($this->channel())) {
            $e[] = '渠道不合法：' . $this->channel();
        }
        if ($this->minPhp() !== '' && !preg_match('/^(?:>=|<=|>|<|=|\^)?\d+(?:\.\d+){0,2}$/', $this->minPhp())) {
            $e[] = 'min_php 写法不支持：' . $this->minPhp();
        }
        if ($this->requires() !== '' && !VersionGate::isValid($this->requires())) {
            $e[] = 'requires 写法不合法：' . $this->requires();
        }

        if (!is_array($this->data['files'])) {
            $e[] = 'files 必须是数组';
            return $e;
        }
        if ($this->data['files'] === []) {
            $e[] = 'files 为空：这一版没有要写的文件？';
        }

        foreach ($this->fileEntries() as $i => $f) {
            if (!FilePlan::isSafeRelative($f['path'])) {
                $e[] = "files[$i] 路径不安全：" . ($f['path'] ?: '(空)');
            }
            if (!preg_match('/^[0-9a-f]{64}$/', $f['sha256'])) {
                $e[] = "files[$i] sha256 不合法：" . $f['path'];
            }
        }

        foreach ($this->deleteEntries() as $i => $p) {
            if (!FilePlan::isSafeRelative($p)) {
                $e[] = "delete[$i] 路径不安全：" . $p;
            }
            if (FilePlan::isProtected($p)) {
                $e[] = 'delete 指向受保护文件：' . $p;
            }
        }

        foreach ($this->migrations() as $i => $m) {
            if (!preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}_[A-Za-z0-9_]+\.php$/', $m['file'])) {
                $e[] = "migrations[$i] 文件名不像迁移：" . $m['file'];
            }
            if (!preg_match('/^[0-9a-f]{64}$/', $m['sha256'])) {
                $e[] = "migrations[$i] sha256 不合法：" . $m['file'];
            }
        }

        return $e;
    }
}
