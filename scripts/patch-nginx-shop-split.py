import re, io

path = '/etc/nginx/sites-enabled/shop.tllos.com'
src = open(path, encoding='utf-8').read()

# 1) 根路径：站点主体交给内容系统（Laravel 渲染），静态文件仍由 nginx 直出。
old_root = """    # 根目录 - PC端前端（支持Vue Router history模式）
    location / {
        try_files $uri $uri/ /index.html;
    }"""
new_root = """    # 根路径 - 站点主体是内容系统（Laravel 渲染首页/文章/页面），静态文件仍由 nginx 直出
    location / {
        try_files $uri @laravel;
    }

    # 商城频道 - 商城是可整包停用的模块，页面请求统一交给 Laravel 的入口门判断开没开；
    # 静态资源（/shop/assets/*）直出，不进 PHP。
    location ^~ /shop/assets/ {
        try_files $uri =404;
        expires 7d;
        access_log off;
    }
    location = /shop {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param REQUEST_URI $request_uri;
        fastcgi_pass 127.0.0.1:9000;
    }
    location ^~ /shop/ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param REQUEST_URI $request_uri;
        fastcgi_pass 127.0.0.1:9000;
    }"""

if old_root not in src:
    raise SystemExit('root location block not found')

src = src.replace(old_root, new_root, 1)
open(path, 'w', encoding='utf-8').write(src)
print('nginx config patched')
