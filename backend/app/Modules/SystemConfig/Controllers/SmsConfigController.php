<?php
namespace App\Modules\SystemConfig\Controllers;

use App\Core\Controllers\BaseController;
use App\Modules\SystemConfig\Services\SmsSender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 短信通道配置（后台）
 *
 * 口径：后台填完保存即生效，不写 .env、不改服务器、不重启进程。
 * 所有取值都来自 sms_configs 表，SmsSender 每次发送实时读取。
 */
class SmsConfigController extends BaseController
{
    /** 可写字段白名单：避免前端传什么就落什么 */
    protected const FIELDS = ['name', 'gateway', 'access_key', 'secret_key', 'sign_name', 'template_code', 'status', 'extra'];

    public function index()
    {
        $list = DB::table('sms_configs')->orderBy('id', 'asc')->get();
        foreach ($list as $item) {
            $this->maskRow($item);
        }
        return $this->success($list);
    }

    protected function maskRow($item): void
    {
        if (!empty($item->secret_key)) {
            $item->secret_key = substr($item->secret_key, 0, 4) . '****';
        }
        if (isset($item->extra) && is_string($item->extra) && $item->extra !== '') {
            $decoded = json_decode($item->extra, true);
            if (is_array($decoded)) {
                $item->extra = $decoded;
            }
        }
    }

    protected function pick(Request $request): array
    {
        $data = [];
        foreach (self::FIELDS as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);
                if ($field === 'extra' && is_array($value)) {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE);
                }
                $data[$field] = $value;
            }
        }
        return $data;
    }

    public function store(Request $request)
    {
        $data = $this->pick($request);
        if (empty($data['gateway'])) {
            return $this->error('缺少短信网关标识 gateway', 422);
        }
        $data['created_at'] = now();
        $data['updated_at'] = now();
        $id = DB::table('sms_configs')->insertGetId($data);
        return $this->success(['id' => $id], '添加成功');
    }

    /** 保存短信通道配置：同一网关视为同一条配置，保存即生效 */
    public function setConfig(Request $request)
    {
        $data = $this->pick($request);
        if (empty($data)) {
            return $this->error('没有需要保存的配置项', 422);
        }
        $data['updated_at'] = now();
        $query = DB::table('sms_configs');
        if ($request->filled('id')) {
            $query->where('id', $request->input('id'));
        } elseif (!empty($data['gateway'])) {
            $query->where('gateway', $data['gateway']);
        } else {
            return $this->error('缺少短信网关标识 gateway', 422);
        }
        if ((clone $query)->exists()) {
            // 密钥留空或仍是脱敏值表示不修改，避免回显被清空
            if (array_key_exists('secret_key', $data)
                && ($data['secret_key'] === '' || str_ends_with((string) $data['secret_key'], '****'))) {
                unset($data['secret_key']);
            }
            $query->update($data);
            return $this->success(null, '保存成功，已立即生效');
        }
        $data['created_at'] = now();
        $id = DB::table('sms_configs')->insertGetId($data);
        return $this->success(['id' => $id], '保存成功，已立即生效');
    }

    public function update(Request $request, $id)
    {
        $data = $this->pick($request);
        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }
        if (array_key_exists('secret_key', $data)
            && ($data['secret_key'] === '' || str_ends_with((string) $data['secret_key'], '****'))) {
            unset($data['secret_key']);
        }
        $data['updated_at'] = now();
        DB::table('sms_configs')->where('id', $id)->update($data);
        return $this->success(null, '更新成功');
    }

    public function destroy($id)
    {
        DB::table('sms_configs')->where('id', $id)->delete();
        return $this->success(null, '删除成功');
    }

    public function getConfig()
    {
        $configs = DB::table('sms_configs')->orderBy('id', 'asc')->get();
        $result = [];
        foreach ($configs as $config) {
            $this->maskRow($config);
            $result[$config->gateway ?: $config->id] = $config;
        }
        return $this->success($result);
    }

    /** 当前通道是否已开通（后台顶部状态条用） */
    public function status()
    {
        $sender = new SmsSender();
        return $this->success(array_merge($sender->status(), [
            'gateways' => SmsSender::GATEWAYS,
        ]));
    }

    /** 发送一条测试短信，验证配置是否真的通 */
    public function test(Request $request)
    {
        $request->validate(['mobile' => 'required|string']);
        $mobile = preg_replace('/\D/', '', (string) $request->input('mobile'));
        if (!preg_match('/^1[3-9]\d{9}$/', $mobile)) {
            return $this->error('请输入正确的 11 位手机号', 422);
        }

        $sender = new SmsSender();
        $status = $sender->status();
        if (!$status['enabled']) {
            return $this->error($status['message'], 422);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $result = $sender->sendCode($mobile, $code, 'test');

        if (!$result['success']) {
            return $this->error('测试发送失败：' . $result['message'], 502);
        }
        return $this->success(['masked' => $sender->mask($mobile)], '测试短信已提交，请查收');
    }

    /** 发送记录（分页 + 统计） */
    public function logs(Request $request)
    {
        $q = DB::table('sms_logs');

        if ($request->filled('status')) {
            $q->where('status', $request->input('status'));
        }
        if ($request->filled('keyword')) {
            $kw = '%' . $request->input('keyword') . '%';
            $q->where(function ($w) use ($kw) {
                $w->where('mobile', 'like', $kw)
                    ->orWhere('scene', 'like', $kw)
                    ->orWhere('gateway', 'like', $kw)
                    ->orWhere('message', 'like', $kw);
            });
        }
        if ($request->filled('start_time')) {
            $q->where('created_at', '>=', $request->input('start_time'));
        }
        if ($request->filled('end_time')) {
            $q->where('created_at', '<=', $request->input('end_time') . ' 23:59:59');
        }

        $total = (clone $q)->count();
        $today = DB::table('sms_logs')->where('created_at', '>=', now()->startOfDay());
        $stats = [
            'total'       => DB::table('sms_logs')->count(),
            'today'       => (clone $today)->count(),
            'today_fail'  => (clone $today)->where('status', 'fail')->count(),
        ];

        $page  = max(1, (int) $request->input('page', 1));
        $limit = min(100, max(1, (int) $request->input('limit', 20)));

        $rows = $q->orderByDesc('id')->forPage($page, $limit)->get();

        return $this->success([
            'list'     => $rows,
            'total'    => $total,
            'stats'    => $stats,
            'page'     => $page,
            'limit'    => $limit,
        ]);
    }
}
