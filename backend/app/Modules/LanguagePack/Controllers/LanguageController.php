<?php

namespace App\Modules\LanguagePack\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\I18n\LanguageRegistry;
use App\Modules\LanguagePack\Services\PackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 语言管理（多语言地基的可操作入口）
 *
 * 加一种语言的标准动作，全部在这里完成：
 *   1) POST   /admin/languages                建语言（自动生成 PO 骨架）
 *   2) 译者填 po/{locale}/*.po
 *   3) POST   /admin/languages/{locale}/compile  编译
 *   4) PUT    /admin/languages/{locale}      启用（enabled=1, status=active）
 *
 * 不支持直接删「默认语言」或删到一种不剩——站点至少要能打开。
 */
class LanguageController extends BaseController
{
    public function __construct(
        protected PackService $packs,
        protected LanguageRegistry $registry
    ) {
    }

    /** 全部语言 + 覆盖率 */
    public function index(Request $request)
    {
        $coverage = $this->packs->coverage('zh_CN', (int) $request->input('missing', 50));

        $rows = [];
        foreach ($this->registry->all() as $locale => $meta) {
            $rows[] = array_merge($meta, [
                'id' => $this->idOf($locale),
                'coverage' => $coverage[$locale] ?? null,
            ]);
        }

        return $this->success([
            'languages' => $rows,
            'storage' => $this->registry->usingDatabase() ? 'database' : 'config',
            'base_locale' => 'zh_CN',
        ]);
    }

    /** 新增语言 */
    public function store(Request $request)
    {
        if (! $this->registry->usingDatabase()) {
            return $this->error('语言表尚未初始化，请先执行迁移', 500);
        }

        $locale = trim((string) $request->input('locale', ''));
        $code = trim((string) $request->input('code', ''));
        $native = trim((string) $request->input('native', ''));
        $name = trim((string) $request->input('name', ''));
        $dir = strtolower(trim((string) $request->input('direction', 'ltr'))) === 'rtl' ? 'rtl' : 'ltr';

        if (! preg_match('/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/', $locale)) {
            return $this->error('locale 格式应为 en / pt_BR / zh_TW 这样', 422);
        }
        if ($code === '') {
            $code = strtolower(str_replace('_', '-', $locale));
        }
        if (! preg_match('/^[a-z]{2,8}(-[a-z]{2,4})?$/', $code)) {
            return $this->error('URL 段只能是小写字母，如 ja / pt-br', 422);
        }
        if ($native === '') {
            return $this->error('请填写语言本地名（切换器上显示的名字）', 422);
        }
        if (DB::table('languages')->where('locale', $locale)->exists()) {
            return $this->error('这种语言已存在', 422);
        }
        if (DB::table('languages')->where('code', $code)->exists()) {
            return $this->error('URL 段 ' . $code . ' 已被占用', 422);
        }

        $sort = (int) DB::table('languages')->max('sort') + 10;

        $id = DB::table('languages')->insertGetId([
            'locale' => $locale,
            'code' => $code,
            'name' => $name !== '' ? $name : $native,
            'native' => $native,
            'direction' => $dir,
            'enabled' => false,
            'is_default' => false,
            'status' => 'seed',
            'source' => 'manual',
            'sort' => $sort,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 立即生成 PO 骨架（msgstr 留空），译者拿到文件就能开工
        $created = $this->packs->scaffold($locale, 'zh_CN');

        $this->registry->flush();

        return $this->success([
            'id' => $id,
            'locale' => $locale,
            'code' => $code,
            'po_created' => $created,
            'po_hint' => '把 po/' . $locale . '/ 下的 .po 交给译者，译完调用编译接口即可上线',
        ], '语言已创建，等待翻译');
    }

    /** 修改语言（名称/方向/排序/启停/设为默认） */
    public function update(Request $request, string $locale)
    {
        if (! $this->registry->usingDatabase()) {
            return $this->error('语言表尚未初始化，请先执行迁移', 500);
        }

        $row = DB::table('languages')->where('locale', $locale)->first();
        if (! $row) {
            return $this->error('语言不存在', 404);
        }

        $patch = ['updated_at' => now()];

        foreach (['name', 'native', 'code'] as $field) {
            if ($request->has($field)) {
                $v = trim((string) $request->input($field));
                if ($v === '') {
                    return $this->error($field . ' 不能为空', 422);
                }
                if ($field === 'code' && ! preg_match('/^[a-z]{2,8}(-[a-z]{2,4})?$/', $v)) {
                    return $this->error('URL 段只能是小写字母', 422);
                }
                if ($field === 'code' && DB::table('languages')->where('code', $v)->where('locale', '!=', $locale)->exists()) {
                    return $this->error('URL 段已被占用', 422);
                }
                $patch[$field] = $v;
            }
        }

        if ($request->has('direction')) {
            $patch['direction'] = strtolower((string) $request->input('direction')) === 'rtl' ? 'rtl' : 'ltr';
        }

        if ($request->has('sort')) {
            $patch['sort'] = (int) $request->input('sort');
        }

        // 启用/停用：默认语言不许停用
        if ($request->has('enabled')) {
            $enabled = (bool) $request->input('enabled');
            if (! $enabled && (bool) $row->is_default) {
                return $this->error('默认语言不能停用，请先把别的语言设为默认', 422);
            }
            if ($enabled) {
                $patch['enabled'] = true;
                if ($row->status === 'seed') {
                    $patch['status'] = 'active';
                }
            } else {
                $patch['enabled'] = false;
                $patch['status'] = 'seed';
            }
        }

        // 设为默认：自动同时启用，并清掉原来的默认
        if ($request->boolean('is_default')) {
            DB::table('languages')->where('locale', '!=', $locale)->update(['is_default' => false, 'updated_at' => now()]);
            $patch['is_default'] = true;
            $patch['enabled'] = true;
            $patch['status'] = 'active';
        }

        DB::table('languages')->where('locale', $locale)->update($patch);

        $this->registry->flush();
        $this->refreshRoutes();

        return $this->success(['locale' => $locale], '已保存');
    }

    /** 删除语言（默认语言、最后一种语言不可删） */
    public function destroy(string $locale)
    {
        if (! $this->registry->usingDatabase()) {
            return $this->error('语言表尚未初始化，请先执行迁移', 500);
        }

        $row = DB::table('languages')->where('locale', $locale)->first();
        if (! $row) {
            return $this->error('语言不存在', 404);
        }
        if ((bool) $row->is_default) {
            return $this->error('默认语言不能删除，请先切换默认语言', 422);
        }
        if (DB::table('languages')->count() <= 1) {
            return $this->error('至少要保留一种语言', 422);
        }

        DB::table('languages')->where('locale', $locale)->delete();
        $this->registry->flush();
        $this->refreshRoutes();

        return $this->success(['locale' => $locale], '已删除（PO 文件保留在磁盘，可随时恢复）');
    }

    /** 某语言某域的缺失词条，给翻译外包用 */
    public function missing(Request $request, string $locale, string $domain)
    {
        $rows = $this->packs->missing($locale, $domain);

        if ($request->boolean('download')) {
            $lines = [];
            foreach ($rows as $msgid => $source) {
                $lines[] = 'msgid "' . str_replace('"', '\\"', (string) $msgid) . '"';
                $lines[] = 'msgstr ""';
                $lines[] = '';
            }

            return response(implode("\n", $lines), 200, [
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="missing-' . $locale . '-' . $domain . '.po"',
            ]);
        }

        return $this->success([
            'locale' => $locale,
            'domain' => $domain,
            'count' => count($rows),
            'items' => $rows,
        ]);
    }

    protected function idOf(string $locale): ?int
    {
        try {
            return (int) (DB::table('languages')->where('locale', $locale)->value('id') ?? 0) ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function refreshRoutes(): void
    {
        try {
            Artisan::call('route:clear');
        } catch (\Throwable $e) {
            // 清缓存失败不影响业务
        }
    }
}
