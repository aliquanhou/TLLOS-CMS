<?php

namespace App\Modules\Core\Controllers;

use App\Core\Controllers\BaseController;
use App\Core\Media\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 后台媒体库（地基 G-04）
 *
 * 统一浏览/搜索/删除全站上传文件；删除受引用保护，被业务引用的文件拒绝删除。
 */
class MediaController extends BaseController
{
    /** GET /admin/media?keyword=&mime=&page=1&page_size=24 */
    public function index(Request $request)
    {
        $query = DB::table('media');

        if ($kw = trim((string) $request->input('keyword', ''))) {
            $query->where(function ($q) use ($kw) {
                $q->where('name', 'like', '%' . $kw . '%')
                    ->orWhere('path', 'like', '%' . $kw . '%');
            });
        }

        if ($mime = $request->input('mime')) {
            $query->where('mime', 'like', $mime . '%');
        }

        $pageSize = min(max((int) $request->input('page_size', 24), 1), 100);
        $total = (clone $query)->count();

        $rows = $query->orderByDesc('id')
            ->forPage((int) $request->input('page', 1), $pageSize)
            ->get()
            ->map(function ($row) {
                $item = (array) $row;
                $item['thumb_url'] = $row->thumb_path ? '/storage/' . $row->thumb_path : null;

                return $item;
            });

        return $this->success([
            'list'      => $rows,
            'total'     => $total,
            'page'      => (int) $request->input('page', 1),
            'page_size' => $pageSize,
        ]);
    }

    /** GET /admin/media/stats —— 存储概览 */
    public function stats()
    {
        $total = DB::table('media')->count();
        $size = (int) DB::table('media')->sum('size');
        $images = DB::table('media')->where('mime', 'like', 'image/%')->count();
        $videos = DB::table('media')->where('mime', 'like', 'video/%')->count();
        $referenced = DB::table('media')->where('ref_count', '>', 0)->count();

        return $this->success([
            'total'      => $total,
            'total_size' => $size,
            'images'     => $images,
            'videos'     => $videos,
            'referenced' => $referenced,
        ]);
    }

    /** DELETE /admin/media/{id}?force=1 */
    public function destroy(Request $request, int $id)
    {
        $row = DB::table('media')->where('id', $id)->first();
        if (!$row) {
            return $this->error('文件不存在', 404);
        }

        $force = (bool) $request->boolean('force');
        if ((int) $row->ref_count > 0 && !$force) {
            return $this->error('该文件正被 ' . $row->ref_count . ' 处引用，不能删除', 409);
        }

        $ok = app(MediaService::class)->delete($id, $force);

        return $ok ? $this->success(null, '已删除') : $this->error('删除失败', 500);
    }

    /**
     * POST /admin/media/{id}/attach —— 业务侧声明引用 +1
     * POST /admin/media/{id}/detach —— 解除引用 -1
     */
    public function attach(int $id)
    {
        app(MediaService::class)->attach($id);

        return $this->success(['id' => $id], '引用已登记');
    }

    public function detach(int $id)
    {
        app(MediaService::class)->detach($id);

        return $this->success(['id' => $id], '引用已解除');
    }
}
