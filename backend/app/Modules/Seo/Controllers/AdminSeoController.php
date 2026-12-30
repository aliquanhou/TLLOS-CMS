<?php

namespace App\Modules\Seo\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Setting\Setting;
use App\Modules\Seo\Support\SeoAudit;
use App\Modules\Seo\Support\SeoResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 后台 SEO 配置接口。
 *
 * 三条纪律（改这个控制器前先读）：
 *   1. 空字符串表示「不覆盖」，一律存 null，不存 ''。
 *      否则清空一个字段会变成「用空标题覆盖站点标题」，线上直接没标题。
 *   2. 预览与线上共用 SeoResolver，不允许在控制器里另写一套合并逻辑。
 *   3. 导入按路径 upsert，重复导入同一份 CSV 结果不变（幂等）。
 */
class AdminSeoController extends BaseController
{
    // ---------------------------------------------------------------- 全局默认

    public function settings()
    {
        $saved = Setting::group('seo');

        return $this->success([
            'values'   => array_merge(SeoResolver::DEFAULTS, $saved),
            'defaults' => SeoResolver::DEFAULTS,
            'help'     => [
                'title_template'   => '{title} 为页面标题，{sitename} 为站点名；例：{title} | {sitename}',
                'default_robots'   => '常用：index, follow / noindex, follow / noindex, nofollow',
                'hreflang_enabled' => '关掉后全站不再输出 hreflang 备用链接',
                'title_max'        => '只影响体检与字数条，不截断实际输出',
                'desc_max'         => '同上',
                'alt_template'     => '图片 alt 模板，{name} 名称、{spec} 规格，用于花型图与列表卡',
            ],
        ]);
    }

    public function saveSettings(Request $request)
    {
        $in = $request->only(array_keys(SeoResolver::DEFAULTS));

        $pairs = [];
        foreach ($in as $k => $v) {
            if (! is_scalar($v) && $v !== null) {
                continue;
            }
            $pairs[$k] = (string) $v;
        }

        if ($pairs === []) {
            return $this->error('没有可保存的字段');
        }

        Setting::groupSet('seo', $pairs);

        return $this->success(Setting::group('seo'), '已保存');
    }

    // ---------------------------------------------------------------- 页面配置

    public function pages(Request $request)
    {
        $q = DB::table('seo_pages')->orderBy('priority')->orderByDesc('updated_at');

        if ($kw = trim((string) $request->query('keyword', ''))) {
            $q->where('path', 'like', '%' . $kw . '%');
        }

        $total = (clone $q)->count();
        $page  = max(1, (int) $request->query('page', 1));
        $size  = min(200, max(10, (int) $request->query('page_size', 20)));

        $rows = $q->forPage($page, $size)->get()->map(function ($r) {
            $arr = (array) $r;
            $arr['_report'] = SeoResolver::lengthReport((string) $r->title, (string) $r->description, Setting::group('seo'));

            return $arr;
        });

        return $this->success(['list' => $rows, 'total' => $total, 'page' => $page, 'page_size' => $size]);
    }

    public function savePage(Request $request)
    {
        $path = SeoResolver::normalizePath((string) $request->input('path', ''));
        if ($path === '' || $path === '/') {
            if ($path !== '/') {
                return $this->error('路径必填，且必须以 / 开头');
            }
        }
        if (str_contains($path, '..') || str_contains($path, ' ')) {
            return $this->error('路径不合法');
        }

        $data = [
            'title'       => self::nz($request->input('title')),
            'description' => self::nz($request->input('description')),
            'keywords'    => self::nz($request->input('keywords')),
            'canonical'   => self::nz($request->input('canonical')),
            'robots'      => self::nz($request->input('robots')),
            'og_image'    => self::nz($request->input('og_image')),
            'og_title'    => self::nz($request->input('og_title')),
            'og_description' => self::nz($request->input('og_description')),
            'note'        => self::nz($request->input('note')),
            'status'      => (int) $request->input('status', 1) === 1 ? 1 : 0,
            'priority'    => SeoResolver::priorityOf($path),
            'updated_at'  => now(),
        ];

        // 附加 JSON-LD 必须能解析，坏 JSON 不落库（否则线上 head 里塞一段坏数据）
        $extra = trim((string) $request->input('jsonld_extra', ''));
        if ($extra !== '') {
            if (json_decode($extra, true) === null && json_last_error() !== JSON_ERROR_NONE) {
                return $this->error('附加 JSON-LD 不是合法 JSON：' . json_last_error_msg());
            }
            $data['jsonld_extra'] = $extra;
        } else {
            $data['jsonld_extra'] = null;
        }

        $id = (int) $request->input('id', 0);
        $exists = DB::table('seo_pages')->where('path', $path)->first();

        if ($id > 0 && $exists && (int) $exists->id !== $id) {
            return $this->error('这个路径已被另一条配置占用（ID ' . $exists->id . '）');
        }

        if ($id > 0) {
            $data['admin_id'] = optional($request->user())->id;
            DB::table('seo_pages')->where('id', $id)->update($data);

            return $this->success(['id' => $id], '已保存');
        }

        if ($exists) {
            DB::table('seo_pages')->where('id', $exists->id)->update($data);

            return $this->success(['id' => $exists->id], '已按路径更新');
        }

        $data['path'] = $path;
        $data['created_at'] = now();
        $data['admin_id'] = optional($request->user())->id;
        $id = DB::table('seo_pages')->insertGetId($data);

        return $this->success(['id' => $id], '已新增');
    }

    public function deletePage($id)
    {
        DB::table('seo_pages')->where('id', (int) $id)->delete();

        return $this->success(null, '已删除');
    }

    /** 预览：给一个路径，返回命中的规则与合并后的最终值 */
    public function resolve(Request $request)
    {
        $path = SeoResolver::normalizePath((string) $request->query('path', '/'));
        $rows = DB::table('seo_pages')->where('status', 1)->get()->map(fn ($r) => (array) $r)->all();
        $hit  = SeoResolver::match($path, $rows);

        $site = [
            'title'       => (string) $request->query('title', ''),
            'description' => (string) $request->query('description', ''),
            'canonical'   => $path,
            'robots'      => '',
        ];

        $final = SeoResolver::apply($site, Setting::group('seo'), $hit, $path);

        return $this->success([
            'path'    => $path,
            'matched' => $hit['path'] ?? null,
            'final'   => $final,
            'report'  => SeoResolver::lengthReport((string) $final['title'], (string) $final['description'], Setting::group('seo')),
        ]);
    }

    /** 批量导入：{ csv: "path,title,description,robots,canonical\n..." } */
    public function import(Request $request)
    {
        $csv = (string) $request->input('csv', '');
        if (trim($csv) === '') {
            return $this->error('CSV 内容为空');
        }

        $lines = preg_split('/\R/', trim($csv)) ?: [];
        $head  = self::splitCsv(array_shift($lines) ?? '');
        $index = [];
        foreach ($head as $i => $h) {
            $index[strtolower(trim($h))] = $i;
        }

        $need = ['path'];
        foreach ($need as $k) {
            if (! isset($index[$k])) {
                return $this->error('表头必须有 path 列，实际表头：' . implode(',', $head));
            }
        }

        $ok = 0;
        $skipped = [];
        $bad = [];

        foreach ($lines as $ln => $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = self::splitCsv($line);
            $path  = SeoResolver::normalizePath((string) ($cells[$index['path']] ?? ''));
            if ($path === '' || $path === '/') {
                $bad[] = '第 ' . ($ln + 2) . ' 行路径为空';
                continue;
            }
            if (! str_starts_with($path, '/')) {
                $bad[] = '第 ' . ($ln + 2) . ' 行路径必须以 / 开头';
                continue;
            }

            $title = self::cell($cells, $index, 'title');
            $desc  = self::cell($cells, $index, 'description');
            if ($title === '' && $desc === '') {
                $skipped[] = $path . '（标题与描述都空，跳过）';
                continue;
            }

            $payload = [
                'title'       => $title !== '' ? $title : null,
                'description' => $desc !== '' ? $desc : null,
                'robots'      => self::cell($cells, $index, 'robots') ?: null,
                'canonical'   => self::cell($cells, $index, 'canonical') ?: null,
                'priority'    => SeoResolver::priorityOf($path),
                'updated_at'  => now(),
            ];

            $exists = DB::table('seo_pages')->where('path', $path)->first();
            if ($exists) {
                DB::table('seo_pages')->where('id', $exists->id)->update($payload);
            } else {
                $payload['path'] = $path;
                $payload['status'] = 1;
                $payload['created_at'] = now();
                DB::table('seo_pages')->insert($payload);
            }
            $ok++;
        }

        return $this->success([
            'saved'   => $ok,
            'skipped' => $skipped,
            'bad'     => $bad,
        ], "导入完成：写入 {$ok} 条");
    }

    // ---------------------------------------------------------------- 体检

    public function audit()
    {
        $g = Setting::group('seo');
        $rows = DB::table('seo_pages')->where('status', 1)->get();

        $pages = [];
        foreach ($rows as $r) {
            $pages[] = [
                'path'        => (string) $r->path,
                'title'       => (string) $r->title,
                'description' => (string) $r->description,
                'robots'      => (string) $r->robots,
                'in_sitemap'  => true,
            ];
        }

        $result = SeoAudit::run($pages, $g);

        // 覆盖度：站内本该有 SEO 配置的页面有多少、配了多少（只读计数，不改任何表）
        $coverage = ['products' => 0, 'posts' => 0, 'configured' => count($pages)];
        if (Schema::hasTable('products')) {
            $coverage['products'] = (int) DB::table('products')->whereNull('deleted_at')->where('status', 1)->count();
        }
        if (Schema::hasTable('posts')) {
            $coverage['posts'] = (int) DB::table('posts')->whereNull('deleted_at')->where('status', 1)->where('post_type', 'post')->count();
        }
        $result['coverage'] = $coverage;

        return $this->success($result);
    }

    // ---------------------------------------------------------------- 跳转

    public function redirects(Request $request)
    {
        $q = DB::table('seo_redirects')->orderByDesc('updated_at');
        if ($kw = trim((string) $request->query('keyword', ''))) {
            $q->where(function ($w) use ($kw) {
                $w->where('from_path', 'like', "%{$kw}%")->orWhere('to_url', 'like', "%{$kw}%");
            });
        }

        $total = (clone $q)->count();
        $page = max(1, (int) $request->query('page', 1));
        $size = min(200, max(10, (int) $request->query('page_size', 20)));

        return $this->success([
            'list'      => $q->forPage($page, $size)->get(),
            'total'     => $total,
            'page'      => $page,
            'page_size' => $size,
        ]);
    }

    public function saveRedirect(Request $request)
    {
        $from = SeoResolver::normalizePath((string) $request->input('from_path', ''));
        $to   = trim((string) $request->input('to_url', ''));

        if ($from === '' || $from === '/') {
            return $this->error('来源路径必填，且不能是根路径');
        }
        if ($to === '') {
            return $this->error('目标 URL 必填');
        }
        if ($from === $to) {
            return $this->error('来源与目标相同，会形成自我跳转');
        }
        if (! preg_match('~^/[^ ]*$|^https?://[^\s]+$~', $to)) {
            return $this->error('目标必须是站内绝对路径（/ 开头）或完整 URL');
        }

        $code = (int) $request->input('code', 301);
        if (! in_array($code, [301, 302, 307, 308], true)) {
            return $this->error('状态码只支持 301/302/307/308');
        }

        $payload = [
            'to_url'     => $to,
            'code'       => $code,
            'enabled'    => (int) $request->input('enabled', 1) === 1 ? 1 : 0,
            'note'       => self::nz($request->input('note')),
            'updated_at' => now(),
        ];

        $id = (int) $request->input('id', 0);
        if ($id > 0) {
            DB::table('seo_redirects')->where('id', $id)->update($payload);

            return $this->success(['id' => $id], '已保存');
        }

        $exists = DB::table('seo_redirects')->where('from_path', $from)->first();
        if ($exists) {
            DB::table('seo_redirects')->where('id', $exists->id)->update($payload);

            return $this->success(['id' => $exists->id], '已按来源路径更新');
        }

        $payload['from_path'] = $from;
        $payload['created_at'] = now();
        $id = DB::table('seo_redirects')->insertGetId($payload);

        return $this->success(['id' => $id], '已新增');
    }

    public function deleteRedirect($id)
    {
        DB::table('seo_redirects')->where('id', (int) $id)->delete();

        return $this->success(null, '已删除');
    }

    // ---------------------------------------------------------------- 工具

    /** 空白一律存 null：空串会被当成「用空值覆盖」 */
    private static function nz($v): ?string
    {
        if ($v === null) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }

    /** 极简 CSV 拆分：支持双引号包裹与内部逗号 */
    private static function splitCsv(string $line): array
    {
        $out = [];
        $cur = '';
        $inQ = false;
        $len = strlen($line);

        for ($i = 0; $i < $len; $i++) {
            $ch = $line[$i];
            if ($ch === '"') {
                if ($inQ && $i + 1 < $len && $line[$i + 1] === '"') {
                    $cur .= '"';
                    $i++;
                } else {
                    $inQ = ! $inQ;
                }
                continue;
            }
            if ($ch === ',' && ! $inQ) {
                $out[] = $cur;
                $cur = '';
                continue;
            }
            $cur .= $ch;
        }
        $out[] = $cur;

        return $out;
    }

    private static function cell(array $cells, array $index, string $key): string
    {
        if (! isset($index[$key])) {
            return '';
        }

        return trim((string) ($cells[$index[$key]] ?? ''));
    }
}
