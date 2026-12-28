<?php

namespace App\Modules\Product\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 下载凭证台账（后台）
 *
 * 口径（2026-12-26 定稿）：在线下载是对外唯一交付方式，
 * 每次下载由系统生成一条凭证，落 download_logs，后台可按时间/订单/账号/图案查。
 */
class DownloadLedgerController extends BaseController
{
    /** GET /admin/download-logs */
    public function index(Request $request)
    {
        $page     = max(1, (int) $request->input('page', 1));
        $pageSize = min(100, max(10, (int) $request->input('page_size', 20)));
        $keyword  = trim((string) $request->input('keyword', ''));
        $start    = trim((string) $request->input('start', ''));
        $end      = trim((string) $request->input('end', ''));
        $productId = (int) $request->input('product_id', 0);

        $q = DB::table('download_logs');
        if ($keyword !== '') {
            $q->where(function ($w) use ($keyword) {
                $w->where('order_no', 'like', "%{$keyword}%")
                  ->orWhere('account', 'like', "%{$keyword}%")
                  ->orWhere('product_name', 'like', "%{$keyword}%")
                  ->orWhere('ip', 'like', "%{$keyword}%");
            });
        }
        if ($start !== '') $q->where('created_at', '>=', $start . ' 00:00:00');
        if ($end !== '')   $q->where('created_at', '<=', $end . ' 23:59:59');
        if ($productId > 0) $q->where('product_id', $productId);

        $total = (clone $q)->count();
        $rows = (clone $q)->orderByDesc('id')
            ->offset(($page - 1) * $pageSize)->limit($pageSize)->get();

        $list = [];
        foreach ($rows as $r) {
            $list[] = [
                'id'           => (int) $r->id,
                'order_no'     => (string) $r->order_no,
                'order_id'     => (int) $r->order_id,
                'account'      => (string) $r->account,
                'user_id'      => (int) $r->user_id,
                'product_id'   => (int) $r->product_id,
                'product_name' => (string) $r->product_name,
                'file_name'    => (string) $r->file_name,
                'file_size'    => (int) $r->file_size,
                'size_text'    => $this->sizeText((int) $r->file_size),
                'ip'           => (string) $r->ip,
                'ua'           => (string) $r->ua,
                'source'       => $r->source === 'guest' ? '免登录' : '站内会员',
                'created_at'   => (string) $r->created_at,
            ];
        }

        $today = DB::table('download_logs')->where('created_at', '>=', date('Y-m-d') . ' 00:00:00')->count();

        return $this->success([
            'stats' => [
                'total'       => (int) DB::table('download_logs')->count(),
                'today'       => (int) $today,
                'orders'      => (int) DB::table('download_logs')->distinct()->count('order_no'),
                'users'       => (int) DB::table('download_logs')->distinct()->count('user_id'),
            ],
            'list'       => $list,
            'total'      => (int) $total,
            'page'       => $page,
            'page_size'  => $pageSize,
        ]);
    }

    /** GET /admin/download-logs/export 导出 CSV */
    public function export(Request $request)
    {
        $keyword = trim((string) $request->input('keyword', ''));
        $start   = trim((string) $request->input('start', ''));
        $end     = trim((string) $request->input('end', ''));

        $q = DB::table('download_logs');
        if ($keyword !== '') {
            $q->where(function ($w) use ($keyword) {
                $w->where('order_no', 'like', "%{$keyword}%")
                  ->orWhere('account', 'like', "%{$keyword}%")
                  ->orWhere('product_name', 'like', "%{$keyword}%");
            });
        }
        if ($start !== '') $q->where('created_at', '>=', $start . ' 00:00:00');
        if ($end !== '')   $q->where('created_at', '<=', $end . ' 23:59:59');

        $rows = $q->orderByDesc('id')->limit(20000)->get();

        $csv = "\xEF\xBB\xBF下载时间,订单号,账号,图案,文件,大小,来源,IP\r\n";
        foreach ($rows as $r) {
            $csv .= implode(',', [
                '"' . $r->created_at . '"',
                '"' . $r->order_no . '"',
                '"' . $r->account . '"',
                '"' . str_replace('"', '""', $r->product_name) . '"',
                '"' . $r->file_name . '"',
                '"' . $this->sizeText((int) $r->file_size) . '"',
                '"' . ($r->source === 'guest' ? '免登录' : '站内会员') . '"',
                '"' . $r->ip . '"',
            ]) . "\r\n";
        }

        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="download-logs-' . date('YmdHis') . '.csv"',
        ]);
    }

    private function sizeText(int $bytes): string
    {
        if ($bytes <= 0) return '-';
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        return round($bytes / 1048576, 2) . ' MB';
    }
}
