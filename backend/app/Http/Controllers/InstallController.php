<?php

namespace App\Http\Controllers;

use App\Core\Install\InstallGuard;
use Illuminate\Http\Request;

/**
 * Web 安装向导（V-01）
 *
 * 只在不满足「已安装」条件、并且部署方显式打开 TLLOS_ALLOW_INSTALL=1 时才可用。
 * 装完写 storage/app/install.lock，即使环境变量忘了关，向导也不会再出现。
 */
class InstallController extends Controller
{
    public function __construct(protected InstallGuard $guard)
    {
    }

    public function index()
    {
        abort_unless($this->guard->allowed(), 404);

        return response()
            ->view('install.wizard', [
                'installed' => false,
                'error'     => session('install_error'),
                'done'      => false,
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request)
    {
        abort_unless($this->guard->allowed(), 404);

        $cfg = [
            'host'       => trim((string) $request->input('db_host', '127.0.0.1')),
            'port'       => (int) $request->input('db_port', 3306),
            'database'   => trim((string) $request->input('db_database', '')),
            'username'   => trim((string) $request->input('db_username', '')),
            'password'   => (string) $request->input('db_password', ''),
            'site_name'  => trim((string) $request->input('site_name', 'TLLOS')),
            'app_url'    => rtrim(trim((string) $request->input('app_url', '')), '/'),
            'admin_user' => trim((string) $request->input('admin_user', '')),
            'admin_pass' => (string) $request->input('admin_pass', ''),
        ];

        if ($cfg['database'] === '' || $cfg['username'] === '') {
            return redirect('/install')->with('install_error', '数据库名与用户名必填');
        }
        if ($cfg['admin_user'] === '' || strlen($cfg['admin_pass']) < 6) {
            return redirect('/install')->with('install_error', '管理员账号必填，密码至少 6 位');
        }

        $result = $this->guard->run($cfg);

        if (!$result['ok']) {
            return redirect('/install')->with('install_error', $result['message']);
        }

        return response()
            ->view('install.wizard', [
                'installed' => true,
                'error'     => null,
                'done'      => true,
                'message'   => $result['message'],
                'adminUser' => $cfg['admin_user'],
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
