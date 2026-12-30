<?php

namespace App\Core\Install;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 安装状态守卫（V-01）
 *
 * 安装向导是「一次性的、有写权限的、无需登录的」入口——这种东西绝不能在生产上敞着。
 * 所以它要同时满足两个条件才露出来：
 *   1) 环境变量 TLLOS_ALLOW_INSTALL=1（部署时手动开）
 *   2) storage/app/install.lock 不存在（没被标记为已安装）
 * 任何一条不满足就 404，一个字节都不吐。
 */
class InstallGuard
{
    public function allowed(): bool
    {
        if ((string) env('TLLOS_ALLOW_INSTALL', '0') !== '1') {
            return false;
        }

        return !$this->locked();
    }

    public function locked(): bool
    {
        return is_file($this->lockPath());
    }

    public function lockPath(): string
    {
        return storage_path('app/install.lock');
    }

    public function writeLock(): void
    {
        @file_put_contents($this->lockPath(), json_encode([
            'installed_at' => date('c'),
            'version'      => @file_get_contents(base_path('version.json')) ?: null,
        ], JSON_UNESCAPED_UNICODE));
    }

    /** 数据库是否已经装过（有 posts 表且有 API Key 配置）——用来判断「能不能直接装」 */
    public function databaseReady(): bool
    {
        try {
            return Schema::hasTable('posts') || Schema::hasTable('admins');
        } catch (Throwable $e) {
            return false;
        }
    }

    /** 用给定参数试连数据库，返回 [ok, message] */
    public function testConnection(array $cfg): array
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $cfg['host'],
            (int) $cfg['port'],
            $cfg['database']
        );

        try {
            $pdo = new \PDO($dsn, $cfg['username'], $cfg['password'], [
                \PDO::ATTR_TIMEOUT => 5,
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->query('select 1');

            return [true, '连接成功'];
        } catch (Throwable $e) {
            // 库不存在时提示得具体一点，别让人对着 "Access denied" 猜
            $msg = $e->getMessage();
            if (str_contains($msg, 'Unknown database')) {
                return [false, '数据库不存在，请先在 MySQL 里建库（字符集 utf8mb4）'];
            }
            if (str_contains($msg, 'Access denied')) {
                return [false, '账号或密码不对，或该账号没有这个库的权限'];
            }

            return [false, '连接失败：' . $msg];
        }
    }

    /** 执行安装：写 .env → migrate → 建管理员 → 落锁 */
    public function run(array $cfg): array
    {
        $steps = [];

        // 1) 先验证连接，连不上就别动 .env
        [$ok, $msg] = $this->testConnection($cfg);
        if (!$ok) {
            return ['ok' => false, 'message' => $msg, 'steps' => ['test' => false]];
        }
        $steps['test'] = true;

        // 2) 写 .env
        try {
            $this->writeEnv($cfg);
            $steps['env'] = true;
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '写 .env 失败：' . $e->getMessage(), 'steps' => $steps];
        }

        // 3) 迁移
        try {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            $steps['migrate'] = trim(\Illuminate\Support\Facades\Artisan::output());
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '迁移失败：' . $e->getMessage(), 'steps' => $steps];
        }

        // 4) 管理员
        try {
            $this->createAdmin($cfg['admin_user'], $cfg['admin_pass']);
            $steps['admin'] = true;
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => '创建管理员失败：' . $e->getMessage(), 'steps' => $steps];
        }

        // 5) 落锁
        $this->writeLock();
        $steps['lock'] = true;

        return ['ok' => true, 'message' => '安装完成，请用刚设置的管理员账号登录 /admin/', 'steps' => $steps];
    }

    protected function writeEnv(array $cfg): void
    {
        $path = base_path('.env');
        $content = is_file($path) ? (string) file_get_contents($path) : (string) file_get_contents(base_path('.env.example'));

        $replace = [
            'APP_NAME'      => '"' . str_replace('"', '', $cfg['site_name'] ?: 'TLLOS') . '"',
            'APP_ENV'       => 'production',
            'APP_DEBUG'     => 'false',
            'APP_URL'       => $cfg['app_url'] ?: 'http://localhost',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST'       => $cfg['host'],
            'DB_PORT'       => (string) $cfg['port'],
            'DB_DATABASE'   => $cfg['database'],
            'DB_USERNAME'   => $cfg['username'],
            'DB_PASSWORD'   => '"' . str_replace('"', '', $cfg['password']) . '"',
        ];

        if (!preg_match('/^APP_KEY=.+$/m', $content)) {
            $replace['APP_KEY'] = 'base64:' . base64_encode(random_bytes(32));
        }

        foreach ($replace as $key => $value) {
            $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';
            if (preg_match($pattern, $content)) {
                $content = preg_replace($pattern, $key . '=' . $value, $content, 1);
            } else {
                $content .= PHP_EOL . $key . '=' . $value;
            }
        }

        if (file_put_contents($path, $content) === false) {
            throw new \RuntimeException('无法写入 ' . $path);
        }
    }

    protected function createAdmin(string $username, string $password): void
    {
        if (!Schema::hasTable('admins')) {
            throw new \RuntimeException('admins 表不存在，迁移可能没跑全');
        }

        $exists = DB::table('admins')->where('username', $username)->exists();
        if ($exists) {
            DB::table('admins')->where('username', $username)->update([
                'password'   => password_hash($password, PASSWORD_DEFAULT),
                'status'     => 1,
                'updated_at' => now(),
            ]);

            return;
        }

        DB::table('admins')->insert([
            'username'   => $username,
            'password'   => password_hash($password, PASSWORD_DEFAULT),
            'nickname'   => $username,
            'role_id'    => 1,
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
