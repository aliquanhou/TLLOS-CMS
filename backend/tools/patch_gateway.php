<?php
/**
 * patch_gateway.php —— 给平台 API 接入统一网关路由 + 自描述清单条目。
 * 幂等：已存在 '/api/v1/gateway/' 就跳过。
 */
$f = '/var/www/tllos/_saas/platform/src/Api.php';
$s = file_get_contents($f);
if ($s === false) {
    fwrite(STDERR, "读不到 $f\n");
    exit(1);
}
if (str_contains($s, '/api/v1/gateway/')) {
    echo "已存在网关路由，跳过\n";
    exit(0);
}

// 1) 路由分支：插在 route() 最前面（公开路由之前也行，网关自己要求令牌）
$anchor = "    private static function route(string \$path, string \$method): void\n    {\n        // 公开\n";
if (substr_count($s, $anchor) !== 1) {
    fwrite(STDERR, "route() 锚点未唯一命中\n");
    exit(1);
}
$block = "    private static function route(string \$path, string \$method): void\n    {\n"
    . "        // 统一网关：平台令牌 + 一个域名即可驱动租户站，不必再单独领一套令牌\n"
    . "        if (str_starts_with(\$path, '/api/v1/gateway/')) {\n"
    . "            \$auth = self::requireAuth();\n"
    . "            self::enforceScope(\$auth, \$method, \$path);\n"
    . "            Gateway::dispatch(substr(\$path, strlen('/api/v1/gateway')), \$method);\n"
    . "            return;\n"
    . "        }\n\n"
    . "        // 公开\n";
$s = str_replace($anchor, $block, $s);

// 2) 自描述清单：插在 meta 条目之后
$metaLine = "            ['method' => 'GET', 'path' => '/api/v1/meta', 'auth' => false, 'desc' => '本接口自描述'],\n";
if (substr_count($s, $metaLine) !== 1) {
    fwrite(STDERR, "endpoints 锚点未唯一命中\n");
    exit(1);
}
$gwLines = $metaLine
    . "            ['method' => 'ANY', 'path' => '/api/v1/gateway/shop/{path}', 'auth' => true, 'desc' => '统一网关：用平台令牌转发到租户站 /api/v1/*（原始响应透传，含文件下载）'],\n";
$s = str_replace($metaLine, $gwLines, $s);

file_put_contents($f, $s);
echo "已接入统一网关路由与自描述条目\n";
