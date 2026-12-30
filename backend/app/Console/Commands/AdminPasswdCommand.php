<?php

namespace App\Console\Commands;

use App\Modules\Admin\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * 重置管理员密码（2026-12-27）
 *
 *   php artisan tllos:passwd admin
 *   php artisan tllos:passwd admin --password=新密码
 *
 * 忘了后台密码、或者安装时漏记了随机密码，用这个救。
 */
class AdminPasswdCommand extends Command
{
    protected $signature = 'tllos:passwd {username : 管理员用户名} {--password= : 新密码（不填则随机生成并打印）}';

    protected $description = '重置后台管理员密码';

    public function handle(): int
    {
        $username = (string) $this->argument('username');
        $admin = Admin::where('username', $username)->first();

        if (!$admin) {
            $this->error("找不到管理员：{$username}");
            $this->line('现有管理员：' . (Admin::pluck('username')->implode('、') ?: '（无）'));

            return self::FAILURE;
        }

        $password = (string) $this->option('password') ?: $this->randomPassword();

        $admin->password = Hash::make($password);
        $admin->status = 1;
        $admin->save();

        $this->info("已重置 {$username} 的密码：{$password}");
        $this->warn('这行密码只显示这一次。');

        return self::SUCCESS;
    }

    protected function randomPassword(): string
    {
        $pool = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 12; $i++) {
            $out .= $pool[random_int(0, strlen($pool) - 1)];
        }

        return $out;
    }
}
