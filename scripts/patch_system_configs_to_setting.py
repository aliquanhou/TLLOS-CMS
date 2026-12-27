#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
把 system_configs 的 21 处直读点全部切到配置中心 Setting。
每处替换都断言必须命中，命中数不符即整体不落盘（避免半改）。
"""
import io
import os
import sys

ROOT = '/var/www/mall/backend/app'

PATCHES = [
    # ------------------------------------------------------------------ 1
    ('Modules/System/Controllers/SystemController.php', [
        (
            "$configs = DB::table('system_configs')->pluck('value', 'key')->toArray();",
            "$configs = \\App\\Core\\Setting\\Setting::allBare();",
        ),
        (
            "DB::table('system_configs')->updateOrInsert(['key' => $key], ['value' => is_array($value) ? json_encode($value) : $value, 'updated_at' => now()]);",
            "\\App\\Core\\Setting\\Setting::setByKey($key, is_array($value) ? json_encode($value) : $value);",
        ),
    ]),

    # ------------------------------------------------------------------ 2
    ('Modules/Finance/Services/SettlementService.php', [
        (
            """        $config = DB::table('system_configs')->where('code', 'platform_commission_rate')->first();
        if ($config && $config->value) {
            return floatval($config->value);
        }
        return 5.0;""",
            """        // 原实现按 system_configs 里并不存在的 code 列查询，永远落到兜底 5.0；
        // 切到配置中心后，后台把 platform_commission_rate 配出来即可生效。
        $rate = \\App\\Core\\Setting\\Setting::getByKey('platform_commission_rate');

        if ($rate !== null && $rate !== '') {
            return floatval($rate);
        }

        return 5.0;""",
        ),
    ]),

    # ------------------------------------------------------------------ 3
    ('Modules/Product/Controllers/CeoEditController.php', [
        (
            """        $config = DB::table('system_configs')
            ->where('key', 'ceo_edit_password')
            ->first();

        if (!$config || empty($config->value)) {""",
            """        $ceoPassword = \\App\\Core\\Setting\\Setting::get('security.ceo_edit_password');

        if (empty($ceoPassword)) {""",
        ),
        (
            "if (Hash::check($request->input('password'), $config->value)) {",
            "if (Hash::check($request->input('password'), $ceoPassword)) {",
        ),
    ]),

    # ------------------------------------------------------------------ 4
    ('Modules/SystemConfig/Controllers/DeviceRedirectController.php', [
        (
            """        $configs = DB::table('system_configs')
            ->where('group', 'device_redirect')
            ->pluck('value', 'key')
            ->toArray();""",
            """        $configs = \\App\\Core\\Setting\\Setting::group('device_redirect');""",
        ),
        (
            """        foreach ($data as $key => $value) {
            DB::table('system_configs')
                ->where('group', 'device_redirect')
                ->where('key', $key)
                ->update([
                    'value' => $value ?? '',
                    'updated_at' => now(),
                ]);
        }""",
            """        \\App\\Core\\Setting\\Setting::groupSet('device_redirect', $data);""",
        ),
    ]),

    # ------------------------------------------------------------------ 5
    ('Modules/SystemConfig/Controllers/MapConfigController.php', [
        (
            """        $configs = DB::table('system_configs')
            ->where('group', 'map')
            ->orderBy('sort', 'asc')
            ->get();
        return $this->success(['list' => $configs]);""",
            """        $list = [];
        foreach (\\App\\Core\\Setting\\Setting::groupRows('map') as $row) {
            $list[] = [
                'key'   => $row->key,
                'name'  => $row->name,
                'value' => $row->value,
                'type'  => $row->type,
                'sort'  => $row->sort,
            ];
        }

        return $this->success(['list' => $list]);""",
        ),
        (
            """        DB::beginTransaction();
        try {
            foreach ($configs as $key => $value) {
                $exists = DB::table('system_configs')
                    ->where('group', 'map')
                    ->where('key', $key)
                    ->first();

                $data = [
                    'group' => 'map',
                    'key' => $key,
                    'value' => is_array($value) ? json_encode($value) : $value,
                    'updated_at' => now(),
                ];

                if ($exists) {
                    DB::table('system_configs')
                        ->where('id', $exists->id)
                        ->update($data);
                } else {
                    $data['name'] = $this->getConfigName($key);
                    $data['type'] = 'text';
                    $data['sort'] = $this->getConfigSort($key);
                    $data['status'] = 1;
                    $data['created_at'] = now();
                    DB::table('system_configs')->insert($data);
                }
            }
            DB::commit();
            return $this->success(null, '保存成功');
        } catch (\\Exception $e) {
            DB::rollBack();
            return $this->error('保存失败: ' . $e->getMessage());
        }""",
            """        $pairs  = [];
        $titles = [];

        foreach ($configs as $key => $value) {
            $pairs[$key]  = is_array($value) ? json_encode($value) : $value;
            $titles[$key] = $this->getConfigName($key);
        }

        try {
            \\App\\Core\\Setting\\Setting::groupSet('map', $pairs, ['title' => $titles, 'type' => 'text']);

            return $this->success(null, '保存成功');
        } catch (\\Exception $e) {
            return $this->error('保存失败: ' . $e->getMessage());
        }""",
        ),
        (
            """        $configs = DB::table('system_configs')
            ->where('group', 'map')
            ->where('status', 1)
            ->get();
        $result = [];
        foreach ($configs as $cfg) {
            $result[$cfg->key] = $cfg->value;
        }
        return $result;""",
            """        return \\App\\Core\\Setting\\Setting::group('map');""",
        ),
    ]),

    # ------------------------------------------------------------------ 6
    ('Modules/Home/Controllers/HomeController.php', [
        (
            """        $configs = DB::table('system_configs')->where('status', 1)
            ->whereIn('group', ['basic', 'trade', 'user'])
            ->pluck('value', 'key');
        return $this->success($configs);""",
            """        $configs = [];

        foreach (['basic', 'trade', 'user'] as $group) {
            $configs = array_merge($configs, \\App\\Core\\Setting\\Setting::group($group));
        }

        return $this->success($configs);""",
        ),
    ]),

    # ------------------------------------------------------------------ 7
    ('Modules/Application/Controllers/ApplicationController.php', [
        (
            """        $settings = DB::table('system_configs')->whereIn('key',['kefu_enabled','kefu_phone','kefu_wechat','kefu_worktime','kefu_qq'])->pluck('value','key')->toArray();
        return $this->success($settings);""",
            """        $all     = \\App\\Core\\Setting\\Setting::group('service');
        $wanted  = ['kefu_enabled', 'kefu_phone', 'kefu_wechat', 'kefu_worktime', 'kefu_qq'];
        $settings = [];

        foreach ($wanted as $key) {
            if (array_key_exists($key, $all)) {
                $settings[$key] = $all[$key];
            }
        }

        return $this->success($settings);""",
        ),
        (
            """        $data = $request->all();
        foreach ($data as $key=>$value) {
            if (is_string($key) && !empty($key)) {
                DB::table('system_configs')->updateOrInsert(['key'=>$key],['value'=>$value,'updated_at'=>now()]);
            }
        }
        return $this->success(null,'保存成功');""",
            """        $data = $request->all();

        \\App\\Core\\Setting\\Setting::groupSet('service', $data);

        return $this->success(null,'保存成功');""",
        ),
    ]),

    # ------------------------------------------------------------------ 8
    ('Modules/UserCenter/Controllers/PointLogController.php', [
        (
            """            $config = DB::table('system_configs')->where('group','points')->where('status',1)->first();
            return $this->success(['points_to_money_ratio' => $config ? $config->value : '100']);""",
            """            return $this->success([
                'points_to_money_ratio' => \\App\\Core\\Setting\\Setting::get('points.points_to_money_ratio', '100'),
            ]);""",
        ),
        (
            """            DB::table('system_configs')->updateOrInsert(
                ['group' => 'points', 'key' => 'points_to_money_ratio'],
                ['value' => $v['points_to_money_ratio'], 'name' => '积分兑换比例（多少积分=1元）', 'type' => 'number', 'status' => 1, 'updated_at' => now()]
            );""",
            """            \\App\\Core\\Setting\\Setting::set('points.points_to_money_ratio', $v['points_to_money_ratio'], [
                'group_name' => 'points',
                'title'      => '积分兑换比例（多少积分=1元）',
                'type'       => 'number',
            ]);""",
        ),
    ]),

    # ------------------------------------------------------------------ 9
    ('Modules/UserCenter/Controllers/LocationController.php', [
        (
            """        static $configs = null;
        if ($configs === null) {
            $configs = [];
            $rows = DB::table('system_configs')->where('status', 1)->get();
            foreach ($rows as $row) {
                $configs[$row->key] = $row->value;
            }
        }
        return $configs[$key] ?? $default;""",
            """        static $configs = null;
        if ($configs === null) {
            $configs = \\App\\Core\\Setting\\Setting::allBare();
        }
        return $configs[$key] ?? $default;""",
        ),
    ]),

    # ------------------------------------------------------------------ 10
    ('Modules/UserCenter/Controllers/UserCenterController.php', [
        (
            """            $configs = DB::table('system_configs')->where('group','withdraw')->where('status',1)->orderBy('sort','asc')->get();
            $result = [];
            foreach ($configs as $cfg) {
                $result[$cfg->key] = ['name'=>$cfg->name,'value'=>$cfg->value,'type'=>$cfg->type];
            }
            return $this->success($result);""",
            """            $result = [];

            foreach (\\App\\Core\\Setting\\Setting::groupRows('withdraw') as $cfg) {
                $result[$cfg->key] = ['name' => $cfg->name, 'value' => $cfg->value, 'type' => $cfg->type];
            }

            return $this->success($result);""",
        ),
        (
            """            $updates = $request->only(['min_withdraw_amount','max_withdraw_amount','daily_withdraw_limit']);
            foreach ($updates as $key => $value) {
                if ($value !== null) {
                    DB::table('system_configs')->where('group','withdraw')->where('key',$key)->update(['value'=>$value,'updated_at'=>now()]);
                }
            }
            return $this->success(null,'提现限额配置已更新');""",
            """            $updates = $request->only(['min_withdraw_amount','max_withdraw_amount','daily_withdraw_limit']);
            $updates = array_filter($updates, fn ($v) => $v !== null);

            \\App\\Core\\Setting\\Setting::groupSet('withdraw', $updates);

            return $this->success(null,'提现限额配置已更新');""",
        ),
    ]),
]


def main():
    changes = []
    errors = []

    for rel, pairs in PATCHES:
        path = os.path.join(ROOT, rel)

        if not os.path.exists(path):
            errors.append(f'文件不存在: {rel}')
            continue

        with io.open(path, encoding='utf-8') as f:
            src = f.read()

        new = src
        for old, rep in pairs:
            n = new.count(old)
            if n != 1:
                errors.append(f'{rel}: 命中 {n} 次（应为 1）\n---\n{old[:160]}\n---')
                continue
            new = new.replace(old, rep)

        if new != src:
            changes.append((path, new, rel))

    if errors:
        print('替换失败，未写入任何文件：')
        for e in errors:
            print(e)
        sys.exit(1)

    for path, content, rel in changes:
        backup = path + '.bak-config-g'
        if not os.path.exists(backup):
            with io.open(path, encoding='utf-8') as f:
                with io.open(backup, 'w', encoding='utf-8') as b:
                    b.write(f.read())
        with io.open(path, 'w', encoding='utf-8') as f:
            f.write(content)
        print(f'已改造: {rel}')

    print(f'合计 {len(changes)} 个文件')


if __name__ == '__main__':
    main()
