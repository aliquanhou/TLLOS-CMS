<?php
$f = '/var/www/tllos/_saas/core/modules/mall/Product/Controllers/ProductController.php';
$s = file_get_contents($f);
$old = "        if (\$request->keyword) \$query->where('name', 'like', \"%{\$request->keyword}%\");";
$new = "        if (\$request->keyword) {\n            \$kw = \$request->keyword;\n            \$query->where(function (\$q) use (\$kw) {\n                \$q->where('name', 'like', \"%{\$kw}%\")->orWhere('name_en', 'like', \"%{\$kw}%\");\n            });\n        }";
if (str_contains($s, 'orWhere(\'name_en\'')) { echo "已支持英文名搜索，跳过\n"; exit(0); }
if (substr_count($s, $old) !== 1) { fwrite(STDERR, "锚点命中 " . substr_count($s, $old) . " 次\n"); exit(1); }
file_put_contents($f, str_replace($old, $new, $s));
echo "列表搜索已同时匹配 name 与 name_en\n";
