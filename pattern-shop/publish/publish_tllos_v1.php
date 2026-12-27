<?php
/**
 * 商城首批原创提花花型上架：分类 + 封面渲染 + 商品入库 + 英文译文
 * 幂等：source='tllos-original' + source_url='tllos:Sxxx'，存在则更新
 * 运行：php8.2 /root/publish_tllos_v1.php
 */
$TENANT = '/var/www/tllos/_saas/tenants/shop';
$PRIV   = $TENANT . '/storage/app/private/patterns';
$PUB    = $TENANT . '/public/images/patterns/tllos-v1';
@mkdir($PUB, 0755, true);
@mkdir($PUB . '/wm', 0755, true);
@mkdir($PUB . '/tile', 0755, true);

$FONT  = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
$FONTB = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';

$pdo = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=tenant_shop;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$ITEMS = [
  ['code'=>'S001','file'=>'S001_octagram-field.bmp','slug'=>'s001-octagram-field','zh'=>'八芒星阵','en'=>'Octagram Field','family'=>'traditional','colors'=>6,
   'zh_sub'=>'八角星阵列 · 藏青金 · 四边连续','en_sub'=>'Eight-point star array on navy with gold accents · seamless',
   'zh_desc'=>'八角星阵列铺陈，深藏青底托金色星芒，四角菱花填地。经纬层次分明，适合西装、外套、家纺与箱包面料。',
   'en_desc'=>'A grid of eight-point stars on deep navy, gold starbursts at the core and diamond fills at the corners. Clear warp-and-weft layering for tailoring, outerwear, home textiles and bags.',
   'zh_mood'=>'传统纹样','en_mood'=>'Heritage ornament'],
  ['code'=>'S002','file'=>'S002_diamond-lattice.bmp','slug'=>'s002-diamond-lattice','zh'=>'菱格织','en'=>'Diamond Lattice','family'=>'traditional','colors'=>5,
   'zh_sub'=>'墨绿菱格 · 米黄描边 · 四边连续','en_sub'=>'Emerald diamond lattice with cream outlines · seamless',
   'zh_desc'=>'经典菱格组织，墨绿底配米黄描边，菱形内嵌双层细边。织造层次干净，适合裙装、衬衫、围巾与家纺。',
   'en_desc'=>'A classic diamond lattice on emerald ground with cream outlines and a double inner edge. Clean weave structure for dresses, shirts, scarves and home textiles.',
   'zh_mood'=>'传统纹样','en_mood'=>'Heritage ornament'],
  ['code'=>'S003','file'=>'S003_dot-wave.bmp','slug'=>'s003-dot-wave','zh'=>'水玉波纹','en'=>'Dot Wave','family'=>'nature','colors'=>4,
   'zh_sub'=>'波浪地纹 · 错位圆点 · 四边连续','en_sub'=>'Waved ground with offset dots · seamless',
   'zh_desc'=>'波状地纹起伏，圆点按行错位排列，大小点交替组成节奏。适合针织衫、童装、家居布艺。',
   'en_desc'=>'A waved ground with offset dot rows, alternating large and small dots for rhythm. Suited to knitwear, kidswear and home fabric.',
   'zh_mood'=>'自然肌理','en_mood'=>'Natural texture'],
  ['code'=>'S004','file'=>'S004_fine-twill.bmp','slug'=>'s004-fine-twill','zh'=>'细斜纹','en'=>'Fine Twill','family'=>'nature','colors'=>5,
   'zh_sub'=>'细密斜纹 · 驼色系 · 四边连续','en_sub'=>'Dense diagonal twill in camel tones · seamless',
   'zh_desc'=>'细密斜向纹路，驼色四阶过渡，横向暗线分段。素色肌理型底布，适合大衣、裤装与箱包。',
   'en_desc'=>'A dense diagonal twill with four camel tones and subtle horizontal breaks. A tonal ground for coats, trousers and bags.',
   'zh_mood'=>'自然肌理','en_mood'=>'Natural texture'],
  ['code'=>'S005','file'=>'S005_houndstooth.bmp','slug'=>'s005-houndstooth','zh'=>'千鸟格','en'=>'Houndstooth','family'=>'weave','colors'=>2,
   'zh_sub'=>'藏青米白 · 经典犬牙 · 四边连续','en_sub'=>'Navy and ivory houndstooth · seamless',
   'zh_desc'=>'经典千鸟（犬牙）组织，藏青与米白两色，锯齿边缘锐利。适合西装、大衣、裙装与配饰。',
   'en_desc'=>'The classic houndstooth weave in navy and ivory with crisp jagged edges. For suits, coats, skirts and accessories.',
   'zh_mood'=>'经典织纹','en_mood'=>'Classic weave'],
  ['code'=>'S006','file'=>'S006_violet-lattice.bmp','slug'=>'s006-violet-lattice','zh'=>'紫菱阵','en'=>'Violet Lattice','family'=>'weave','colors'=>4,
   'zh_sub'=>'深紫菱阵 · 亮纱描边 · 四边连续','en_sub'=>'Deep violet lattice with bright yarn edges · seamless',
   'zh_desc'=>'深紫底上排布小菱，边缘带亮纱高光，纵向以小点串联。适合运动面料、时装与箱包里布。',
   'en_desc'=>'Small diamonds on deep violet with bright yarn highlights at the edges, linked vertically by dot chains. For activewear, fashion and bag lining.',
   'zh_mood'=>'经典织纹','en_mood'=>'Classic weave'],
];

/* ---------- 1. 分类 ---------- */
function ensureCat(PDO $pdo, $name, $nameEn, $parentId, $level, $sort, $desc) {
  $st = $pdo->prepare('SELECT id FROM product_categories WHERE name=? AND parent_id=? LIMIT 1');
  $st->execute([$name, $parentId]);
  $row = $st->fetch();
  if ($row) return (int) $row['id'];
  $st = $pdo->prepare('INSERT INTO product_categories (parent_id,name,name_en,icon,image,description,level,sort,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,1,NOW(),NOW())');
  $st->execute([$parentId, $name, $nameEn, '', '', $desc, $level, $sort]);
  $id = (int) $pdo->lastInsertId();
  echo "分类新建 #{$id} {$name}\n";
  return $id;
}
function putT(PDO $pdo, $type, $id, $field, $value, $locale = 'en') {
  $st = $pdo->prepare('INSERT INTO content_translations (entity_type,entity_id,locale,field,value,created_at,updated_at)
                       VALUES (?,?,?,?,?,NOW(),NOW())
                       ON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=NOW()');
  $st->execute([$type, $id, $locale, $field, $value]);
}

$rootId = ensureCat($pdo, '原创花型', 'Original Patterns', 0, 1, 89, 'TLLOS 自主研发提花图案，BMP 原文件在线交付');
$familyIds = [
  'traditional' => ensureCat($pdo, '传统纹样', 'Heritage Ornament', $rootId, 2, 1, '八角星、菱格等传统织物组织'),
  'nature'      => ensureCat($pdo, '自然肌理', 'Natural Texture', $rootId, 2, 2, '波纹、斜纹等肌理型底布'),
  'weave'       => ensureCat($pdo, '经典织纹', 'Classic Weave', $rootId, 2, 3, '千鸟、菱阵等经典织纹'),
];
putT($pdo, 'category', $rootId, 'name', 'Original Patterns');
putT($pdo, 'category', $rootId, 'description', 'In-house jacquard patterns by TLLOS, delivered as BMP source files');
putT($pdo, 'category', $familyIds['traditional'], 'name', 'Heritage Ornament');
putT($pdo, 'category', $familyIds['traditional'], 'description', 'Octagram, diamond lattice and other traditional weave structures');
putT($pdo, 'category', $familyIds['nature'], 'name', 'Natural Texture');
putT($pdo, 'category', $familyIds['nature'], 'description', 'Waved and twill textures for tonal grounds');
putT($pdo, 'category', $familyIds['weave'], 'name', 'Classic Weave');
putT($pdo, 'category', $familyIds['weave'], 'description', 'Houndstooth, small lattice and other classic weaves');

/* ---------- 2. 封面 ---------- */
function renderCovers($bmpPath, $slug, $code, $pub, $font, $fontB) {
  $src = @imagecreatefrombmp($bmpPath);
  if (!$src) return [false, 'BMP 读取失败'];
  $w = imagesx($src); $h = imagesy($src);
  $scale = max(1, (int) floor(900 / max($w, $h)));
  $W = $w * $scale; $H = $h * $scale;
  $big = imagecreatetruecolor($W, $H);
  imagecopyresized($big, $src, 0, 0, 0, 0, $W, $H, $w, $h);
  $white = imagecolorallocate($big, 255, 255, 255);
  $dark  = imagecolorallocate($big, 0, 0, 0);
  imagettftext($big, 11, 0, $W - 150, $H - 12, $dark,  $fontB, "TLLOS · {$code}");
  imagettftext($big, 11, 0, $W - 151, $H - 13, $white, $fontB, "TLLOS · {$code}");
  imagejpeg($big, "{$pub}/{$slug}.jpg", 92);

  $wm = imagecreatetruecolor($W, $H);
  imagecopy($wm, $big, 0, 0, 0, 0, $W, $H);
  $tint  = imagecolorallocatealpha($wm, 255, 255, 255, 88);
  $tintD = imagecolorallocatealpha($wm, 0, 0, 0, 100);
  for ($y = 40; $y < $H; $y += 90) {
    for ($x = 10; $x < $W; $x += 150) {
      imagettftext($wm, 10, 0, $x + 1, $y + 1, $tintD, $font, "TLLOS · {$code}");
      imagettftext($wm, 10, 0, $x, $y, $tint, $font, "TLLOS · {$code}");
    }
  }
  $bx = (int) (($W - 300) / 2);
  imagettftext($wm, 21, 0, $bx + 1, (int) ($H / 2) + 1, $tintD, $fontB, "TLLOS ORIGINAL");
  imagettftext($wm, 21, 0, $bx, (int) ($H / 2), $tint, $fontB, "TLLOS ORIGINAL");
  imagejpeg($wm, "{$pub}/wm/{$slug}.jpg", 92);

  $tile = imagecreatetruecolor($W * 2, $H * 2);
  for ($ty = 0; $ty < 2; $ty++) for ($tx = 0; $tx < 2; $tx++) imagecopy($tile, $big, $tx * $W, $ty * $H, 0, 0, $W, $H);
  imagejpeg($tile, "{$pub}/tile/{$slug}.jpg", 90);

  imagedestroy($src); imagedestroy($big); imagedestroy($wm); imagedestroy($tile);
  return [true, "{$W}x{$H}"];
}

function bmpMeta($f) {
  $d = file_get_contents($f, false, null, 0, 54);
  return [
    'width'  => unpack('V', substr($d, 18, 4))[1],
    'height' => abs(unpack('l', substr($d, 22, 4))[1]),
    'bits'   => unpack('v', substr($d, 28, 2))[1],
    'bytes'  => filesize($f),
  ];
}

/* ---------- 3. 入库 ---------- */
foreach ($ITEMS as $it) {
  $bmp = "{$PRIV}/{$it['file']}";
  if (!is_file($bmp)) { echo "缺文件 {$it['file']}\n"; continue; }
  $meta = bmpMeta($bmp);
  [$ok, $info] = renderCovers($bmp, $it['slug'], $it['code'], $PUB, $FONT, $FONTB);
  if (!$ok) { echo "封面失败 {$it['file']}：{$info}\n"; continue; }

  $img = "/images/patterns/tllos-v1/{$it['slug']}.jpg";
  $catId = $familyIds[$it['family']];
  $repeat = ($meta['width'] > 0 && 2976 % $meta['width'] === 0) ? (int) (2976 / $meta['width']) : 0;
  $colors = $it['colors'];

  $specs = json_encode([
    'format' => 'BMP', 'width' => $meta['width'], 'height' => $meta['height'],
    'bits' => $meta['bits'], 'colors' => $colors, 'bytes' => $meta['bytes'],
    'repeat_2976' => $repeat,
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

  $zhDetail = '<p><strong>' . $it['zh'] . '</strong>　' . $it['zh_mood'] . '</p><ul>'
    . '<li>花宽 × 花高：' . $meta['width'] . ' × ' . $meta['height'] . ' 针</li>'
    . '<li>整圈适配：总针 2976 可整除 ' . $repeat . ' 次，无缝拼接</li>'
    . '<li>色数：' . $colors . ' 色（8 位索引 BMP）</li>'
    . '<li>四边连续：上下左右均可平铺</li>'
    . '<li>交付：付款后在订单详情页直接下载 BMP 原文件</li></ul>';

  $enDetail = '<p><strong>' . $it['en'] . '</strong> — ' . $it['en_mood'] . '</p><ul>'
    . '<li>Pattern size: ' . $meta['width'] . ' × ' . $meta['height'] . ' needles</li>'
    . '<li>Machine fit: 2976 needles divides evenly ' . $repeat . ' times, no seam at the wrap point</li>'
    . '<li>Colors: ' . $colors . ' (8-bit indexed BMP)</li>'
    . '<li>Seamless in all four directions</li>'
    . '<li>Delivery: download the BMP source file from your order page after payment</li></ul>';

  $st = $pdo->prepare('SELECT id FROM products WHERE source=? AND source_url=? LIMIT 1');
  $st->execute(['tllos-original', 'tllos:' . $it['code']]);
  $exists = $st->fetch();

  $data = [
    'category_id' => $catId, 'name' => $it['zh'], 'name_en' => $it['en'],
    'subtitle' => $it['zh_sub'], 'cover_image' => $img, 'main_image' => $img,
    'images' => json_encode([$img], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    'description' => $it['zh_desc'], 'detail' => $zhDetail,
    'price' => '9.90', 'original_price' => '9.90', 'stock' => 9999,
    'unit' => '份', 'is_virtual' => 1, 'download_file' => $it['file'],
    'specs' => $specs, 'is_new' => 1, 'status' => 1,
  ];

  if ($exists) {
    $pid = (int) $exists['id'];
    $set = implode(',', array_map(fn($k) => "`$k`=?", array_keys($data)));
    $params = array_values($data);
    $params[] = $pid;
    $pdo->prepare("UPDATE products SET {$set}, updated_at=NOW() WHERE id=?")->execute($params);
    echo "更新 #{$pid} {$it['zh']} ({$info})\n";
  } else {
    $data['source'] = 'tllos-original';
    $data['source_url'] = 'tllos:' . $it['code'];
    $data['merchant_id'] = 0;
    $data['brand_id'] = 0;
    $data['sales'] = 0; $data['views'] = 0; $data['favorites'] = 0;
    $data['is_sku'] = 0; $data['weight'] = 0;
    $data['is_free_shipping'] = 1; $data['shipping_fee'] = 0;
    $data['is_hot'] = 0; $data['is_recommend'] = 0;
    $cols = implode(',', array_map(fn($k) => "`$k`", array_keys($data)));
    $ph = implode(',', array_fill(0, count($data), '?'));
    $pdo->prepare("INSERT INTO products ({$cols},on_sale_at,created_at,updated_at) VALUES ({$ph},NOW(),NOW(),NOW())")
        ->execute(array_values($data));
    $pid = (int) $pdo->lastInsertId();
    echo "新建 #{$pid} {$it['zh']} ({$info}, {$colors} 色)\n";
  }

  putT($pdo, 'product', $pid, 'name', $it['en']);
  putT($pdo, 'product', $pid, 'subtitle', $it['en_sub']);
  putT($pdo, 'product', $pid, 'description', $it['en_desc']);
  putT($pdo, 'product', $pid, 'detail', $enDetail);
}

/* ---------- 4. 权限 ---------- */
exec('chown -R www-data:www-data ' . escapeshellarg($PUB));
exec('chmod -R 755 ' . escapeshellarg($PUB));

echo "\n完成。当前商品：\n";
foreach ($pdo->query("SELECT id,name,name_en,price,category_id,status,download_file FROM products WHERE deleted_at IS NULL ORDER BY id") as $p) {
  echo "  #{$p['id']}\t{$p['name']} / {$p['name_en']}\t¥{$p['price']}\tcat={$p['category_id']}\tst={$p['status']}\t{$p['download_file']}\n";
}
