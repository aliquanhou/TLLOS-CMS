<?php

namespace Tllos;

/**
 * 每个租户一个 nginx server 块。
 * 不用通配 vhost 的原因：租户要能独立配证书、独立限流、独立日志。
 */
class Nginx
{
    public static function confPath(string $slug): string
    {
        return App::cfg('nginx.available') . '/tenant-' . $slug . '.conf';
    }

    /** 只开 80：签证书之前用，只允许 ACME 校验通过，其余跳 https */
    public static function writeHttpOnly(string $slug, string $host): void
    {
        $conf = <<<CONF
# TLLOS 租户 {$slug}（签发证书前的临时配置）
server {
    listen 80;
    listen [::]:80;
    server_name {$host};

    location ^~ /.well-known/acme-challenge/ {
        root \$ACME_ROOT;
        default_type text/plain;
        try_files \$uri =404;
    }

    location / {
        return 301 https://\$host\$request_uri;
    }
}
CONF;
        self::write($slug, str_replace('$ACME_ROOT', App::cfg('nginx.acme_root'), $conf));
    }

    /** 80 + 443 完整配置 */
    public static function writeFull(string $slug, string $host, string $root): void
    {
        $acme = App::cfg('nginx.acme_root');
        $fpm  = App::cfg('nginx.php_fpm');
        $tenantRoot = dirname($root);
        $conf = <<<CONF
# TLLOS 租户 {$slug}  —— 由 SaaS 平台自动生成，请勿手改
server {
    listen 80;
    listen [::]:80;
    server_name {$host};

    # 暂停标记：存在即 503（可逆，不动任何代码）
    if (-f {$tenantRoot}/.suspended) {
        return 503 "This site is temporarily unavailable.\n";
    }

    location ^~ /.well-known/acme-challenge/ {
        root {$acme};
        default_type text/plain;
        try_files \$uri =404;
    }

    location / {
        return 301 https://\$host\$request_uri;
    }
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name {$host};

    ssl_certificate     /etc/letsencrypt/live/{$host}/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/{$host}/privkey.pem;
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;

    root {$root};
    index index.php index.html;

    # 暂停标记：存在即 503（可逆，不动任何代码）
    if (-f {$tenantRoot}/.suspended) {
        return 503 "This site is temporarily unavailable.\n";
    }

    server_tokens off;
    charset utf-8;
    client_max_body_size 64M;

    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_comp_level 5;
    gzip_types text/plain text/css application/json application/javascript
               application/xml image/svg+xml application/rss+xml font/woff2;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location = /index.php {
        add_header Cache-Control "no-store" always;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param PATH_INFO "";
        fastcgi_pass {$fpm};
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param PATH_INFO \$fastcgi_path_info;
        fastcgi_pass {$fpm};
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    # API SDK 是给外部开发者下载的源码包：绝不能被 PHP-FPM 执行（否则 .php 被跑成空响应）。
    # ^~ 优先于 \.php 正则；js 单独给正确 MIME，便于 <script src> 直接引用。
    location = /api/sdk/tllos-api.js {
        default_type application/javascript;
        charset utf-8;
        try_files \$uri =404;
        add_header Cache-Control "public, max-age=300" always;
        add_header X-Content-Type-Options "nosniff" always;
    }
    location ^~ /api/sdk/ {
        default_type text/plain;
        charset utf-8;
        try_files \$uri =404;
        add_header Cache-Control "public, max-age=300" always;
        add_header X-Content-Type-Options "nosniff" always;
    }

    access_log /var/log/nginx/{$slug}.access.log;
    error_log  /var/log/nginx/{$slug}.error.log;
}
CONF;
        self::write($slug, $conf);
    }

    private static function write(string $slug, string $conf): void
    {
        $path = self::confPath($slug);
        Files::put($path, $conf);

        $link = App::cfg('nginx.enabled') . '/tenant-' . $slug . '.conf';
        if (is_link($link) || is_file($link)) {
            @unlink($link);
        }
        symlink($path, $link);
    }

    // ================= 附加域名（一个域名一个独立 server 块，独立证书） =================

    public static function aliasConfPath(string $key): string
    {
        return App::cfg('nginx.available') . '/tenant-alias-' . $key . '.conf';
    }

    /** 附加域名：签证书前的 80-only 配置 */
    public static function writeAliasHttpOnly(string $key, string $host): void
    {
        $acme = App::cfg('nginx.acme_root');
        $conf = <<<CONF
# TLLOS 附加域名 {$host}（签发证书前临时配置）
server {
    listen 80;
    listen [::]:80;
    server_name {$host};

    location ^~ /.well-known/acme-challenge/ {
        root {$acme};
        default_type text/plain;
        try_files \$uri =404;
    }

    location / {
        return 301 https://\$host\$request_uri;
    }
}
CONF;
        self::writeAlias($key, $conf);
    }

    /** 附加域名：80 + 443 完整配置，指向租户同一份 public 根 */
    public static function writeAliasFull(string $key, string $host, string $root, string $logKey): void
    {
        $acme = App::cfg('nginx.acme_root');
        $fpm  = App::cfg('nginx.php_fpm');
        $tenantRoot = dirname($root);
        $conf = <<<CONF
# TLLOS 租户附加域名 {$host} —— 由 SaaS 平台自动生成，请勿手改
server {
    listen 80;
    listen [::]:80;
    server_name {$host};

    if (-f {$tenantRoot}/.suspended) {
        return 503 "This site is temporarily unavailable.\n";
    }

    location ^~ /.well-known/acme-challenge/ {
        root {$acme};
        default_type text/plain;
        try_files \$uri =404;
    }

    location / {
        return 301 https://\$host\$request_uri;
    }
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name {$host};

    ssl_certificate     /etc/letsencrypt/live/{$host}/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/{$host}/privkey.pem;
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;

    root {$root};
    index index.php index.html;

    if (-f {$tenantRoot}/.suspended) {
        return 503 "This site is temporarily unavailable.\n";
    }

    server_tokens off;
    charset utf-8;
    client_max_body_size 64M;

    gzip on;
    gzip_vary on;
    gzip_min_length 1024;
    gzip_comp_level 5;
    gzip_types text/plain text/css application/json application/javascript
               application/xml image/svg+xml application/rss+xml font/woff2;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location = /index.php {
        add_header Cache-Control "no-store" always;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param PATH_INFO "";
        fastcgi_pass {$fpm};
    }

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param PATH_INFO \$fastcgi_path_info;
        fastcgi_pass {$fpm};
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    access_log /var/log/nginx/{$logKey}.access.log;
    error_log  /var/log/nginx/{$logKey}.error.log;
}
CONF;
        self::writeAlias($key, $conf);
    }

    private static function writeAlias(string $key, string $conf): void
    {
        $path = self::aliasConfPath($key);
        Files::put($path, $conf);

        $link = App::cfg('nginx.enabled') . '/tenant-alias-' . $key . '.conf';
        if (is_link($link) || is_file($link)) {
            @unlink($link);
        }
        symlink($path, $link);
    }

    public static function removeAlias(string $key): void
    {
        $link = App::cfg('nginx.enabled') . '/tenant-alias-' . $key . '.conf';
        $path = self::aliasConfPath($key);
        if (is_link($link) || is_file($link)) {
            @unlink($link);
        }
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public static function remove(string $slug): void
    {
        $link = App::cfg('nginx.enabled') . '/tenant-' . $slug . '.conf';
        $path = self::confPath($slug);
        if (is_link($link) || is_file($link)) {
            @unlink($link);
        }
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** 语法检查通过才 reload，避免一个坏配置拖垮全站 */
    public static function reload(): void
    {
        [$code, $out] = Shell::run('nginx -t 2>&1');
        if ($code !== 0) {
            throw new \RuntimeException("nginx 配置检查失败：\n" . $out);
        }
        [$code2, $out2] = Shell::run('systemctl reload nginx 2>&1');
        if ($code2 !== 0) {
            throw new \RuntimeException("nginx reload 失败：\n" . $out2);
        }

        // systemctl reload 返回时 worker 还没换完，紧接着的请求会打到旧配置上
        // —— 新租户刚开通就访问会握手失败（表现为 curl 000 / 证书错误）。
        // 等 worker 完成切换再往下走，开通流程末尾的自检才不会误报。
        usleep(300000);
    }
}
