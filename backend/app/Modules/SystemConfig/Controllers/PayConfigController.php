<?php
namespace App\Modules\SystemConfig\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 支付渠道配置：读接口对私钥/密钥类字段做脱敏，写接口做掩码回填保护。
 * 目的：后台任何人（含财务角色）看到的都是掩码，真值只留在库里给支付网关用。
 */
class PayConfigController extends GenericConfigController {
    protected $table = 'pay_configs';

    private const SENSITIVE_KEYS = [
        'private_key', 'merchant_private_key', 'api_v3_key', 'api_key',
        'app_secret', 'secret', 'mch_key', 'serial_no', 'cert', 'pem',
    ];

    private const MASK_PREFIX = '******已配置';

    private function isSensitive(string $key): bool {
        $k = strtolower($key);
        return in_array($k, self::SENSITIVE_KEYS, true)
            || str_contains($k, 'private')
            || str_contains($k, 'secret')
            || str_contains($k, 'api_v3');
    }

    private function maskValue(string $key, $value) {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        if (!$this->isSensitive($key)) {
            return $value;
        }
        return self::MASK_PREFIX . '(长度' . strlen($value) . '，已隐藏)******';
    }

    private function maskConfig($configJson) {
        if (!is_string($configJson) || $configJson === '') {
            return $configJson;
        }
        $data = json_decode($configJson, true);
        if (!is_array($data)) {
            return $configJson;
        }
        foreach ($data as $k => $v) {
            $data[$k] = $this->maskValue((string) $k, $v);
        }
        return json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    public function index(Request $request) {
        $query = DB::table($this->table);
        if ($request->filled('keyword') && $this->hasColumn('name')) {
            $query->where('name', 'like', '%' . $request->input('keyword') . '%');
        }
        if ($this->hasColumn('sort')) {
            $query->orderBy('sort', 'asc');
        }
        $list = $query->orderBy('id', 'asc')->get();
        foreach ($list as $row) {
            if (isset($row->config)) {
                $row->config = $this->maskConfig($row->config);
            }
        }
        return $this->success(['list' => $list, 'total' => count($list)]);
    }

    public function show($id) {
        $row = DB::table($this->table)->where('id', $id)->first();
        if (!$row) {
            return $this->error('记录不存在', 404);
        }
        if (isset($row->config)) {
            $row->config = $this->maskConfig($row->config);
        }
        return $this->success($row);
    }

    public function update(Request $request, $id) {
        $data = $this->fillableData($request);
        if (empty($data)) {
            return $this->error('没有需要更新的字段', 422);
        }

        // 掩码回填保护：前端提交的是掩码串/空串时，沿用库中真值，禁止把星号写进库
        $origin = DB::table($this->table)->where('id', $id)->first();
        if (isset($data['config']) && $origin && !empty($origin->config)) {
            $newCfg = json_decode((string) $data['config'], true);
            $oldCfg = json_decode((string) $origin->config, true);
            if (is_array($newCfg) && is_array($oldCfg)) {
                foreach ($newCfg as $k => $v) {
                    $incoming = is_string($v) ? $v : '';
                    $looksMasked = str_contains($incoming, self::MASK_PREFIX);
                    if ($this->isSensitive((string) $k) && ($looksMasked || $incoming === '')) {
                        if (array_key_exists($k, $oldCfg)) {
                            $newCfg[$k] = $oldCfg[$k];
                        }
                    }
                }
                $data['config'] = json_encode($newCfg, JSON_UNESCAPED_UNICODE);
            }
        }

        if ($this->hasColumn('updated_at')) {
            $data['updated_at'] = now();
        }
        DB::table($this->table)->where('id', $id)->update($data);
        return $this->success(null, '更新成功');
    }
}
