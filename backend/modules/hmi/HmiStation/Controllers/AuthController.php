<?php

namespace App\Modules\HmiStation\Controllers;

use App\Modules\Admin\Models\Admin;
use App\Modules\HmiStation\Http\Middleware\HmiAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * 值守台登录。
 *
 * 复用的是 CMS 的 admins 表：同一个管理员账号密码，登进后台就能登进值守台。
 * 但 session 键独立（hmi_admin），不碰 Auth::guard('web') ——
 * 前台会员的登录态和后台管理员的登录态必须是两回事。
 */
class AuthController
{
    public function show(Request $request)
    {
        if ($request->session()->has(HmiAuth::SESSION_KEY)) {
            return redirect('/hmi');
        }

        $next = (string) $request->query('next', '/hmi');

        return response()
            ->view('hmi::login', ['next' => str_starts_with($next, '/hmi') ? $next : '/hmi'])
            ->header('Cache-Control', 'no-store');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        $admin = Admin::query()->where('username', $data['username'])->first();

        if (!$admin || !Hash::check($data['password'], (string) $admin->password)) {
            return back()->withErrors(['username' => '账号或密码不对'])->withInput();
        }

        if ((int) $admin->status !== 1) {
            return back()->withErrors(['username' => '这个账号已停用'])->withInput();
        }

        $request->session()->regenerate();
        $request->session()->put(HmiAuth::SESSION_KEY, [
            'id' => (int) $admin->id,
            'username' => (string) $admin->username,
            'nickname' => (string) ($admin->nickname ?? ''),
            // 角色要带进来，否则处置权限判断（W4-3）拿不到人属于哪个角色
            'role_id' => (int) $admin->role_id,
            'status' => 1,
            'at' => time(),
        ]);

        $next = (string) $request->input('next', '/hmi');

        return redirect(str_starts_with($next, '/hmi') ? $next : '/hmi');
    }

    public function logout(Request $request)
    {
        $request->session()->forget(HmiAuth::SESSION_KEY);
        $request->session()->regenerateToken();

        return redirect('/hmi/login');
    }
}
