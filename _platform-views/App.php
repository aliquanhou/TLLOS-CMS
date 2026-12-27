<?php

namespace Tllos;

/**
 * 应用引导：配置、会话、视图、通用辅助。
 */
class App
{
    public static array $config = [];
    private static ?array $user = null;

    public static function boot(string $basePath): void
    {
        $cfgFile = $basePath . '/config.php';
        if (!is_file($cfgFile)) {
            http_response_code(500);
            exit(I18n::t('缺少 config.php，请复制 config.example.php 并按实际填写。'));
        }
        self::$config = require $cfgFile;

        date_default_timezone_set(self::$config['app']['timezone'] ?? 'Asia/Shanghai');

        if (session_status() !== PHP_SESSION_ACTIVE) {
            $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_name('TLLOSSAAS');
            session_start();
        }

        // 语言切换：?lang=en|zh → 记住一年，然后回到原地址（去掉 lang 参数）
        $__lang = $_GET['lang'] ?? '';
        if (is_string($__lang) && in_array($__lang, ['zh', 'en'], true)) {
            setcookie('tllos_platform_lang', $__lang, [
                'expires' => time() + 31536000,
                'path' => '/',
                'samesite' => 'Lax',
            ]);
            $__uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            $__uri = preg_replace('/[?&]lang=[^&]*/', '', $__uri);
            $__uri = preg_replace('/[?&]+$/', '', $__uri);
            if ($__uri === '' || $__uri === '?') {
                $__uri = '/';
            }
            header('Location: ' . $__uri, true, 302);
            exit;
        }

        Db::boot(self::$config['db']);
    }

    public static function cfg(string $key, $default = null)
    {
        $parts = explode('.', $key);
        $v = self::$config;
        foreach ($parts as $p) {
            if (!is_array($v) || !array_key_exists($p, $v)) {
                return $default;
            }
            $v = $v[$p];
        }
        return $v;
    }

    // ---------- 视图 ----------

    public static function view(string $tpl, array $data = []): void
    {
        $base = dirname(__DIR__);
        extract($data, EXTR_SKIP);
        $__tpl = $base . '/views/' . $tpl . '.php';
        if (!is_file($__tpl)) {
            http_response_code(500);
            exit('视图不存在：' . htmlspecialchars($tpl));
        }
        ob_start();
        require $__tpl;
        $content = ob_get_clean();
        ob_start();
        require $base . '/views/layout.php';
        echo I18n::render(ob_get_clean());
    }

    // ---------- 请求 ----------

    public static function post(string $key, $default = '')
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    public static function query(string $key, $default = '')
    {
        $v = $_GET[$key] ?? $default;
        return is_string($v) ? trim($v) : $v;
    }

    public static function redirect(string $to, int $code = 302): void
    {
        header('Location: ' . $to, true, $code);
        exit;
    }

    public static function back(string $fallback = '/'): void
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? $fallback;
        self::redirect($ref);
    }

    // ---------- Flash ----------

    public static function flash(string $type, string $msg): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'msg' => $msg];
    }

    public static function takeFlash(): array
    {
        $f = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $f;
    }

    // ---------- CSRF ----------

    public static function csrf(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function csrfField(): string
    {
        return '<input type="hidden" name="_token" value="' . e(self::csrf()) . '">';
    }

    public static function checkCsrf(): void
    {
        $t = $_POST['_token'] ?? '';
        if (!is_string($t) || !hash_equals($_SESSION['_csrf'] ?? '', $t)) {
            http_response_code(419);
            exit('页面已过期，请返回重新提交。');
        }
    }

    // ---------- 当前用户 ----------

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user ?: null;
        }
        $uid = (int) ($_SESSION['uid'] ?? 0);
        if (!$uid) {
            self::$user = [];
            return null;
        }
        self::$user = Db::one('SELECT * FROM platform_users WHERE id = ? AND status = "active"', [$uid]) ?: [];
        return self::$user ?: null;
    }

    public static function requireLogin(): array
    {
        $u = self::user();
        if (!$u) {
            self::redirect('/login?next=' . urlencode($_SERVER['REQUEST_URI'] ?? '/'));
        }
        return $u;
    }

    // ---------- 对称加密（用于保存租户初始密码） ----------

    private static function encKey(): string
    {
        return hash('sha256', (string) self::cfg('app.secret'), true);
    }

    public static function enc(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::encKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ct === false) {
            throw new \RuntimeException('加密失败');
        }
        return base64_encode($iv . $tag . $ct);
    }

    public static function dec(string $blob): string
    {
        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) < 28) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ct = substr($raw, 28);
        $plain = openssl_decrypt($ct, 'aes-256-gcm', self::encKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }

    // ---------- 审计 ----------

    public static function audit(string $action, ?int $tenantId = null, ?array $payload = null): void
    {
        Db::run(
            'INSERT INTO audit_logs (tenant_id, actor_id, action, payload, ip, created_at) VALUES (?,?,?,?,?,NOW())',
            [$tenantId, self::user()['id'] ?? null, $action, $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null, $_SERVER['REMOTE_ADDR'] ?? null]
        );
    }
}
