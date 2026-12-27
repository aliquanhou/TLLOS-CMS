<?php

namespace App\Core\Setting;

use Illuminate\Http\Request;

/**
 * 「一组键值配置」控制器的统一基类（配置收敛 G-02 续）。
 *
 * 平台历史上一个功能一张配置表、一个 Controller，8 张表的代码几乎逐字相同：
 *   DB::table('xxx_settings')->pluck('value','key')
 *   DB::table('xxx_settings')->updateOrInsert(['key'=>$k], ['value'=>$v])
 * 收编进 settings 后，这些 Controller 只需继承本基类并声明 $group，
 * 读写自动走 SettingManager，接口路径与返回结构保持不变，前端零改动。
 *
 * 子类约定：
 *   protected string $group = 'order';   // settings.group_name
 *
 * 库内键名会带 "{group}." 前缀（如 order.auto_cancel_minutes），
 * 但对外收发的始终是裸键名（auto_cancel_minutes），与老接口一致。
 */
abstract class KeyValueSettingController extends \App\Core\Controllers\BaseController
{
    /** settings.group_name */
    protected string $group = 'general';

    /** 新建配置项的默认控件类型 */
    protected string $itemType = 'text';

    // ------------------------------------------------------------------
    // 读
    // ------------------------------------------------------------------

    /** 整组配置（仅启用项），裸键名 => 值 */
    protected function readAll(): array
    {
        return Setting::group($this->group);
    }

    /** 整组配置（含停用项），供后台配置页展示 */
    protected function readAllIncludingDisabled(): array
    {
        return Setting::groupAll($this->group);
    }

    /** 按前缀读取，如 web-setting 的 website_ / agreement_ / copyright_ */
    protected function readPrefix(string $prefix): array
    {
        $out = [];

        foreach ($this->readAll() as $key => $value) {
            if ($prefix === '' || str_starts_with($key, $prefix)) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // 写
    // ------------------------------------------------------------------

    /**
     * 批量写入一组配置。键名可带也可不带前缀，统一补齐后再落库。
     *
     * 跳过以 _ 开头的键（前端常带 _method / _token 之类的辅助字段）。
     */
    protected function writePairs(array $data, string $prefix = ''): int
    {
        $pairs = [];

        foreach ($data as $key => $value) {
            if (! is_string($key) || $key === '' || str_starts_with($key, '_')) {
                continue;
            }

            $name = ($prefix !== '' && ! str_starts_with($key, $prefix))
                ? $prefix . $key
                : $key;

            $pairs[$name] = is_array($value)
                ? json_encode($value, JSON_UNESCAPED_UNICODE)
                : (string) $value;
        }

        if ($pairs === []) {
            return 0;
        }

        return Setting::groupSet($this->group, $pairs, ['type' => $this->itemType]);
    }

    /** 统一保存入口：有内容则返回 saved 数量，无内容返回 422 */
    protected function saveOrFail(Request $request, string $prefix = '')
    {
        // GET 查询参数会混进 all()，只取请求体
        $n = $this->writePairs($request->except([]), $prefix);

        if ($n === 0) {
            return $this->error('没有需要保存的配置项', 422);
        }

        return $this->success(['saved' => $n], '保存成功');
    }
}
