<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 把历史分散的配置表收编进统一 settings 表（配置收敛 G-02 续）。
 *
 * 背景：平台历史上是「一个功能一张配置表」——notice_settings / order_settings /
 * storage_settings / transaction_settings / user_settings / web_settings /
 * channel_settings / distribute_settings / system_configs 共 9 张，
 * 其中 8 张是同一套 (key, value, name, type, status) 结构重复造轮子，
 * 各配一个 Controller，改一个配置要翻半天表、也做不了全站配置快照。
 *
 * 规则：
 *  - 落库键名统一为 "{group}.{key}"，group_name 同 group，保证全局唯一；
 *  - 幂等：只插入 settings 里尚不存在的键，绝不覆盖后台已改过的值；
 *  - 脏数据识别：键名恰为 "name"，或值形如 "e2e1234-xxx"（E2E 脚本残留），默认跳过；
 *  - 只读不改源表，迁移完成后源表可保留作回滚依据。
 *
 * 用法：
 *   php artisan config:collect-legacy --dry          只看不写
 *   php artisan config:collect-legacy                执行
 *   php artisan config:collect-legacy --table=web_settings
 */
class CollectLegacyConfig extends Command
{
    protected $signature = 'config:collect-legacy
                            {--dry : 只打印将要收编的项，不写库}
                            {--table= : 只处理指定源表}
                            {--keep-dirty : 连 E2E 残留等脏数据一起收编}';

    protected $description = '把历史分散的配置表收编进统一 settings 表（幂等，不覆盖已有值）';

    /** 源表 => [收编分组, 读取模式] */
    protected array $sources = [
        'notice_settings'      => ['group' => 'notice',      'mode' => 'key'],
        'order_settings'       => ['group' => 'order',       'mode' => 'key'],
        'storage_settings'     => ['group' => 'storage',     'mode' => 'key'],
        'transaction_settings' => ['group' => 'transaction', 'mode' => 'key'],
        'user_settings'        => ['group' => 'user',        'mode' => 'key'],
        'web_settings'         => ['group' => 'web',         'mode' => 'key'],
        'channel_settings'     => ['group' => 'channel',     'mode' => 'channel'],
        'distribute_settings'  => ['group' => 'distribute',  'mode' => 'key'],
        'system_configs'       => ['group' => null,          'mode' => 'grouped'],
    ];

    public function handle(): int
    {
        $dry       = (bool) $this->option('dry');
        $only      = $this->option('table');
        $keepDirty = (bool) $this->option('keep-dirty');

        if (! Schema::hasTable('settings')) {
            $this->error('settings 表不存在，先跑迁移。');

            return self::FAILURE;
        }

        $rows = [];

        foreach ($this->sources as $table => $spec) {
            if ($only && $only !== $table) {
                continue;
            }

            if (! Schema::hasTable($table)) {
                $rows[] = [$table, '-', '-', '-', '源表不存在，跳过'];

                continue;
            }

            [$items, $dirty] = $this->collect($table, $spec, $keepDirty);

            if ($items === [] && $dirty === 0) {
                $rows[] = [$table, 0, 0, 0, '无数据'];

                continue;
            }

            $inserted = 0;
            $skipped  = 0;

            foreach ($items as $item) {
                $full = $item['name'];

                $exists = DB::table('settings')->where('name', $full)->exists();

                if ($exists) {
                    $skipped++;

                    continue;
                }

                if (! $dry) {
                    DB::table('settings')->insert([
                        'name'       => $full,
                        'title'      => $item['title'],
                        'value'      => $item['value'],
                        'group_name' => $item['group'],
                        'type'       => $item['type'],
                        'status'     => $item['status'],
                        'sort'       => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $inserted++;
            }

            $rows[] = [$table, count($items), $inserted, $skipped, $dirty > 0 ? "跳过脏数据 {$dirty} 条" : 'OK'];
        }

        $this->table(['源表', '有效项', $dry ? '将插入' : '已插入', '已存在跳过', '备注'], $rows);

        if ($dry) {
            $this->warn('--dry 模式：未写库。');
        } else {
            app(\App\Core\Setting\SettingManager::class)->flush();
            $this->info('settings 缓存已刷新。');
        }

        return self::SUCCESS;
    }

    /**
     * 从一张源表收集可收编项。
     *
     * @return array{0: array<int,array>, 1: int} [条目列表, 脏数据条数]
     */
    protected function collect(string $table, array $spec, bool $keepDirty): array
    {
        $group = $spec['group'];
        $mode  = $spec['mode'];

        if ($mode === 'grouped') {
            $records = DB::table($table)->get(['group', 'key', 'name', 'value', 'type', 'status']);
        } else {
            $records = DB::table($table)->get();
        }

        $items = [];
        $dirty = 0;
        $seen  = [];

        foreach ($records as $rec) {
            $rec = (array) $rec;

            // 分组来源
            $g = $mode === 'grouped' ? (string) ($rec['group'] ?? 'general') : $group;

            // 键来源
            if ($mode === 'channel') {
                $channel = (string) ($rec['channel'] ?? '');
                $key     = trim($channel . '.' . (string) ($rec['key'] ?? ''), '.');
            } else {
                $key = (string) ($rec['key'] ?? '');
            }

            // grouped 模式（system_configs）的 key 列名就是 key；其余同
            $key = trim($key);

            $value = $rec['value'] ?? null;

            if ($key === '' || $g === '') {
                $dirty++;

                continue;
            }

            // 脏数据：键名 generic "name"、键或值含 E2E 测试标记、值形如 e2e1234-xxx
            $isDirty = (! $keepDirty)
                && (
                    $key === 'name'
                    || preg_match('/e2e/i', $key) === 1
                    || preg_match('/e2e/i', (string) $value) === 1
                );

            if ($isDirty) {
                $dirty++;

                continue;
            }

            $full = $g . '.' . $key;

            // 同表内去重（channel_settings 有 6 行完全相同的记录）
            if (isset($seen[$full])) {
                $dirty++;

                continue;
            }

            $seen[$full] = true;

            $items[] = [
                'name'   => $full,
                'group'  => $g,
                'title'  => $this->titleOf($rec, $key),
                'value'  => is_null($value) ? '' : (string) $value,
                'type'   => $this->typeOf($rec),
                'status' => (int) ($rec['status'] ?? 1) === 1 ? 1 : 0,
            ];
        }

        return [$items, $dirty];
    }

    protected function titleOf(array $rec, string $key): string
    {
        $title = trim((string) ($rec['name'] ?? ''));

        if ($title !== '' && preg_match('/^e2e\d+/i', $title) !== 1) {
            return $title;
        }

        return $key;
    }

    protected function typeOf(array $rec): string
    {
        $type = strtolower(trim((string) ($rec['type'] ?? '')));

        $allowed = ['text', 'input', 'textarea', 'number', 'switch', 'select', 'password', 'json', 'editor'];

        return in_array($type, $allowed, true) ? $type : 'text';
    }
}
