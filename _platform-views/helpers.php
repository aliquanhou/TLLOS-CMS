<?php

if (!function_exists('e')) {
    function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('human_size')) {
    function human_size(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        return round($bytes / 1073741824, 2) . ' GB';
    }
}

if (!function_exists('status_badge')) {
    function status_badge(string $status): string
    {
        $map = [
            'provisioning' => ['开通中', 'warn'],
            'active'       => ['运行中', 'ok'],
            'suspended'    => ['已暂停', 'muted'],
            'failed'       => ['开通失败', 'bad'],
            'deleted'      => ['已删除', 'muted'],
        ];
        [$label, $cls] = $map[$status] ?? [$status, 'muted'];
        return '<span class="badge ' . $cls . '">' . e($label) . '</span>';
    }
}

if (!function_exists('ago')) {
    function ago(?string $dt): string
    {
        if (!$dt) {
            return '—';
        }
        $ts = strtotime($dt);
        $diff = time() - $ts;
        if ($diff < 60) {
            return '刚刚';
        }
        if ($diff < 3600) {
            return intdiv($diff, 60) . ' 分钟前';
        }
        if ($diff < 86400) {
            return intdiv($diff, 3600) . ' 小时前';
        }
        if ($diff < 2592000) {
            return intdiv($diff, 86400) . ' 天前';
        }
        return date('Y-m-d', $ts);
    }
}
