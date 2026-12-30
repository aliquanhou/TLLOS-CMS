// 由中文花型名生成直译英文名：按「·」分段查词典拼接
const fs = require('fs');
const path = require('path');
const dir = __dirname;

const dict = {};
for (const f of ['dict-1.json', 'dict-2.json', 'dict-3.json']) {
  const part = JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8'));
  for (const [k, v] of Object.entries(part)) {
    if (dict[k] !== undefined && dict[k] !== v) throw new Error('词条冲突: ' + k);
    dict[k] = v;
  }
}
console.log('词表条目:', Object.keys(dict).length);

const raw = fs.readFileSync(path.join(dir, 'names.tsv'), 'utf8').replace(/^\uFEFF/, '');
const lines = raw.split(/\r?\n/).filter(Boolean).slice(1);
const out = [];
const missing = new Map();
const bad = [];

for (const line of lines) {
  const [id, name] = line.split('\t');
  if (!id || !name) continue;
  const segs = name.split('·').map(s => s.trim()).filter(Boolean);
  const en = [];
  let fail = false;
  for (const s of segs) {
    if (/^\d+×\d+$/.test(s)) { en.push(s); continue; }
    if (dict[s]) { en.push(dict[s]); continue; }
    missing.set(s, (missing.get(s) || 0) + 1);
    fail = true;
  }
  if (fail) { bad.push(id + '\t' + name); continue; }
  const joined = en.join(' · ');
  if (/[\u4e00-\u9fa5]/.test(joined)) { bad.push(id + '\t名称残留中文'); continue; }
  out.push(id + '\t' + joined);
}

console.log('生成:', out.length, '/', lines.length);
if (missing.size) {
  console.log('未命中词条', missing.size, '个:');
  for (const [k, v] of missing) console.log('  ' + k + ' x' + v);
}
if (bad.length) { console.log('失败条目', bad.length, ':'); bad.slice(0, 20).forEach(b => console.log('  ' + b)); }

fs.writeFileSync(path.join(dir, 'en.tsv'), out.join('\n') + '\n', 'utf8');

// 唯一性检查（同名会撞 SEO 标题）
const seen = new Map();
let dup = 0;
for (const l of out) {
  const n = l.split('\t')[1];
  if (seen.has(n)) { dup++; console.log('重名:', n, '(', seen.get(n), '/', l.split('\t')[0], ')'); }
  else seen.set(n, l.split('\t')[0]);
}
console.log('重名数:', dup);
