<?php

namespace App\Core\Content;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 花型工艺参数（2026-12-27）
 *
 * 口径：花型的工艺参数只有一份真源——字段系统（post_meta + field_defs）。
 * products.specs 里的同名字段只是商城侧的兼容镜像，读侧一律走这里，写侧由
 * 商城保存时同步进来（ProductContentSync），不允许任何地方再拿 specs 当筛选依据。
 *
 * 为什么必须收口：之前花型参数藏在 products.specs 的 JSON 里，内容内核的筛选器
 * 为了读数不得不 join products，等于内核依赖商城表——商城一停用，筛选就废。
 */
class PatternAttrs
{
    /**
     * 工艺参数：字段键 => [specs 旧键, 类型]
     *
     * 只放「工艺 / 文件本身」的参数。价格、库存、销量属于交易数据，不进内容体系。
     */
    public const MAP = [
        'pattern_width'  => ['key' => 'width',  'type' => 'int'],
        'pattern_height' => ['key' => 'height', 'type' => 'int'],
        'repeat_colors'  => ['key' => 'colors', 'type' => 'int'],
        'color_bits'     => ['key' => 'bits',   'type' => 'int'],
        'file_bytes'     => ['key' => 'bytes',  'type' => 'int'],
        'pattern_format' => ['key' => 'format', 'type' => 'str'],
    ];

    /** 参与筛选 / 展示的数字维度键 */
    public static function numericKeys(): array
    {
        return array_keys(array_filter(self::MAP, fn ($c) => $c['type'] === 'int'));
    }

    /** 全部字段键 */
    public static function keys(): array
    {
        return array_keys(self::MAP);
    }

    /**
     * 从 specs 数组归一出字段值：数字只留正整数，文本去空白并限长
     *
     * @return array<string,int|string>
     */
    public static function normalize(array $specs): array
    {
        $out = [];
        foreach (self::MAP as $metaKey => $conf) {
            $raw = $specs[$conf['key']] ?? null;

            if ($conf['type'] === 'int') {
                if ($raw === null || $raw === '' || !is_numeric($raw)) {
                    continue;
                }
                $n = (int) $raw;
                if ($n > 0) {
                    $out[$metaKey] = $n;
                }
                continue;
            }

            $s = is_string($raw) ? trim($raw) : '';
            if ($s !== '') {
                $out[$metaKey] = mb_substr($s, 0, 16);
            }
        }

        return $out;
    }

    /** 把一份 specs 写进字段值（空值会删掉对应 meta 行） */
    public static function save(int $postId, array $specs): void
    {
        if (!Schema::hasTable('post_meta')) {
            return;
        }

        $attrs = self::normalize($specs);
        $now = now();

        foreach (self::keys() as $metaKey) {
            if (!isset($attrs[$metaKey])) {
                DB::table('post_meta')->where('post_id', $postId)->where('meta_key', $metaKey)->delete();
                continue;
            }
            DB::table('post_meta')->updateOrInsert(
                ['post_id' => $postId, 'meta_key' => $metaKey],
                ['meta_value' => (string) $attrs[$metaKey], 'updated_at' => $now, 'created_at' => $now]
            );
        }
    }

    /** 单条内容的工艺参数 */
    public static function values(int $postId): array
    {
        return self::batch([$postId])[$postId] ?? [];
    }

    /**
     * 批量取工艺参数，一次查完，列表页不做 N+1
     *
     * @param  array<int,int>  $postIds
     * @return array<int,array<string,int|string>>
     */
    public static function batch(array $postIds): array
    {
        $postIds = array_values(array_unique(array_map('intval', $postIds)));
        if ($postIds === [] || !Schema::hasTable('post_meta')) {
            return [];
        }

        $rows = DB::table('post_meta')
            ->whereIn('post_id', $postIds)
            ->whereIn('meta_key', self::keys())
            ->get(['post_id', 'meta_key', 'meta_value']);

        $out = [];
        foreach ($rows as $r) {
            $key = (string) $r->meta_key;
            $type = self::MAP[$key]['type'] ?? 'str';
            $raw = (string) $r->meta_value;

            if ($type === 'int') {
                $v = (int) $raw;
                if ($v > 0) {
                    $out[(int) $r->post_id][$key] = $v;
                }
                continue;
            }

            $raw = trim($raw);
            if ($raw !== '') {
                $out[(int) $r->post_id][$key] = $raw;
            }
        }

        return $out;
    }

    /** 某条内容的「花宽 × 花高」文本，供卡片副标题用 */
    public static function sizeText(array $attrs): string
    {
        $w = (int) ($attrs['pattern_width'] ?? 0);
        $h = (int) ($attrs['pattern_height'] ?? 0);

        return ($w > 0 && $h > 0) ? $w . '×' . $h : '';
    }
}
