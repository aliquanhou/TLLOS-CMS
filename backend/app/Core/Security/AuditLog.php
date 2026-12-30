<?php

namespace App\Core\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 后台操作审计（P-03）
 *
 * 目标不是「记全部请求日志」——那是 access log 的活，而且噪音一多就没人看。
 * 这里只记「改了东西的动作」：登录、内容增删改、权限变更、模块启停、配置保存。
 * 每条都带操作人、模块、动作、被改的对象标识、IP。
 *
 * 落地方式有两层：
 *   1) AuditAdminActions 中间件覆盖所有非 GET 的后台请求（不用每个控制器记得写）；
 *   2) 登录这种「还没登录态」的动作由 AuthController 显式调用 failed()/login()。
 */
class AuditLog
{
    /** 敏感字段不落库 */
    protected const REDACT = [
        'password', 'password_confirmation', 'old_password', 'new_password',
        'token', 'access_token', 'secret', 'private_key', 'app_secret',
    ];

    /** 只记前 N 个字符，避免把整段正文塞进日志表 */
    protected const MAX_CONTENT = 500;

    public static function write(string $module, string $action, string $content = '', ?int $adminId = null, ?string $adminName = null): void
    {
        if (!Schema::hasTable('admin_logs')) {
            return;
        }

        try {
            DB::table('admin_logs')->insert([
                'admin_id'   => $adminId,
                'admin_name' => mb_substr((string) $adminName, 0, 50),
                'module'     => mb_substr($module, 0, 50),
                'action'     => mb_substr($action, 0, 50),
                'content'    => mb_substr($content, 0, self::MAX_CONTENT),
                'ip'         => request()->ip(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            // 审计失败不能影响业务：记到文件日志就够了
            logger()->error('audit write failed: ' . $e->getMessage());
        }
    }

    /** 登录成功 / 失败（此时还没有 admin 身份，单独给入口） */
    public static function login(bool $ok, string $username, ?int $adminId = null, string $note = ''): void
    {
        self::write(
            '登录',
            $ok ? 'login' : 'login.failed',
            ($ok ? '登录成功：' : '登录失败：') . $username . ($note !== '' ? '｜' . $note : ''),
            $adminId,
            $username
        );
    }

    /**
     * 把一次请求落成一条审计记录
     *
     * module 取后台路径的第一段（posts / modules / roles / settings…），
     * 这样按模块筛就能看出「谁在动权限」「谁在删内容」。
     */
    public static function fromRequest(Request $request, ?object $admin = null): void
    {
        $path = trim($request->path(), '/');                 // api/v1/admin/posts/760
        $segs = explode('/', $path);
        // 去掉 api/v1/admin
        $rest = array_slice($segs, 3);
        $module = $rest[0] ?? 'unknown';

        $action = strtolower($request->method());
        $target = $rest[1] ?? '';

        $payload = self::scrub($request->all());
        $summary = $target !== '' ? "{$target}" : '';
        if ($payload !== []) {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $summary .= ($summary !== '' ? ' ' : '') . mb_substr((string) $json, 0, 300);
        }

        self::write(
            $module,
            $action . ($target !== '' ? ':' . $target : ''),
            $summary,
            $admin?->id ? (int) $admin->id : null,
            $admin?->username ?? null
        );
    }

    /** 去掉敏感字段，长文本截断 */
    public static function scrub(array $input): array
    {
        $out = [];
        foreach ($input as $k => $v) {
            $lower = strtolower((string) $k);
            foreach (self::REDACT as $bad) {
                if (str_contains($lower, $bad)) {
                    $out[$k] = '***';
                    continue 2;
                }
            }
            if (is_array($v)) {
                $out[$k] = '[' . count($v) . ' 项]';
            } elseif ($v instanceof \Illuminate\Http\UploadedFile) {
                $out[$k] = $v->getClientOriginalName() . '（' . round($v->getSize() / 1024, 1) . ' KB）';
            } elseif (is_string($v) && mb_strlen($v) > 120) {
                $out[$k] = mb_substr($v, 0, 120) . '…';
            } else {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
