<?php

namespace App\Console\Commands;

use App\Modules\Admin\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 安装向导（2026-12-27）
 *
 * 目标：一条命令把空库变成能进后台的站点，不需要手工点数据库。
 *
 *   php artisan tllos:install
 *   php artisan tllos:install --admin=root --password=*** --site-name="某某站点"
 *
 * 做五件事：
 *   1. 环境自检（PHP 版本、扩展、目录可写、数据库连通）
 *   2. 数据库结构：空库先吃结构基线 database/schema/base.sql，再跑 migrations 补增量；
 *      已有数据的库跳过基线，只跑迁移（不删、不覆盖任何已有表）
 *   3. 建管理员（admins 表为空才建，已存在就跳过，不覆盖密码）
 *   4. 同步后台菜单
 *   5. 写基础站点配置（只补空缺，不覆盖已配过的值）
 *
 * 命令是幂等的，可以重复跑。
 * 不做的事：不建库（要在 .env 里先配好）、不删任何已有数据、不装示例内容。
 */
class InstallCommand extends Command
{
    protected $signature = 'tllos:install
        {--admin=admin : 管理员用户名}
        {--password= : 管理员密码（不填则随机生成并打印一次）}
        {--site-name= : 站点名称，默认「TLLOS 站点」}
        {--skip-migrate : 跳过数据库迁移}
        {--force : 跳过交互确认}';

    protected $description = '一条命令完成安装：环境自检 → 迁移 → 建管理员 → 同步菜单与基础配置';

    public function handle(): int
    {
        $this->info('');
        $this->info('  TLLOS 安装向导');
        $this->info('  ────────────────────────────────');

        // ---------- 1. 环境自检 ----------
        $this->line('  [1/5] 环境自检');

        $fails = [];

        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            $fails[] = 'PHP 版本 ' . PHP_VERSION . '，需要 8.2 或更高';
        }
        foreach (['pdo_mysql', 'mbstring', 'openssl', 'json', 'gd'] as $ext) {
            if (!extension_loaded($ext)) {
                $fails[] = "缺少 PHP 扩展 {$ext}";
            }
        }
        foreach ([storage_path(), base_path('bootstrap/cache')] as $dir) {
            if (!is_dir($dir) || !is_writable($dir)) {
                $fails[] = "目录不可写：{$dir}";
            }
        }

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $fails[] = '数据库连不上：' . $e->getMessage();
        }

        if ($fails !== []) {
            foreach ($fails as $f) {
                $this->error('    ✗ ' . $f);
            }
            $this->newLine();
            $this->error('环境检查未通过，安装中止。修好后再跑一次。');

            return self::FAILURE;
        }
        $this->line('    ✓ PHP ' . PHP_VERSION . '，扩展齐全，目录可写，数据库连通');

        if (!$this->option('force') && !$this->confirm('确认在这个库上安装？已有数据不会被删除。', true)) {
            $this->warn('已取消。');

            return self::SUCCESS;
        }

        // ---------- 2. 数据库结构 ----------
        $this->line('  [2/5] 数据库结构');

        // 这套系统的表结构一部分来自历史演进（生产库有 170 张表，migrations 只覆盖 63 张），
        // 所以空库必须先吃一份结构基线，再跑 migrations 补后面的增量。
        // 基线文件：database/schema/base.sql（2026-12-27 从生产库导出的结构 + 迁移记录）
        $baseSql = base_path('database/schema/base.sql');
        $isEmpty = !Schema::hasTable('posts') && !Schema::hasTable('products');

        if ($isEmpty && file_exists($baseSql)) {
            $this->line('    · 空库：导入结构基线 database/schema/base.sql');
            $this->importSqlFile($baseSql);
            $this->line('    ✓ 基线导入完成，表数：' . $this->tableCount());
        } elseif (!$isEmpty) {
            $this->line('    · 库里已有数据，跳过基线导入（不会覆盖任何已有表）');
        }

        if ($this->option('skip-migrate')) {
            $this->line('    · 已按参数跳过 migrations');
        } else {
            $this->call('migrate', ['--force' => true]);
        }

        // ---------- 3. 管理员 ----------
        $this->line('  [3/5] 管理员账号');
        $this->ensureDefaultRoles();
        $adminCount = Schema::hasTable('admins') ? Admin::count() : 0;

        if ($adminCount > 0) {
            $this->line("    · 已有 {$adminCount} 个管理员，跳过创建（不会改任何人的密码）");
            $this->line('      重置密码：php artisan tllos:passwd <用户名>');
        } else {
            $username = (string) $this->option('admin') ?: 'admin';
            $password = (string) $this->option('password') ?: $this->randomPassword();

            Admin::create([
                'username' => $username,
                'password' => Hash::make($password),
                'nickname' => '超级管理员',
                'role_id' => $this->defaultRoleId(),
                'status' => 1,
            ]);

            $this->line("    ✓ 已创建管理员：{$username}");
            $this->line("      初始密码：{$password}");
            $this->warn('      这行密码只显示这一次，请立刻记录，登录后自行修改。');
        }

        // 早期安装器只建管理员不建角色，role_id 落成 0，进后台全部 403「角色不存在」。
        // 这里把挂在无效角色上的管理员统一改绑超级管理员，幂等，不动正常账号。
        $superId = $this->defaultRoleId();
        if ($superId > 0 && Schema::hasTable('admins')) {
            $validIds = DB::table('admin_roles')->pluck('id')->all();
            $fixed = DB::table('admins')
                ->where(function ($q) use ($validIds) {
                    $q->where('role_id', 0)
                        ->orWhereNull('role_id');
                    if ($validIds !== []) {
                        $q->orWhereNotIn('role_id', $validIds);
                    }
                })
                ->update(['role_id' => $superId]);
            if ($fixed > 0) {
                $this->line("    ✓ 修正 {$fixed} 个管理员的角色归属 → 超级管理员");
            }
        }

        // ---------- 4. 菜单 ----------
        $this->line('  [4/5] 后台菜单');
        try {
            $this->call('menu:sync-platform');
        } catch (Throwable $e) {
            $this->warn('    · 菜单同步失败：' . $e->getMessage() . '（不影响登录，可稍后重跑 menu:sync-platform）');
        }

        // ---------- 5. 基础配置 ----------
        $this->line('  [5/5] 基础配置');
        $siteName = (string) $this->option('site-name') ?: 'TLLOS 站点';

        // 只补空缺，不覆盖已配过的值（重复安装不能把站名改回去）
        if (!setting('site_name')) {
            setting(['site_name' => $siteName]);
            $this->line("    ✓ 站点名称：{$siteName}");
        } else {
            $this->line('    · 站点名称已存在，保持不动：' . setting('site_name'));
        }

        $this->newLine();
        $this->info('  安装完成。接下来：');
        $this->line('    1. 媒体软链：php artisan storage:link');
        $this->line('    2. 建前端：cd admin && npm i && npm run build    （后台）');
        $this->line('    3. 建前端：cd pc    && npm i && npm run build    （商城，产物进 backend/public/shop）');
        $this->line('    4. 配 nginx：location / 交给 Laravel，/shop/assets/ 静态直出');
        $this->line('    5. 打开 /admin/ 用上面的账号登录');
        $this->line('    6. 自检：php artisan core:audit && php artisan patterns:sync --check');
        $this->newLine();

        return self::SUCCESS;
    }

    protected function randomPassword(): string
    {
        // 去掉容易看错的 0O1lI，口令要好抄
        $pool = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 12; $i++) {
            $out .= $pool[random_int(0, strlen($pool) - 1)];
        }

        return $out;
    }

    /**
     * 执行一个 .sql 文件。
     *
     * 优先整文件交给 PDO::exec（mysqldump 产物里带 /*!40101 ... *\/ 这类条件注释，
     * 自己切分容易切坏）。整文件执行失败时，退化成按 ";"+换行切分逐条跑，
     * 并把失败语句记下来，让用户能看到到底是哪一句不兼容。
     */
    protected function importSqlFile(string $path): void
    {
        $sql = (string) file_get_contents($path);

        try {
            DB::unprepared($sql);

            return;
        } catch (Throwable $e) {
            $this->warn('    · 整文件执行失败，改为逐条导入：' . $e->getMessage());
        }

        $statements = [];
        foreach (preg_split('/;\s*\n/', $sql) as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '' || str_starts_with($chunk, '--')) {
                continue;
            }
            $statements[] = $chunk;
        }

        $failed = 0;
        foreach ($statements as $stmt) {
            try {
                DB::unprepared($stmt);
            } catch (Throwable $e) {
                $failed++;
                if ($failed <= 3) {
                    $this->warn('    · 跳过一条语句：' . mb_substr($stmt, 0, 80) . ' …（' . $e->getMessage() . '）');
                }
            }
        }

        if ($failed > 0) {
            $this->warn("    · 共 {$failed} 条语句未执行成功，请检查数据库版本差异");
        }
    }

    protected function tableCount(): int
    {
        try {
            return (int) DB::table('information_schema.tables')
                ->where('table_schema', DB::getDatabaseName())
                ->count();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * 保证有基础角色。
     *
     * 权限中间件先查 role_id = 1 放行超管，再按 admin_roles.permissions 判定，
     * 角色表为空时所有后台接口一律 403。所以安装必须自带角色，用固定 id 插入。
     * 幂等：id = 1 已存在就整体跳过，绝不覆盖运营改过的权限。
     */
    protected function ensureDefaultRoles(): void
    {
        if (!Schema::hasTable('admin_roles')) {
            return;
        }
        if (DB::table('admin_roles')->where('id', 1)->exists()) {
            return;
        }

        $roles = [
            1 => ['超级管理员', '拥有全部权限', [
                'dashboard.view', 'product.manage', 'order.manage', 'after_sales.manage', 'decorate.manage',
                'finance.manage', 'user.manage', 'permission.manage', 'system.manage', 'distribute.manage',
                'marketing.manage', 'application.manage', 'merchant.manage', 'channel.manage',
                'organization.manage', 'developer.manage', 'logistics.manage', 'content.manage', 'invoice.manage',
            ]],
            2 => ['运营专员', '负责商品、订单、装修、营销运营', [
                'dashboard.view', 'product.manage', 'order.manage', 'decorate.manage',
                'marketing.manage', 'logistics.manage',
            ]],
            3 => ['客服专员', '负责售后、用户咨询', [
                'dashboard.view', 'after_sales.manage', 'order.manage',
            ]],
        ];

        $caps = [
            1 => ['read', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'edit_pages',
                'publish_pages', 'manage_categories', 'manage_media', 'manage_options', 'manage_users', 'upload_files'],
            2 => ['read', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'edit_pages',
                'publish_pages', 'manage_categories', 'manage_media', 'upload_files'],
            3 => ['read', 'edit_posts'],
        ];

        foreach ($roles as $id => [$roleName, $desc, $perms]) {
            DB::table('admin_roles')->insert([
                'id'          => $id,
                'name'        => $roleName,
                'description' => $desc,
                'permissions' => json_encode($perms, JSON_UNESCAPED_UNICODE),
                'status'      => 1,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);

            if (Schema::hasTable('admin_role_caps')) {
                $rows = [];
                foreach ($caps[$id] as $cap) {
                    $rows[] = ['role_id' => $id, 'cap' => $cap, 'created_at' => now()];
                }
                if ($rows !== []) {
                    DB::table('admin_role_caps')->insert($rows);
                }
            }
        }

        $this->line('    ✓ 已建基础角色：超级管理员 / 运营专员 / 客服专员');
    }

    /** 超级管理员角色号：按名称取，取不到退回最小 id */
    protected function defaultRoleId(): int
    {
        if (!Schema::hasTable('admin_roles')) {
            return 0;
        }

        $id = DB::table('admin_roles')->where('name', '超级管理员')->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) (DB::table('admin_roles')->orderBy('id')->value('id') ?? 0);
    }
}
