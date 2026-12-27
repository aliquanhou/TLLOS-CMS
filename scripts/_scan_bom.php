<?php
// 扫描项目中"<?php 之前有多余字节"的 PHP 文件
$roots = ['/var/www/mall/backend/app', '/var/www/mall/backend/bootstrap', '/var/www/mall/backend/config',
          '/var/www/mall/backend/routes', '/var/www/mall/backend/public', '/var/www/mall/backend/database'];
foreach ($roots as $root) {
    if (!is_dir($root)) continue;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!preg_match('/\.php$/', $f->getFilename())) continue;
        $h = file_get_contents($f->getPathname(), false, null, 0, 16);
        if (substr($h, 0, 5) !== '<?php') {
            echo "BAD-START  " . $f->getPathname() . "  => " . bin2hex(substr($h, 0, 8)) . "\n";
        }
    }
}
echo "scan done\n";
