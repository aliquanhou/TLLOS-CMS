<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class DownloadController extends Controller
{
    public function apk()
    {
        return response()->file(public_path('tllos-cms-app.apk'), [
            'Content-Type' => 'application/vnd.android.package-archive',
            'Content-Disposition' => 'attachment; filename="tllos-cms-app.apk"',
        ]);
    }

    public function page()
    {
        return '<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TLLOS商城 - APP下载</title>
<style>
body { font-family: -apple-system, sans-serif; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; background: #f5f5f5; }
.card { background: white; padding: 40px; border-radius: 16px; text-align: center; box-shadow: 0 2px 12px rgba(0,0,0,0.1); max-width: 400px; }
.logo { width: 80px; height: 80px; background: #1677ff; border-radius: 16px; margin: 0 auto 20px; display: flex; align-items: center; justify-content: center; color: white; font-size: 20px; font-weight: bold; }
h1 { font-size: 24px; margin: 0 0 8px; }
p { color: #666; margin: 0 0 24px; }
a { display: inline-block; background: #1677ff; color: white; padding: 14px 40px; border-radius: 8px; text-decoration: none; font-size: 16px; }
</style>
</head>
<body>
<div class="card">
<div class="logo">TLLOS</div>
<h1>TLLOS商城</h1>
<p>Android客户端 v1.0</p>
<a href="/tllos-cms-app.apk">下载APK</a>
</div>
</body>
</html>';
    }
}
