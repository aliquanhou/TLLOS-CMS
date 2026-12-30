<?php

namespace App\Modules\Content\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Widget\WidgetManager;
use App\Models\Widget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 小工具（widget）后台接口
 *
 * 设置项在服务端按类型定义表收口：前端只提交 {type, settings:{...}}，
 * 这里按 WidgetManager::TYPES 的白名单过滤、按字段类型归一（数字 clamp、下拉校验在选项内），
 * 落库的永远是已定义字段，不让脏字段悄悄进 settings。
 */
class WidgetController extends BaseController
{
    public function __construct(protected WidgetManager $manager)
    {
    }

    public function index()
    {
        return $this->success($this->manager->grouped());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $widget = new Widget();
        $widget->fill($data);
        $widget->sort = (int) (Widget::where('area', $data['area'])->max('sort') + 10);
        $widget->save();

        $this->manager->flush();

        return $this->success(['id' => $widget->id], '已添加');
    }

    public function update(Request $request, int $id)
    {
        $widget = Widget::find($id);
        if (!$widget) {
            return $this->error('小工具不存在', 404);
        }

        // 类型不允许改：换类型等于换语义，直接新建更清楚
        $data = $this->validated($request, $widget->type);
        unset($data['type']);

        $widget->fill($data)->save();
        $this->manager->flush();

        return $this->success(['id' => $widget->id], '已保存');
    }

    public function destroy(int $id)
    {
        $widget = Widget::find($id);
        if (!$widget) {
            return $this->error('小工具不存在', 404);
        }
        $widget->delete();
        $this->manager->flush();

        return $this->success(['id' => $id], '已删除');
    }

    public function toggle(int $id)
    {
        $widget = Widget::find($id);
        if (!$widget) {
            return $this->error('小工具不存在', 404);
        }
        $widget->status = $widget->status === 1 ? 0 : 1;
        $widget->save();
        $this->manager->flush();

        return $this->success(['id' => $id, 'status' => $widget->status], $widget->status ? '已显示' : '已隐藏');
    }

    /** 区域内排序：按传进来的 id 顺序重排 */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'area' => 'required|string|max:32',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        if (!isset(WidgetManager::AREAS[$data['area']])) {
            return $this->error('未知区域', 422);
        }

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $i => $id) {
                Widget::where('id', $id)
                    ->where('area', $data['area'])
                    ->update(['sort' => ($i + 1) * 10]);
            }
        });

        $this->manager->flush();

        return $this->success(['area' => $data['area']], '顺序已保存');
    }

    /** 校验 + 归一 */
    protected function validated(Request $request, ?string $forceType = null): array
    {
        $data = $request->validate([
            'area' => 'required|string|max:32',
            'type' => 'nullable|string|max:32',
            'title' => 'nullable|string|max:120',
            'settings' => 'nullable|array',
            'status' => 'nullable|boolean',
        ]);

        if (!isset(WidgetManager::AREAS[$data['area']])) {
            abort(422, '未知区域');
        }

        $type = $forceType ?? (string) ($data['type'] ?? '');
        if (!isset(WidgetManager::TYPES[$type])) {
            abort(422, '未知小工具类型');
        }

        return [
            'area' => $data['area'],
            'type' => $type,
            'title' => $data['title'] ?? '',
            'settings' => $this->sanitize($type, $request->input('settings', [])),
            'status' => array_key_exists('status', $data) && $data['status'] !== null ? (int) $data['status'] : 1,
        ];
    }

    /**
     * 按类型定义收口 settings：
     * 只留定义里有的字段；number 夹到 min/max；select 必须在 options 里，否则回落默认。
     */
    protected function sanitize(string $type, array $raw): array
    {
        $fields = WidgetManager::TYPES[$type]['fields'] ?? [];
        $out = [];

        foreach ($fields as $key => $def) {
            $kind = $def['kind'] ?? 'text';
            $value = $raw[$key] ?? null;

            switch ($kind) {
                case 'number':
                    $n = (int) ($value ?? ($def['default'] ?? 0));
                    $min = (int) ($def['min'] ?? 0);
                    $max = (int) ($def['max'] ?? 100000);
                    $out[$key] = max($min, min($max, $n));
                    break;

                case 'select':
                    $options = array_keys($def['options'] ?? []);
                    $out[$key] = in_array($value, $options, true) ? $value : ($def['default'] ?? ($options[0] ?? ''));
                    break;

                case 'textarea':
                    $str = is_string($value) ? $value : '';
                    // 文本类限制长度，防止一块把整页撑爆
                    $out[$key] = mb_substr(trim($str), 0, $kind === 'textarea' ? 8000 : 2000);
                    break;

                default:
                    $out[$key] = is_string($value) ? mb_substr(trim($value), 0, 2000) : '';
            }
        }

        return $out;
    }
}
