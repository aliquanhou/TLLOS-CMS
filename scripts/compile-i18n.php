<?php
// 一次性：把 po/ 全量编译成 dist/{locale}/{domain}.json
$svc = app(\App\Modules\LanguagePack\Services\PackService::class);
$r = $svc->compileAll();
foreach ($r as $k => $v) {
    echo $k, ' => ', is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v, PHP_EOL;
}
