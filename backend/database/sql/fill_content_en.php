<?php
/**
 * 内容英文译文批量填充（一次性数据补丁，2026-12-27）
 *
 * 背景：内容层原先只有 products.name_en 等单列，description/detail/subtitle 没有英文，
 * 迁移后 content_translations 只灌了 name。本脚本按固定模板 + 词典把剩余字段补齐，
 * 写入 content_translations（entity_type/locale/field 维度），不改主表。
 *
 * 用法：php fill_content_en.php [--dry]
 */

$dry = in_array('--dry', $argv, true);

$db = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=tenant_shop;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

/** 词典：按长度倒序替换，避免短词先命中把长词切碎 */
$dict = [
    '几何提花图案' => 'Geometric Jacquard Pattern',
    '提花图案' => 'Jacquard Pattern',
    '几何图形类提花图案' => 'a geometric-design jacquard pattern',
    '支付成功后在订单详情页可直接下载 BMP 花型原文件，导入制版软件即可使用。'
        => 'After payment, download the original BMP pattern file from your order details page and import it into your pattern software.',
    '格式：BMP 花型原文件' => 'Format: Original BMP pattern file',
    '交付：付款后订单详情页在线下载' => 'Delivery: Download from the order page after payment',
    '用途：电脑制版 / 提花机花型导入' => 'Usage: Computer pattern design / jacquard machine import',
    'BMP 花型原文件 · 下单后可在线下载' => 'Original BMP pattern file · Downloadable after purchase',
    '支付联调用，付款后立即可下载 BMP 原文件' => 'Payment test item · BMP file downloadable right after payment',
    '分类：几何图形' => 'Category: Geometric',
    '分类：支付测试' => 'Category: Payment Test',
    '几何图形' => 'Geometric',
    '支付测试' => 'Payment Test',
    '测试图案' => 'Test Pattern',
    '一分钱' => 'One Cent',
    '两分钱' => 'Two Cents',
    '五分钱' => 'Five Cents',
    '验收测试' => 'Acceptance Test',
];

uksort($dict, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

function translate(string $s, array $dict): string
{
    $out = strtr($s, $dict);

    // 中文标点转西文，避免英文句子里夹全角符号
    $out = str_replace(['，', '。', '：', '；', '（', '）', '、'], [', ', '. ', ': ', '; ', ' (', ') ', ', '], $out);

    // 压缩多余空格（换行保留）
    $out = preg_replace('/[ \t]{2,}/', ' ', $out);

    return trim($out);
}

function hasChinese(string $s): bool
{
    return (bool) preg_match('/\p{Han}/u', $s);
}

$saved = 0;
$skipped = 0;
$samples = [];

$stmt = $db->prepare(
    'INSERT INTO content_translations (entity_type, entity_id, locale, field, value, created_at, updated_at)
     VALUES (?, ?, ?, ?, ?, NOW(), NOW())
     ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = NOW()'
);

$products = $db->query(
    "SELECT p.id, p.name, p.subtitle, p.description, p.detail,
            (SELECT value FROM content_translations t WHERE t.entity_type='product' AND t.entity_id=p.id AND t.locale='en' AND t.field='name' LIMIT 1) AS name_en
     FROM products p WHERE p.status=1"
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($products as $p) {
    $fields = [];

    // name：有英文名就用英文名，否则按词典转
    $nameEn = trim((string) ($p['name_en'] ?? ''));
    if ($nameEn !== '' && ! hasChinese($nameEn)) {
        $fields['name'] = $nameEn;
    } else {
        $fields['name'] = translate((string) $p['name'], $dict);
    }

    // subtitle
    if (trim((string) $p['subtitle']) !== '') {
        $fields['subtitle'] = translate((string) $p['subtitle'], $dict);
    }

    // description：先把名称换成英文名，再按词典转
    if (trim((string) $p['description']) !== '') {
        $fields['description'] = translate((string) $p['description'], $dict);
    }

    // detail（HTML）：同上
    if (trim((string) $p['detail']) !== '') {
        $fields['detail'] = translate((string) $p['detail'], $dict);
    }

    foreach ($fields as $f => $v) {
        $v = trim((string) $v);
        if ($v === '') {
            continue;
        }
        if (hasChinese($v)) {
            $skipped++;
            if (count($samples) < 6) {
                $samples[] = [$p['id'], $f, mb_substr($v, 0, 160)];
            }
            continue;
        }
        if ($dry) {
            if (count($samples) < 6 && $f !== 'name') {
                $samples[] = [$p['id'], $f, mb_substr($v, 0, 200)];
            }
            $saved++;
            continue;
        }
        $stmt->execute(['product', (int) $p['id'], 'en', $f, $v]);
        $saved++;
    }
}

// 文章标题：只处理能用词典/商品英名完全翻译的，剩下的留给人工
$posts = $db->query("SELECT id, title FROM posts WHERE status='publish'")->fetchAll(PDO::FETCH_ASSOC);
$nameMap = [];
foreach ($db->query("SELECT id, name FROM products")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $nameMap[$r['name']] = $r['id'];
}

foreach ($posts as $post) {
    $title = (string) $post['title'];
    $t = translate($title, $dict);
    // 标题里如果是某商品的名称，直接用该商品英文名
    if (isset($nameMap[$title])) {
        $stmt2 = $db->prepare(
            "SELECT value FROM content_translations WHERE entity_type='product' AND entity_id=? AND locale='en' AND field='name' LIMIT 1"
        );
        $stmt2->execute([$nameMap[$title]]);
        $pn = (string) $stmt2->fetchColumn();
        if ($pn !== '') {
            $t = $pn;
        }
    }
    if ($t === '' || hasChinese($t)) {
        $skipped++;
        continue;
    }
    if ($dry) {
        if (count($samples) < 12) {
            $samples[] = [$post['id'], 'post.title', mb_substr($t, 0, 120)];
        }
        $saved++;
        continue;
    }
    $stmt->execute(['post', (int) $post['id'], 'en', 'title', $t]);
    $saved++;
}

echo ($dry ? "[DRY RUN] " : '') . "saved=$saved skipped(含未覆盖中文)=$skipped\n";
foreach ($samples as $s) {
    echo "  #{$s[0]} {$s[1]}: {$s[2]}\n";
}
