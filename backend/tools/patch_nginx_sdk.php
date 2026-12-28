<?php
/**
 * patch_nginx_sdk.php —— 让 /api/sdk/ 下的源码按纯文本直出，不被 PHP-FPM 执行。
 *
 * 背景：租户站有 `location ~ \.php($|/)` 兜底，把 /api/sdk/tllos-api.php 当脚本跑了，
 * 结果是 200 但 0 字节——开发者下载 SDK 会拿到空文件。
 *
 * 幂等：配置里已有 "/api/sdk/" 就跳过。
 */

$f = '/etc/nginx/sites-available/tenant-shop.conf';
$s = file_get_contents($f);
if ($s === false) {
    fwrite(STDERR, "读不到 $f\n");
    exit(1);
}
if (str_contains($s, '/api/sdk/')) {
    echo "已存在 /api/sdk/ 直出配置，跳过\n";
    exit(0);
}

$anchor = "    # API请求 - 交给PHP-FPM处理（Laravel后端）\n    location /api/ {";
if (substr_count($s, $anchor) !== 1) {
    fwrite(STDERR, "锚点未唯一命中，放弃\n");
    exit(1);
}

$block = <<<'NGX'
    # API SDK 是给外部开发者下载的源码包：绝不能被 PHP-FPM 执行（否则 .php 被跑成空响应）。
    # ^~ 优先于 \.php 正则，这里按纯文本直出；js 单独给正确 MIME，便于 <script src> 直接引用。
    location = /api/sdk/tllos-api.js {
        default_type application/javascript;
        charset utf-8;
        try_files $uri =404;
        add_header Cache-Control "public, max-age=300" always;
        add_header X-Content-Type-Options "nosniff" always;
    }
    location ^~ /api/sdk/ {
        default_type text/plain;
        charset utf-8;
        try_files $uri =404;
        add_header Cache-Control "public, max-age=300" always;
        add_header X-Content-Type-Options "nosniff" always;
    }

NGX;

$s = str_replace($anchor, $block . $anchor, $s);
file_put_contents($f, $s);
echo "已插入 /api/sdk/ 直出配置\n";
