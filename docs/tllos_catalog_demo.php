<?php
/**
 * TLLOS 花型库接入示例（命令行可直接跑）
 *
 * 用途：拉全目录 -> 落 JSON -> 抽样下载可进 CAD 的 BMP 并校验
 * 运行：php tllos_catalog_demo.php            （全量，慢）
 *       php tllos_catalog_demo.php --quick    （只拉前 2 页，验证连通性）
 *
 * 依赖：PHP 7.4+ 且开启 curl
 */

$BASE = 'https://shop.tllos.com';
$QUICK = in_array('--quick', $argv, true);
$OUT_DIR = __DIR__ . '/tllos_out';
if (!is_dir($OUT_DIR)) {
    mkdir($OUT_DIR, 0775, true);
}

function httpGet(string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_USERAGENT      => 'TLLOS-Partner-Demo/1.0',
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);
    return [$code, $body, $err];
}

echo "=== 1. 拉取目录 ===\n";

$all = [];
$page = 1;
$pages = 1;
while ($page <= $pages) {
    $url = $BASE . '/api/v1/patterns/catalog?page=' . $page . '&per_page=100&sort=new';
    [$code, $body, $err] = httpGet($url);
    if ($code !== 200 || !$body) {
        fwrite(STDERR, "第 {$page} 页失败: HTTP {$code} {$err}\n");
        exit(1);
    }
    $json = json_decode($body, true);
    if (!is_array($json) || ($json['code'] ?? 0) !== 200) {
        fwrite(STDERR, "第 {$page} 页返回异常\n");
        exit(1);
    }
    $d = $json['data'];
    $pages = (int) $d['pages'];
    $total = (int) $d['total'];
    $all = array_merge($all, $d['list']);
    echo sprintf("  第 %d/%d 页，累计 %d / %d 件\n", $page, $pages, count($all), $total);
    if ($QUICK && $page >= 2) {
        break;
    }
    $page++;
    usleep(150000); // 限流 120 次/分，留余量
}

$jsonFile = $OUT_DIR . '/catalog.json';
file_put_contents($jsonFile, json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "  已存 -> {$jsonFile}\n";

echo "\n=== 2. 目录统计 ===\n";
$widths = array_column($all, 'width');
$colors = array_column($all, 'colors');
printf("  件数 %d，宽度 %d~%d，色数 %d~%d\n", count($all), min($widths), max($widths), min($colors), max($colors));

echo "\n=== 3. 抽样下载 BMP 并校验 ===\n";
$sample = array_slice($all, 0, 3);
foreach ($sample as $item) {
    $id = (int) $item['id'];
    $bmpFile = $OUT_DIR . '/preview_' . $id . '.bmp';
    [$code, $bin, $err] = httpGet($item['preview_bmp']);
    if ($code !== 200 || strlen($bin) < 100) {
        echo "  #{$id} 下载失败 HTTP {$code} {$err}\n";
        continue;
    }
    file_put_contents($bmpFile, $bin);

    // 解析 BMP 头
    $magic = substr($bin, 0, 2);
    $w = unpack('V', substr($bin, 18, 4))[1];
    $h = abs(unpack('l', substr($bin, 22, 4))[1]);
    $bpp = unpack('v', substr($bin, 28, 2))[1];
    $fileSize = unpack('V', substr($bin, 2, 4))[1];

    $ok = ($magic === 'BM')
        && ($w === $item['width'] + 14)   // 预览件 = 原宽 + 14
        && ($h === $item['height'])
        && ($bpp === 8)
        && ($fileSize === strlen($bin));

    printf(
        "  #%-5d %-28s 原图 %4dx%-4d -> 文件 %4dx%-4d %dbpp %7d B  %s\n",
        $id,
        mb_substr($item['name'], 0, 14),
        $item['width'],
        $item['height'],
        $w,
        $h,
        $bpp,
        strlen($bin),
        $ok ? 'OK' : 'MISMATCH'
    );
}

echo "\n=== 4. 单件元数据 ===\n";
$firstId = (int) $all[0]['id'];
[$code, $body, $err] = httpGet($BASE . '/api/v1/patterns/' . $firstId . '/meta');
$m = json_decode($body, true);
if ($code === 200 && isset($m['data'])) {
    $d = $m['data'];
    printf(
        "  #%d %s\n  尺寸 %dx%d 针，%d 色，%d 字节\n  调色板 %s\n  1 像素 = 1 针：%s\n",
        $d['product_id'],
        $d['name'],
        $d['width'],
        $d['height'],
        $d['colors_used'],
        $d['bytes'],
        json_encode($d['palette'], JSON_UNESCAPED_UNICODE),
        $d['unit']
    );
}

echo "\n完成。BMP 已保存在 {$OUT_DIR}，可直接拖进 CAD 预览。\n";
echo "注意：预览件宽度 = 原宽 + 14（右侧品牌条），作二次开发参考用，不是上机件。\n";
