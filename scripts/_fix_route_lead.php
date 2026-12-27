<?php
$p = '/var/www/mall/backend/routes/api/v1.php';
$c = file_get_contents($p);
$orig = strlen($c);
$head = bin2hex(substr($c, 0, 6));
// 去掉文件最前面的空白（换行/空格/BOM），确保以 <?php 开头
$c = preg_replace('/^[\s\xEF\xBB\xBF]+<\?php/', '<?php', $c, 1);
file_put_contents($p, $c);
echo "修复前首字节: $head\n";
echo "长度: $orig -> " . strlen($c) . "\n";
echo "修复后首字节: " . bin2hex(substr($c, 0, 6)) . "\n";
