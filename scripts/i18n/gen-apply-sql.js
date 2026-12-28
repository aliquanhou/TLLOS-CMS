// 生成写库 SQL：英文名同时落到 content_translations 与 products.name_en
const fs = require('fs');
const path = require('path');
const dir = __dirname;
const rows = fs.readFileSync(path.join(dir, 'en.tsv'), 'utf8').split(/\r?\n/).filter(Boolean)
  .map(l => { const i = l.indexOf('\t'); return [l.slice(0, i), l.slice(i + 1)]; });

const esc = s => String(s).replace(/\\/g, '\\\\').replace(/'/g, "''");
const out = [];
out.push('SET NAMES utf8mb4;');
out.push('SET @stamp = DATE_FORMAT(NOW(),"%Y%m%d%H%i%s");');

// 备份：写库前把现值另存一张表
out.push('CREATE TABLE IF NOT EXISTS content_translations_bak_20261229 AS SELECT * FROM content_translations WHERE 1=0;');
out.push("INSERT INTO content_translations_bak_20261229 SELECT * FROM content_translations WHERE entity_type='product' AND locale='en' AND field='name';");
out.push('CREATE TABLE IF NOT EXISTS products_name_en_bak_20261229 AS SELECT id, name_en FROM products WHERE 1=0;');
out.push('INSERT INTO products_name_en_bak_20261229 SELECT id, name_en FROM products;');

const vals = rows.map(([id, en]) =>
  `('product',${id},'en','name','${esc(en)}',NOW(),NOW())`
);
const chunk = 100;
for (let i = 0; i < vals.length; i += chunk) {
  out.push('INSERT INTO content_translations (entity_type,entity_id,locale,field,value,created_at,updated_at) VALUES\n'
    + vals.slice(i, i + chunk).join(',\n')
    + '\nON DUPLICATE KEY UPDATE value=VALUES(value), updated_at=NOW();');
}

const cases = rows.map(([id, en]) => `WHEN ${id} THEN '${esc(en)}'`).join('\n  ');
const ids = rows.map(r => r[0]).join(',');
out.push(`UPDATE products SET name_en = CASE id\n  ${cases}\n  END, updated_at=NOW() WHERE id IN (${ids});`);

// 校验
out.push(`SELECT '占位残留' k, COUNT(*) v FROM products WHERE status=1 AND deleted_at IS NULL AND name_en LIKE 'Pattern P%';
SELECT 'tr占位残留' k, COUNT(*) v FROM content_translations WHERE entity_type='product' AND locale='en' AND field='name' AND value LIKE 'Pattern P%';
SELECT id, name, name_en FROM products WHERE id IN (775,1494,1493,1485,1193,1545) ORDER BY id;`);

fs.writeFileSync(path.join(dir, 'apply-en.sql'), out.join('\n') + '\n', 'utf8');
console.log('SQL 行数:', out.length, '更新条数:', rows.length);
