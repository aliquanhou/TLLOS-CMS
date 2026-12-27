<?php

namespace App\Modules\Content\Controllers;

use App\Core\Content\FieldService;
use App\Core\Content\Formula;
use App\Core\Controllers\BaseController;
use App\Models\ContentType;
use App\Models\FieldDef;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * 字段与内容类型管理
 *
 * 字段类型：text / textarea / number / select / date / bool / computed
 * computed 是这套东西和「随便存几个 key-value」的区别：它的值由别的字段算出来，
 * 公式只允许数字字段名 + 四则运算 + ceil/floor/round/abs/min/max/sqrt（见 App\Core\Content\Formula）。
 */
class FieldController extends BaseController
{
    public const FIELD_TYPES = [
        'text' => '单行文本',
        'textarea' => '多行文本',
        'number' => '数字',
        'select' => '下拉选项',
        'date' => '日期',
        'bool' => '是 / 否',
        'computed' => '计算字段',
    ];

    public function __construct(protected FieldService $fields)
    {
    }

    /** 后台字段页：内容类型 + 各类型字段 */
    public function index()
    {
        $types = $this->fields->types(false);
        $defs = $this->fields->defsGrouped();

        $out = [];
        foreach ($types as $t) {
            $out[] = [
                'key' => $t['key'],
                'label' => $t['label'],
                'icon' => $t['icon'],
                'description' => $t['description'],
                'supports' => $t['supports'] ?: [],
                'is_builtin' => (int) $t['is_builtin'],
                'has_archive' => (int) $t['has_archive'],
                'sort' => (int) $t['sort'],
                'status' => (int) $t['status'],
                'fields' => $defs[$t['key']] ?? [],
            ];
        }

        return $this->success([
            'types' => $out,
            'fieldTypes' => self::FIELD_TYPES,
        ]);
    }

    /** 某内容类型的字段定义（编辑页用） */
    public function defs(string $postType)
    {
        return $this->success([
            'defs' => $this->fields->defs($postType),
        ]);
    }

    /** 某条内容的字段值（编辑页用） */
    public function values(int $postId)
    {
        $post = DB::table('posts')->where('id', $postId)->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        return $this->success([
            'post_type' => $post->post_type,
            'defs' => $this->fields->defs($post->post_type),
            'values' => $this->fields->values($postId, $post->post_type),
        ]);
    }

    /** 保存某条内容的字段值 */
    public function saveValues(Request $request, int $postId)
    {
        $post = DB::table('posts')->where('id', $postId)->first();
        if (!$post) {
            return $this->error('内容不存在', 404);
        }

        $input = $request->input('values', []);
        if (!is_array($input)) {
            return $this->error('values 必须是对象', 422);
        }

        $values = $this->fields->save($postId, $post->post_type, $input);

        return $this->success(['values' => $values], '字段已保存');
    }

    // ---------- 字段定义维护 ----------

    public function store(Request $request)
    {
        $data = $this->validateField($request);

        if (FieldDef::where('post_type', $data['post_type'])->where('key', $data['key'])->exists()) {
            return $this->error('这个类型下已经有同名字段：' . $data['key'], 422);
        }

        $data['sort'] = (int) (FieldDef::where('post_type', $data['post_type'])->max('sort') + 10);
        $field = FieldDef::create($data);

        return $this->success(['id' => $field->id], '字段已添加');
    }

    public function update(Request $request, int $id)
    {
        $field = FieldDef::find($id);
        if (!$field) {
            return $this->error('字段不存在', 404);
        }

        $data = $this->validateField($request, $field->id);

        // key 与类型不允许改：改 key 等于换一个字段，历史值会全部失联；改类型会让旧值语义错乱
        unset($data['key'], $data['post_type']);

        $field->fill($data)->save();

        return $this->success(['id' => $field->id], '字段已保存');
    }

    public function destroy(int $id)
    {
        $field = FieldDef::find($id);
        if (!$field) {
            return $this->error('字段不存在', 404);
        }

        DB::transaction(function () use ($field) {
            DB::table('post_meta')->where('meta_key', $field->key)->delete();
            $field->delete();
        });

        return $this->success(['id' => $id], '字段与它的值已删除');
    }

    public function reorder(Request $request)
    {
        $data = $request->validate([
            'post_type' => 'required|string|max:32',
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        DB::transaction(function () use ($data) {
            foreach (array_values($data['ids']) as $i => $id) {
                FieldDef::where('id', $id)->where('post_type', $data['post_type'])->update(['sort' => ($i + 1) * 10]);
            }
        });

        return $this->success([], '顺序已保存');
    }

    // ---------- 内容类型维护 ----------

    public function storeType(Request $request)
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_]{1,31}$/'],
            'label' => 'required|string|max:64',
            'icon' => 'nullable|string|max:32',
            'description' => 'nullable|string|max:255',
            'has_archive' => 'nullable|boolean',
            'status' => 'nullable|boolean',
        ]);

        if (ContentType::where('key', $data['key'])->exists()) {
            return $this->error('类型标识已存在：' . $data['key'], 422);
        }

        $type = ContentType::create([
            'key' => $data['key'],
            'label' => $data['label'],
            'icon' => $data['icon'] ?? 'Document',
            'description' => $data['description'] ?? '',
            'supports' => ['title', 'editor', 'excerpt', 'seo'],
            'is_builtin' => 0,
            'has_archive' => (int) ($data['has_archive'] ?? 1),
            'sort' => (int) (ContentType::max('sort') + 10),
            'status' => (int) ($data['status'] ?? 1),
        ]);

        return $this->success(['key' => $type->key], '内容类型已添加');
    }

    public function updateType(Request $request, string $key)
    {
        $type = ContentType::where('key', $key)->first();
        if (!$type) {
            return $this->error('内容类型不存在', 404);
        }

        $data = $request->validate([
            'label' => 'required|string|max:64',
            'icon' => 'nullable|string|max:32',
            'description' => 'nullable|string|max:255',
            'has_archive' => 'nullable|boolean',
            'status' => 'nullable|boolean',
        ]);

        $type->label = $data['label'];
        $type->icon = $data['icon'] ?? $type->icon;
        $type->description = $data['description'] ?? $type->description;
        if (array_key_exists('has_archive', $data)) {
            $type->has_archive = (int) $data['has_archive'];
        }
        if (array_key_exists('status', $data)) {
            $type->status = (int) $data['status'];
        }
        $type->save();

        return $this->success(['key' => $type->key], '内容类型已保存');
    }

    public function destroyType(string $key)
    {
        $type = ContentType::where('key', $key)->first();
        if (!$type) {
            return $this->error('内容类型不存在', 404);
        }
        if ((int) $type->is_builtin === 1) {
            return $this->error('内置类型不能删除', 422);
        }
        $used = DB::table('posts')->where('post_type', $key)->whereNull('deleted_at')->count();
        if ($used > 0) {
            return $this->error('还有 ' . $used . ' 条内容属于这个类型，先处理它们再删类型', 422);
        }

        FieldDef::where('post_type', $key)->delete();
        $type->delete();

        return $this->success([], '内容类型已删除');
    }

    // ---------- 校验与归一 ----------

    protected function validateField(Request $request, ?int $ignoreId = null): array
    {
        $data = $request->validate([
            'post_type' => 'required|string|max:32',
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]{1,63}$/'],
            'label' => 'required|string|max:120',
            'type' => 'required|string|max:24',
            'formula' => 'nullable|string|max:255',
            'default_value' => 'nullable|string|max:2000',
            'required' => 'nullable|boolean',
            'show_in_front' => 'nullable|boolean',
            'filterable' => 'nullable|boolean',
            'sortable' => 'nullable|boolean',
            'searchable' => 'nullable|boolean',
            'status' => 'nullable|boolean',
            'options_text' => 'nullable|string|max:8000',
            'unit' => 'nullable|string|max:16',
            'min' => 'nullable|numeric',
            'max' => 'nullable|numeric',
        ]);

        if (!array_key_exists($data['type'], self::FIELD_TYPES)) {
            throw ValidationException::withMessages(['type' => '未知字段类型']);
        }
        if (!ContentType::where('key', $data['post_type'])->exists()) {
            throw ValidationException::withMessages(['post_type' => '内容类型不存在：' . $data['post_type']]);
        }

        $options = null;
        if ($data['type'] === 'select') {
            $options = $this->parseOptions((string) ($data['options_text'] ?? ''));
            if (!$options) {
                throw ValidationException::withMessages(['options_text' => '下拉字段至少要有一个选项，格式：值|显示名']);
            }
        }

        if ($data['type'] === 'number') {
            $options = array_filter([
                'unit' => $data['unit'] ?? '',
                'min' => isset($data['min']) ? $data['min'] + 0 : null,
                'max' => isset($data['max']) ? $data['max'] + 0 : null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        $formula = trim((string) ($data['formula'] ?? ''));
        if ($data['type'] === 'computed') {
            if ($formula === '') {
                throw ValidationException::withMessages(['formula' => '计算字段必须写公式']);
            }
            // 试算一次：公式语法错、用了不支持的函数，这里就拦住
            try {
                Formula::evaluate($formula, []);
            } catch (Throwable $e) {
                throw ValidationException::withMessages(['formula' => '公式有问题：' . $e->getMessage()]);
            }
        } else {
            $formula = null;
        }

        return [
            'post_type' => $data['post_type'],
            'key' => $data['key'],
            'label' => $data['label'],
            'type' => $data['type'],
            'options' => $options ?: null,
            'formula' => $formula,
            'default_value' => $data['default_value'] ?? null,
            'required' => (int) ($data['required'] ?? 0),
            'show_in_front' => (int) ($data['show_in_front'] ?? 0),
            'filterable' => (int) ($data['filterable'] ?? 0),
            'sortable' => (int) ($data['sortable'] ?? 0),
            'searchable' => (int) ($data['searchable'] ?? 0),
            'status' => (int) ($data['status'] ?? 1),
        ];
    }

    /** 一行一个选项：值|显示名（显示名可省，省了就直接显示值） */
    protected function parseOptions(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $value = $parts[0] ?? '';
            if ($value === '') {
                continue;
            }
            $out[] = ['value' => $value, 'label' => $parts[1] ?? $value];
        }

        return $out;
    }
}
