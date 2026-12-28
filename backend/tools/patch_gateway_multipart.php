<?php
$f = '/var/www/tllos/_saas/platform/src/Gateway.php';
$s = file_get_contents($f);
if (str_contains($s, 'isMultipart')) { echo "已支持 multipart，跳过\n"; exit(0); }

$edits = [];

$edits[] = [
"        \$body = (string) file_get_contents('php://input');",
"        // multipart 请求会被 PHP 解析并把 php://input 清空，必须用 \$_POST + \$_FILES 重新打包，
        // 否则上传的文件在网关这一层就丢了（上游只会报字段缺失）
        \$ctype = (string) (\$_SERVER['CONTENT_TYPE'] ?? '');
        \$isMultipart = stripos(\$ctype, 'multipart/form-data') === 0
            && strtoupper((string) (\$_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET';

        if (\$isMultipart) {
            \$body = \$_POST;
            foreach (\$_FILES as \$k => \$f) {
                if (is_array(\$f['name'])) {
                    foreach (\$f['name'] as \$i => \$nm) {
                        if ((int) (\$f['error'][\$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                            \$body[\$k . '[' . \$i . ']'] = new \\CURLFile(\$f['tmp_name'][\$i], \$f['type'][\$i] ?: 'application/octet-stream', (string) \$nm);
                        }
                    }
                } elseif ((int) (\$f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    \$body[\$k] = new \\CURLFile(\$f['tmp_name'], \$f['type'] ?: 'application/octet-stream', (string) \$f['name']);
                }
            }
        } else {
            \$body = (string) file_get_contents('php://input');
        }",
];

$edits[] = [
"        \$ctype = (string) (\$_SERVER['CONTENT_TYPE'] ?? '');
        if (\$body !== '') {
            \$headers[] = 'Content-Type: ' . (\$ctype !== '' ? \$ctype : 'application/json');
        }",
"        if (! \$isMultipart && is_string(\$body) && \$body !== '') {
            \$headers[] = 'Content-Type: ' . (\$ctype !== '' ? \$ctype : 'application/json');
        }",
];

$edits[] = [
"        if (\$body !== '') {
            curl_setopt(\$ch, CURLOPT_POSTFIELDS, \$body);
        }",
"        if ((is_string(\$body) && \$body !== '') || (is_array(\$body) && \$body !== [])) {
            curl_setopt(\$ch, CURLOPT_POSTFIELDS, \$body);
        }",
];

foreach ($edits as $i => [$old, $new]) {
    $n = substr_count($s, $old);
    if ($n !== 1) { fwrite(STDERR, "第 " . ($i + 1) . " 处锚点命中 {$n} 次，已中止\n"); exit(1); }
    $s = str_replace($old, $new, $s);
}
file_put_contents($f, $s);
echo "网关已支持 multipart 透传\n";
