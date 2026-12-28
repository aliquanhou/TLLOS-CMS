<?php
/**
 * 花型源文件元数据补齐工具（运维用，幂等）
 *
 * 背景：CAD 侧 /api/v1/patterns/{id}/meta 与 /api/v1/patterns/{id}/preview.bmp
 * 只读 pattern_files 表。任何没写进这张表的商品，买家点「导入 CAD」都会失败。
 * 新上架已由 PatternPublisher::syncPatternFile() 自动写入；本脚本用于补齐历史漏写的商品。
 *
 * 用法（在服务器上执行）：
 *   php fix-pattern-files.php           预览：只打印将要写什么，不动库
 *   php fix-pattern-files.php --apply   真正写库
 *
 * 只处理：products.status 未删除 + download_file 非空 + pattern_files 无记录。
 */
$apply = in_array('--apply', $argv, true);

$envFile = '/var/www/tllos/_saas/tenants/shop/.env';
$env = [];
foreach (@file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
    [$k, $v] = explode('=', $line, 2);
    $env[trim($k)] = trim($v, " \t\"'");
}
$dbName = $env['DB_DATABASE'] ?? 'tenant_shop';
$dbUser = $env['DB_USERNAME'] ?? 'tllos';
$dbPass = $env['DB_PASSWORD'] ?? '';
$dbHost = $env['DB_HOST'] ?? '127.0.0.1';

$dir = '/var/www/tllos/_saas/tenants/shop/storage/app/private/patterns';

$db = new PDO("mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

/** 解析 8 位索引 BMP：返回宽高/色数/调色板，失败返回 null 或 ['error'=>说明] */
function parseBmp(string $path): ?array
{
    $d = @file_get_contents($path);
    if ($d === false || strlen($d) < 54 || substr($d, 0, 2) !== 'BM') return null;
    $offBits = unpack('V', substr($d, 10, 4))[1];
    $hs      = unpack('V', substr($d, 14, 4))[1];
    $w       = unpack('l', substr($d, 18, 4))[1];
    $hRaw    = unpack('l', substr($d, 22, 4))[1];
    $bpp     = unpack('v', substr($d, 28, 2))[1];
    $comp    = unpack('V', substr($d, 30, 4))[1];
    $clrUsed = unpack('V', substr($d, 46, 4))[1];
    if ($w <= 0 || $hRaw === 0) return null;
    if ($bpp !== 8 || $comp !== 0) {
        return ['error' => "bpp={$bpp} comp={$comp}，不是 8bit 无压缩索引图"];
    }
    $h = abs($hRaw);
    $palStart = 14 + $hs;
    $palN = $clrUsed ?: 256;
    $pal = [];
    for ($i = 0; $i < $palN; $i++) {
        $o = $palStart + $i * 4;
        if ($o + 3 >= strlen($d)) break;
        $pal[$i] = sprintf('#%02X%02X%02X', ord($d[$o + 2]), ord($d[$o + 1]), ord($d[$o]));
    }
    $stride = (int) (((($w * 8 + 31) >> 5)) * 4);
    $used = [];
    for ($y = 0; $y < min($h, 2000); $y++) {
        $off = $offBits + $y * $stride;
        if ($off + $w > strlen($d)) break;
        for ($x = 0; $x < $w; $x++) $used[ord($d[$off + $x])] = true;
    }
    ksort($used);
    $map = [];
    foreach (array_keys($used) as $idx) {
        if (isset($pal[$idx])) $map[(string) $idx] = $pal[$idx];
    }
    return [
        'width' => $w, 'height' => $h, 'bpp' => $bpp, 'compression' => $comp,
        'colors_used' => count($used), 'palette' => $map, 'bytes' => filesize($path),
    ];
}

$rows = $db->query(
    "SELECT p.id, p.name, p.download_file
       FROM products p
       LEFT JOIN pattern_files f ON f.product_id = p.id
      WHERE f.product_id IS NULL
        AND p.download_file IS NOT NULL AND p.download_file <> ''
        AND p.deleted_at IS NULL
      ORDER BY p.id"
)->fetchAll(PDO::FETCH_ASSOC);

echo "待补商品：" . count($rows) . " 个\n";

$ins = $db->prepare(
    "INSERT INTO pattern_files
       (product_id, file_name, width, height, bpp, compression, colors_used, palette_json,
        bytes, sha256, cad_ready, scanned_at)
     VALUES (?,?,?,?,?,?,?,?,?,?,1,NOW())
     ON DUPLICATE KEY UPDATE
       file_name=VALUES(file_name), width=VALUES(width), height=VALUES(height), bpp=VALUES(bpp),
       compression=VALUES(compression), colors_used=VALUES(colors_used),
       palette_json=VALUES(palette_json), bytes=VALUES(bytes), sha256=VALUES(sha256),
       cad_ready=VALUES(cad_ready), scanned_at=NOW()"
);

$ok = 0; $bad = 0;
foreach ($rows as $r) {
    $file = basename($r['download_file']);
    $path = $dir . '/' . $file;
    if (!is_file($path)) {
        echo "  [文件缺失] #{$r['id']} {$r['name']} -> {$file}\n"; $bad++; continue;
    }
    $info = parseBmp($path);
    if ($info === null) { echo "  [无法解析] #{$r['id']} {$r['name']}\n"; $bad++; continue; }
    if (isset($info['error'])) {
        echo "  [格式不支持] #{$r['id']} {$r['name']} {$info['error']}\n"; $bad++; continue;
    }
    printf("  [OK] #%d %s  %dx%d  %d色  %.1fKB\n",
        $r['id'], $r['name'], $info['width'], $info['height'], $info['colors_used'], $info['bytes'] / 1024);
    if ($apply) {
        $ins->execute([
            (int) $r['id'], $file, (int) $info['width'], (int) $info['height'], (int) $info['bpp'],
            (int) $info['compression'], (int) $info['colors_used'],
            json_encode($info['palette'], JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT),
            (int) $info['bytes'], hash_file('sha256', $path),
        ]);
    }
    $ok++;
}

echo "\n完成：可补 {$ok} 个，失败 {$bad} 个" . ($apply ? "（已写库）" : "（仅预览，加 --apply 生效）") . "\n";
