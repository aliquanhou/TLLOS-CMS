<?php
namespace App\Modules\AdminManage\Controllers;

use App\Core\Controllers\BaseController;
use Illuminate\Support\Facades\DB;

/**
 * 管理员部门
 *
 * 原先是 routes/api/v1.php 里的内联闭包路由，闭包无法被 route:cache 序列化，
 * 迁入模块时一并改为控制器方法（P-03）。
 */
class DeptController extends BaseController
{
    public function index()
    {
        $list = DB::table('admin_depts')->orderBy('sort', 'asc')->get();

        return $this->success(['list' => $list, 'total' => count($list)]);
    }
}
