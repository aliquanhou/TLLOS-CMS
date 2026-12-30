<?php

namespace App\Core\Content;

use Illuminate\Support\Facades\DB;

/**
 * 通用元数据仓储（W-02）
 *
 * 通用元数据机制：任意对象挂任意键值，值统一按 JSON/字符串存，
 * 读取时尝试 JSON 解码，取不到就按字符串返回。
 *
 * 目标表：post_meta / term_meta / user_meta（结构一致，列名不同）
 */
class MetaRepository
{
    private const TABLES = [
        'post' => ['table' => 'post_meta', 'key' => 'post_id'],
        'term' => ['table' => 'term_meta', 'key' => 'term_id'],
        'user' => ['table' => 'user_meta', 'key' => 'user_id'],
    ];

    public function get(string $type, int $id): array
    {
        $conf = $this->conf($type);
        $rows = DB::table($conf['table'])->where($conf['key'], $id)->get(['meta_key', 'meta_value']);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->meta_key] = $this->decode($r->meta_value);
        }

        return $out;
    }

    public function getOne(string $type, int $id, string $key, $default = null)
    {
        $conf = $this->conf($type);
        $val = DB::table($conf['table'])
            ->where($conf['key'], $id)
            ->where('meta_key', $key)
            ->value('meta_value');

        return $val === null ? $default : $this->decode($val);
    }

    /** 单键写入（存在则更新） */
    public function set(string $type, int $id, string $key, $value): void
    {
        $conf = $this->conf($type);
        $key = trim($key);
        if ($key === '') {
            return;
        }

        $encoded = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);

        DB::table($conf['table'])->updateOrInsert(
            [$conf['key'] => $id, 'meta_key' => $key],
            ['meta_value' => $encoded, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** 批量写入（键值数组，逐键 upsert；值为 null 表示删除该键） */
    public function sync(string $type, int $id, array $pairs): void
    {
        foreach ($pairs as $key => $value) {
            if ($value === null) {
                $this->delete($type, $id, (string) $key);
            } else {
                $this->set($type, $id, (string) $key, $value);
            }
        }
    }

    public function delete(string $type, int $id, string $key): void
    {
        $conf = $this->conf($type);
        DB::table($conf['table'])->where($conf['key'], $id)->where('meta_key', $key)->delete();
    }

    /** 对象被彻底删除时清空其全部元数据 */
    public function purge(string $type, int $id): void
    {
        $conf = $this->conf($type);
        DB::table($conf['table'])->where($conf['key'], $id)->delete();
    }

    private function conf(string $type): array
    {
        if (!isset(self::TABLES[$type])) {
            throw new \InvalidArgumentException('不支持的元数据类型：' . $type);
        }

        return self::TABLES[$type];
    }

    private function decode(?string $raw)
    {
        if ($raw === null) {
            return null;
        }

        $trim = trim($raw);
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            $decoded = json_decode($trim, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $raw;
    }
}
