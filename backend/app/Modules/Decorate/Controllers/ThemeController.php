<?php

namespace App\Modules\Decorate\Controllers;

use App\Core\Theme\Customizer;
use App\Core\Theme\ThemeInstaller;
use App\Core\Theme\ThemeManager;
use App\Core\Controllers\BaseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class ThemeController extends BaseController
{
    public function __construct(
        protected ThemeManager $theme,
        protected ThemeInstaller $installer,
        protected Customizer $customizer
    ) {
    }

    /** 主题列表（后台） */
    public function index()
    {
        $activeKey = $this->theme->activeKey();
        $installed = $this->installer->installed();
        $list = [];
        foreach ($this->theme->all() as $key => $meta) {
            $meta['active'] = $key === $activeKey;
            $meta['builtin'] = in_array($key, ['default'], true);
            $meta['source'] = $installed[$key] ?? null;
            // T-08：主题必须声明自己支持哪些能力（菜单/小工具/模板片段/定制器/区块样式），
            // 没声明的一律标出来——站主换主题前就能知道会不会丢侧栏、丢菜单。
            $supports = $meta['supports'] ?? null;
            $meta['supports_declared'] = is_array($supports) && $supports !== [];
            $meta['supports_list'] = is_array($supports) ? array_values($supports) : [];
            unset($meta['path']);
            $list[] = $meta;
        }

        return $this->success([
            'list' => $list,
            'active' => $activeKey,
            // 上一个主题：后台据此显示"退回"按钮（T-07）
            'rollback' => $this->theme->previousKey(),
        ]);
    }

    /** GET /admin/theme/options —— 定制器的字段定义与当前值（T-06） */
    public function options()
    {
        return $this->success([
            'schema' => Customizer::schema(),
            'values' => $this->customizer->all(),
        ]);
    }

    /** PUT /admin/theme/options —— 保存定制（只写白名单键） */
    public function optionsSave(Request $request)
    {
        $input = $request->input('options', $request->all());
        if (!is_array($input)) {
            return $this->error('参数格式不对', 422);
        }

        $result = $this->customizer->save($input);

        return $this->success([
            'saved'   => array_keys($result['saved']),
            'skipped' => $result['skipped'],
            'values'  => $this->customizer->all(),
        ], '已保存');
    }

    /** 上传安装主题（zip） */
    public function install(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:zip|max:' . (ThemeInstaller::MAX_BYTES / 1024),
        ], [
            'file.mimes' => '只接受 .zip 主题包',
            'file.max' => '主题包不能超过 ' . (ThemeInstaller::MAX_BYTES / 1024 / 1024) . 'MB',
        ]);

        $file = $request->file('file');
        try {
            $result = $this->installer->install($file->getRealPath(), $file->getClientOriginalName());
        } catch (\Throwable $e) {
            return $this->error($e->getMessage(), 422);
        }

        Artisan::call('view:clear');

        return $this->success($result, $result['replaced']
            ? '主题「' . $result['title'] . '」已升级覆盖'
            : '主题「' . $result['title'] . '」安装完成');
    }

    /** 卸载主题（移入回收目录，不物理删除） */
    public function destroy(string $key)
    {
        try {
            $result = $this->installer->remove($key, $this->theme->activeKey());
        } catch (\Throwable $e) {
            return $this->error($e->getMessage(), 422);
        }

        Artisan::call('view:clear');

        return $this->success($result, '主题已卸载，文件保留在服务器回收目录');
    }

    /** 切换主题 */
    public function setActive(Request $request)
    {
        $data = $request->validate([
            'key' => 'required|string|max:64',
        ]);

        if (!$this->theme->setActive($data['key'])) {
            return $this->error('主题不存在：' . $data['key'], 404);
        }

        // 主题视图目录变了，Blade 编译缓存要清掉，否则还会渲上一个主题的版式
        Artisan::call('view:clear');

        return $this->success([
            'active' => $this->theme->activeKey(),
            'theme' => $this->theme->publicConfig(),
            'rollback' => $this->theme->previousKey(),
        ], '主题已切换');
    }

    /**
     * 回滚到上一个主题（T-07）
     *
     * 换主题前 ThemeManager::setActive 会记下原主题，这里切回去。
     * 后台点错了能一键退，不用去服务器跑命令。
     */
    public function rollback()
    {
        $previous = $this->theme->previousKey();
        if ($previous === null) {
            return $this->error('没有可回滚的主题（还没切换过，或上一个主题已被删除）', 422);
        }

        $current = $this->theme->activeKey();
        if (!$this->theme->setActive($previous)) {
            return $this->error('回滚失败：主题目录不见了', 422);
        }

        Artisan::call('view:clear');

        return $this->success([
            'active' => $this->theme->activeKey(),
            'from'   => $current,
        ], '已切回「' . $previous . '」');
    }

    /** 前台读取当前主题（公开） */
    public function current()
    {
        return $this->success($this->theme->publicConfig());
    }
}
