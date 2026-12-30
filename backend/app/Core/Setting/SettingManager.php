<?php

namespace App\Core\Setting;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 平台统一配置中心（地基 G-02）
 *
 * 全站「可后台修改的运行期配置」统一走这里，读的是 settings 表。
 * 设计要点：
 *  - 一次性把 status=1 的配置全量载入并缓存 5 分钟，避免每个请求散查多张表；
 *  - 任何写入即时 flush 缓存，保证「后台保存 → 前台生效」无延迟；
 *  - 表不存在（安装期／迁移期）时返回空数组，不抛异常阻断站点。
 *
 * 注意：各模块历史上的独立配置表（notice_settings / order_settings 等）暂不动，
 * 新代码一律使用本入口；后续按模块逐步收编。
 */
class SettingManager
{
    protected string $table = 'settings';

    /** 缓存秒数 */
    protected int $ttl = 300;

    /**
     * 缓存键带上「连接 + 库名」。
     *
     * 固定键 'core:settings:all' 在同一台机器上装两套站点（或多环境共用文件/Redis 缓存）时
     * 会串味：A 站点的站名会被 B 站点读到。生产单站点看不出来，安装到新库时才暴露。
     */
    protected function cacheKey(): string
    {
        $conn = (string) config('database.default');
        $db = (string) config("database.connections.{$conn}.database");

        return 'core:settings:all:' . substr(md5($conn . '|' . $db), 0, 12);
    }

    public function all(): array
    {
        return Cache::remember($this->cacheKey(), $this->ttl, function () {
            try {
                if (!Schema::hasTable($this->table)) {
                    return [];
                }

                return DB::table($this->table)
                    ->where('status', 1)
                    ->pluck('value', 'name')
                    ->toArray();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    /**
     * 读单个配置。
     *
     * 查找顺序：全名（"mail.host"）→ 去前缀裸名（"host"）。
     * 回退是为了兼容收编前的老数据（settings 表里还留着裸键名的历史行），
     * 保证新老代码在迁移期都能读到值。
     */
    public function get(string $name, $default = null)
    {
        $all = $this->all();

        if (array_key_exists($name, $all)) {
            return $all[$name];
        }

        if (str_contains($name, '.')) {
            $bare = substr($name, strpos($name, '.') + 1);
            if (array_key_exists($bare, $all)) {
                return $all[$bare];
            }
        }

        return $default;
    }

    /**
     * 读取布尔型配置：'1'/'true'/'on'/'yes' 视为真。
     */
    public function bool(string $name, bool $default = false): bool
    {
        $v = $this->get($name, null);

        if ($v === null || $v === '') {
            return $default;
        }

        return in_array(strtolower((string) $v), ['1', 'true', 'on', 'yes'], true);
    }

    public function int(string $name, int $default = 0): int
    {
        $v = $this->get($name, null);

        return $v === null || $v === '' ? $default : (int) $v;
    }

    /**
     * 取某一组配置（settings.group_name），键名去掉 "{group}." 前缀返回。
     *
     * 之所以去前缀：历史各模块的独立配置表（order_settings / web_settings ...）
     * 用的都是裸键名，前台后台的调用方按裸键名读取。收编进 settings 后
     * 库内统一存 "order.xxx" / "web.xxx" 保证全局唯一，读出时还原成裸键，
     * 老接口返回结构不变，前端无需改动。
     */
    public function group(string $group): array
    {
        try {
            if (!Schema::hasTable($this->table)) {
                return [];
            }

            $rows = DB::table($this->table)
                ->where('group_name', $group)
                ->where('status', 1)
                ->orderBy('sort')
                ->get(['name', 'value']);

            $out = [];
            foreach ($rows as $row) {
                $out[$this->unqualify($group, (string) $row->name)] = $row->value;
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 取某一组全部配置（含 status=0 的停用项），供后台配置页展示。
     */
    public function groupAll(string $group): array
    {
        try {
            if (!Schema::hasTable($this->table)) {
                return [];
            }

            $rows = DB::table($this->table)
                ->where('group_name', $group)
                ->orderBy('sort')
                ->get(['name', 'value']);

            $out = [];
            foreach ($rows as $row) {
                $out[$this->unqualify($group, (string) $row->name)] = $row->value;
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 批量写一组配置。键名自动补 "{group}." 前缀落库。
     *
     * @param array $pairs   裸键名 => 值
     * @param array $defaults 新建时的元信息：title(数组或字符串)、type、sort
     * @return int 实际写入条数
     */
    public function groupSet(string $group, array $pairs, array $defaults = []): int
    {
        $saved = 0;

        foreach ($pairs as $key => $value) {
            if (!is_string($key) || $key === '' || str_starts_with($key, '_')) {
                continue;
            }

            $name = $this->qualify($group, $key);
            $val  = is_array($value) || is_object($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE)
                : (string) $value;

            // 已存在：只更新值与时间，保留后台人工维护过的 title/type/sort
            if (DB::table($this->table)->where('name', $name)->exists()) {
                DB::table($this->table)->where('name', $name)->update([
                    'value'      => $val,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table($this->table)->insert([
                    'name'       => $name,
                    'title'      => $defaults['title'][$key] ?? $key,
                    'value'      => $val,
                    'group_name' => $group,
                    'type'       => $defaults['type'] ?? 'text',
                    'status'     => 1,
                    'sort'       => $defaults['sort'] ?? 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $saved++;
        }

        // 批量写只在最后刷一次缓存，避免 N 次 flush
        if ($saved > 0) {
            $this->flush();
        }

        return $saved;
    }

    /**
     * 按裸键名查找，不限分组。
     *
     * 用于收编改造期只知道 key、不知道 group 的老代码（历史 system_configs 的
     * 调用点大多是 where('key',$k)->value('value')）。命中顺序：
     *   1. 裸名精确命中（settings 里还留着的未加前缀历史行）
     *   2. 全名以 ".{key}" 结尾且唯一命中
     * 多组重名时取第一条并记 warning，便于后续收敛到明确分组。
     */
    public function getByKey(string $key, $default = null)
    {
        $all = $this->all();

        if (array_key_exists($key, $all)) {
            return $all[$key];
        }

        $suffix = '.' . $key;
        $hits   = [];

        foreach ($all as $name => $value) {
            if (str_ends_with((string) $name, $suffix)) {
                $hits[$name] = $value;
            }
        }

        if ($hits === []) {
            return $default;
        }

        if (count($hits) > 1) {
            \Log::warning('[setting] 裸键名命中多个分组，已取第一条', [
                'key'  => $key,
                'hits' => array_keys($hits),
            ]);
        }

        return reset($hits);
    }

    /**
     * 取一组配置的完整行（含 title / type / sort），并把 name 还原成裸键挂在 ->key 上。
     *
     * 供后台配置页使用：老接口返回 list[{key,name,value,type,sort}]，
     * 前端要显示中文标题和控件类型，光靠 group() 的值映射不够。
     */
    public function groupRows(string $group): array
    {
        try {
            if (!Schema::hasTable($this->table)) {
                return [];
            }

            $rows = DB::table($this->table)
                ->where('group_name', $group)
                ->orderBy('sort')
                ->orderBy('id')
                ->get();

            $out = [];
            foreach ($rows as $row) {
                $row->key  = $this->unqualify($group, (string) $row->name);
                $row->name = $row->title;
                $out[]     = $row;
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * 全量配置，键名去掉分组前缀。
     *
     * 用于「后台系统配置页」这类历史上就把 system_configs 整表 pluck 成
     * {key: value} 平铺返回的场景。跨组同名键（如 order.name 与 web.name）
     * 后者覆盖前者，故不应存在无歧义的重复裸键。
     */
    public function allBare(): array
    {
        $out = [];

        foreach ($this->all() as $name => $value) {
            $name = (string) $name;
            $pos  = strpos($name, '.');
            $bare = $pos === false ? $name : substr($name, $pos + 1);
            $out[$bare] = $value;
        }

        return $out;
    }

    /**
     * 按裸键名写入：优先更新同名的已存在全名键，找不到才写入指定分组（默认 general）。
     *
     * 用于「后台系统配置页一次提交一堆 key」的老接口，提交里不带分组信息。
     */
    public function setByKey(string $key, $value, array $meta = []): void
    {
        $existing = DB::table($this->table)
            ->where('name', $key)
            ->orWhere('name', 'like', '%.' . $key)
            ->first();

        if ($existing) {
            $this->set((string) $existing->name, $value, $meta);

            return;
        }

        $group = $meta['group_name'] ?? 'general';
        unset($meta['group_name']);

        $this->set($this->qualify($group, $key), $value, array_merge(['group_name' => $group], $meta));
    }

    /**
     * 拼库内全名：裸键 "host" + 组 "mail" => "mail.host"（已带前缀则原样返回）。
     */
    public function qualify(string $group, string $key): string
    {
        return str_starts_with($key, $group . '.') ? $key : $group . '.' . $key;
    }

    /**
     * 去库内全名前缀："mail.host" + 组 "mail" => "host"。
     */
    public function unqualify(string $group, string $name): string
    {
        $prefix = $group . '.';

        return str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;
    }

    /**
     * 键是否存在（且 status=1）。
     */
    public function has(string $name): bool
    {
        return array_key_exists($name, $this->all());
    }

    /**
     * 写入配置。 $meta 可带 title / group_name / type / remark / sort / status。
     */
    public function set(string $name, $value, array $meta = []): void
    {
        $payload = [
            'value'      => is_array($value) || is_object($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE)
                : (string) $value,
            'updated_at' => now(),
        ];

        foreach (['title', 'group_name', 'type', 'remark', 'sort', 'status'] as $field) {
            if (array_key_exists($field, $meta)) {
                $payload[$field] = $meta[$field];
            }
        }

        $exists = DB::table($this->table)->where('name', $name)->exists();

        if ($exists) {
            DB::table($this->table)->where('name', $name)->update($payload);
        } else {
            // updateOrInsert 而非裸 insert：name 已加唯一索引，并发下裸 insert 会 1062
            DB::table($this->table)->updateOrInsert(
                ['name' => $name],
                array_merge([
                    'title'      => $name,
                    'group_name' => 'general',
                    'type'       => 'text',
                    'status'     => 1,
                    'sort'       => 0,
                    'created_at' => now(),
                ], $payload)
            );
        }

        $this->flush();
    }

    public function forget(string $name): void
    {
        DB::table($this->table)->where('name', $name)->update([
            'status'     => 0,
            'updated_at' => now(),
        ]);

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget($this->cacheKey());
    }
}
