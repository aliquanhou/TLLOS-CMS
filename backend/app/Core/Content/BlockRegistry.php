<?php

namespace App\Core\Content;

/**
 * 内容块注册表访问 + 数据校验
 *
 * 职责：
 *  1) 把 config/blocks.php 的声明式注册表暴露给后台插入器（list/registry）
 *  2) 校验并归一化前端提交的 blocks 数组（白名单 + 字段级校验 + 默认值回填）
 *
 * 安全口径：块类型必须先存在于注册表，未注册类型一律丢弃并记入 rejected，
 * 不允许"前端传什么就存什么"（否则等于给编辑器开了任意结构注入口）。
 */
class BlockRegistry
{
    /** @var array|null */
    protected static $cache = null;

    public static function all(): array
    {
        if (static::$cache === null) {
            static::$cache = (array) config('blocks.blocks', []);
        }
        return static::$cache;
    }

    public static function groups(): array
    {
        return (array) config('blocks.groups', []);
    }

    public static function has(string $type): bool
    {
        return isset(static::all()[$type]);
    }

    public static function definition(string $type): ?array
    {
        return static::all()[$type] ?? null;
    }

    /** 后台插入器用：把注册表整理成前端可直接渲染的清单 */
    public static function registry(): array
    {
        $out = [];
        foreach (static::all() as $type => $def) {
            $out[] = [
                'type'   => $type,
                'label'  => $def['label'] ?? $type,
                'icon'   => $def['icon'] ?? '',
                'group'  => $def['group'] ?? 'basic',
                'desc'   => $def['desc'] ?? '',
                'fields' => array_values($def['fields'] ?? []),
            ];
        }
        return $out;
    }

    /**
     * 校验并归一化
     *
     * @param  mixed $blocks 前端传来的 blocks（数组或 JSON 字符串）
     * @return array{blocks: array, rejected: array, errors: array}
     */
    public static function validate($blocks): array
    {
        if (is_string($blocks)) {
            $decoded = json_decode($blocks, true);
            $blocks = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($blocks)) {
            $blocks = [];
        }

        $clean = [];
        $rejected = [];
        $errors = [];

        foreach ($blocks as $i => $block) {
            $type = is_array($block) ? (string) ($block['type'] ?? '') : '';
            if ($type === '' || !static::has($type)) {
                $rejected[] = ['index' => $i, 'type' => $type, 'reason' => '未注册的块类型'];
                continue;
            }

            $def = static::definition($type);
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            $row = ['type' => $type, 'data' => []];

            foreach ((array) ($def['fields'] ?? []) as $field) {
                $name = $field['name'] ?? null;
                if (!$name) {
                    continue;
                }
                $value = array_key_exists($name, $data) ? $data[$name] : ($field['default'] ?? null);
                $normalized = static::normalizeField($field, $value, $errors, $type . '.' . $name);
                if ($normalized === false) {
                    // 必填缺失
                    $errors[] = ['path' => $type . '.' . $name, 'message' => '必填字段为空'];
                    $normalized = $field['default'] ?? null;
                }
                $row['data'][$name] = $normalized;
            }

            // 只保留注册表声明过的字段，多余字段丢弃
            if (isset($block['id']) && is_string($block['id']) && $block['id'] !== '') {
                $row['id'] = substr($block['id'], 0, 64);
            }
            $clean[] = $row;
        }

        return ['blocks' => $clean, 'rejected' => $rejected, 'errors' => $errors];
    }

    /**
     * 单字段归一化；必填为空返回 false
     *
     * @return mixed|false
     */
    protected static function normalizeField(array $field, $value, array &$errors, string $path)
    {
        $type = $field['type'] ?? 'text';
        $required = (bool) ($field['required'] ?? false);

        if ($type === 'repeater') {
            $items = is_array($value) ? $value : [];
            $out = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $row = [];
                $empty = true;
                foreach ((array) ($field['item'] ?? []) as $sub) {
                    $sn = $sub['name'] ?? null;
                    if (!$sn) {
                        continue;
                    }
                    $sv = $item[$sn] ?? ($sub['default'] ?? null);
                    $row[$sn] = is_scalar($sv) ? trim((string) $sv) : '';
                    if ($row[$sn] !== '') {
                        $empty = false;
                    }
                }
                if (!$empty) {
                    $out[] = $row;
                }
            }
            if ($required && count($out) === 0) {
                return false;
            }
            return $out;
        }

        if ($type === 'table') {
            $columns = array_column((array) ($field['columns'] ?? []), 'name');
            $rows = is_array($value) ? $value : [];
            $out = [];
            foreach ($rows as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $row = [];
                $empty = true;
                foreach ($columns as $col) {
                    $cv = $r[$col] ?? '';
                    $row[$col] = is_scalar($cv) ? trim((string) $cv) : '';
                    if ($row[$col] !== '') {
                        $empty = false;
                    }
                }
                // 整行全空的表格行直接丢弃，避免存空行
                if (!$empty) {
                    $out[] = $row;
                }
            }
            if ($required && count($out) === 0) {
                return false;
            }
            return $out;
        }

        if ($type === 'number') {
            if ($value === null || $value === '') {
                return $required ? false : null;
            }
            return is_numeric($value) ? $value + 0 : 0;
        }

        if ($type === 'select') {
            $opts = array_map(static fn ($o) => (string) ($o['value'] ?? ''), (array) ($field['options'] ?? []));
            $v = is_scalar($value) ? (string) $value : '';
            if ($v === '' || !in_array($v, $opts, true)) {
                $v = (string) ($field['default'] ?? ($opts[0] ?? ''));
            }
            return $v;
        }

        // text / textarea / richtext / media
        $v = is_scalar($value) ? trim((string) $value) : '';
        if ($v === '') {
            if ($required) {
                return false;
            }
            return '';
        }

        // 富文本保留标签但剔除脚本类内容（前台渲染前还有一层，这里先兜底）
        if ($type === 'richtext') {
            $v = preg_replace('#<\s*(script|iframe|object|embed)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $v);
            $v = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', (string) $v);
        }

        $max = $type === 'text' ? 2000 : 100000;
        if (mb_strlen($v) > $max) {
            $errors[] = ['path' => $path, 'message' => '超出长度上限，已截断'];
            $v = mb_substr($v, 0, $max);
        }

        return $v;
    }

    /** 简化文本（用于自动摘要/纯文本导出） */
    public static function plainText(array $blocks): string
    {
        $parts = [];
        foreach ($blocks as $b) {
            $data = (array) ($b['data'] ?? []);
            foreach ($data as $k => $v) {
                if (is_string($v) && $v !== '' && in_array($k, ['text', 'title', 'desc', 'caption'], true)) {
                    $parts[] = strip_tags($v);
                }
            }
        }
        return trim(implode(' ', $parts));
    }
}
