<?php
/**
 * 补齐 tenant_shop 内容层英文译文缺口（一次性）
 *
 * 只写 content_translations，不动主表原文。
 * 用法：php8.2 /root/fill_remaining_en.php
 */

$pdo = new PDO(
    'mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=tenant_shop;charset=utf8mb4',
    'root',
    '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$rows = [
    // 商品 750（支付联调测试商品）
    ['product', 750, 'subtitle', 'For payment integration only — the BMP source file becomes downloadable right after payment.'],
    ['product', 750, 'description', 'Test pattern · CNY 0.01. Used only to exercise the payment flow; the pattern itself is identical to our production designs.'],
    ['product', 750, 'detail', '<p><strong>Test pattern · CNY 0.01</strong></p><p>This product exists only for payment testing. After payment the BMP source file can be downloaded from the order detail page.</p>'],

    // 分类 98 / 99 的描述（名称已有译文）
    ['category', 98, 'description', 'Jacquard patterns / design assets (BMP source files, instant online download).'],
    ['category', 99, 'description', 'Temporary category for payment integration testing; removed once testing is complete.'],

    // 分类法术语
    ['term', 1, 'name', 'Platform Announcements'],
    ['term', 2, 'name', 'Shopping Guide'],
    ['term', 3, 'name', 'Featured Picks'],
    ['term', 5, 'name', 'Test Patterns'],

    // 文章 748
    ['post', 748, 'summary', 'BMP pattern source files — download online right after your order.'],
    ['post', 748, 'content', '<p><strong>Geometric Jacquard Pattern J482</strong></p><ul><li>Category: Geometric</li><li>Format: JPG pattern source file</li><li>Delivery: online download from the order detail page after payment</li><li>Use: computer pattern making / jacquard machine pattern import</li></ul>'],
];

$sql = 'INSERT INTO content_translations (entity_type, entity_id, locale, field, value, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = NOW()';
$stmt = $pdo->prepare($sql);

$n = 0;
foreach ($rows as [$type, $id, $field, $value]) {
    $stmt->execute([$type, $id, 'en', $field, $value]);
    $n++;
}
echo "saved={$n}\n";

// 复核：还有多少条目没译全
$check = $pdo->query("SELECT entity_type, COUNT(*) FROM content_translations WHERE locale='en' GROUP BY entity_type");
foreach ($check as $r) {
    echo $r[0] . '=' . $r[1] . "\n";
}
