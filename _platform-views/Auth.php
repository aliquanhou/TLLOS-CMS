<?php

namespace Tllos;

class Auth
{
    /** 注册：返回 [ok, 错误信息] */
    public static function register(string $name, string $email, string $password): array
    {
        $name = trim($name);
        $email = strtolower(trim($email));

        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
            return [false, '昵称需要 2–40 个字'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [false, '邮箱格式不对'];
        }
        if (strlen($password) < 8) {
            return [false, '密码至少 8 位'];
        }
        if (Db::value('SELECT id FROM platform_users WHERE email = ?', [$email])) {
            return [false, '这个邮箱已经注册过了'];
        }

        // 用户名：取邮箱 @ 前缀，冲突则加序号
        $base = strtolower((string) strstr($email, '@', true));
        $base = preg_replace('/[^a-z0-9._-]/', '', $base) ?: 'user';
        $base = substr($base, 0, 30) ?: 'user';
        $username = $base;
        $n = 1;
        while (Db::value('SELECT id FROM platform_users WHERE username = ?', [$username])) {
            $username = $base . (++$n);
        }

        $id = Db::insert(
            'INSERT INTO platform_users (name, username, email, password) VALUES (?,?,?,?)',
            [$name, $username, $email, password_hash($password, PASSWORD_DEFAULT)]
        );

        self::loginSession($id);
        return [true, ''];
    }

    /** 登录：返回 [ok, 错误信息] */
    public static function attempt(string $account, string $password): array
    {
        $account = strtolower(trim($account));
        if ($account === '') {
            return [false, '请输入账号'];
        }

        $u = Db::one(
            'SELECT * FROM platform_users WHERE email = ? OR username = ? LIMIT 1',
            [$account, $account]
        );

        // 统一错误文案，不暴露账号是否存在
        if (!$u || !password_verify($password, $u['password'])) {
            usleep(300000);
            return [false, '账号或密码不对'];
        }
        if ($u['status'] !== 'active') {
            return [false, '账号已被停用'];
        }

        if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
            Db::run('UPDATE platform_users SET password = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }

        self::loginSession((int) $u['id']);
        Db::run('UPDATE platform_users SET last_login_at = NOW() WHERE id = ?', [$u['id']]);
        return [true, ''];
    }

    private static function loginSession(int $uid): void
    {
        session_regenerate_id(true);
        $_SESSION['uid'] = $uid;
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
}
