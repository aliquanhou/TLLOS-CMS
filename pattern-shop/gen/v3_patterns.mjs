/* 商城首批样张 v3（6 款）
 * 结构：单元 motif / 经典织物组织 + 提花织纹扰动（边缘棋盘抖动）
 * 尺寸：宽 248 或 372（整除 2976），高为 72 的倍数
 */
import fs from 'node:fs';
import { mk, setp, getp, rect, writeBMP8, previewPNG, stats, wrap } from './lib_mall.mjs';

const OUT = 'E:/TLLOS-CMS/pattern-shop/v3';
fs.mkdirSync(OUT + '/bmp', { recursive: true });
fs.mkdirSync(OUT + '/png', { recursive: true });

const P = (arr) => { const p = new Array(256).fill([0, 0, 0]); arr.forEach((c, i) => p[i] = c); return p; };

/* 织纹抖动：色块边界处按棋盘格混入邻色，出织物锯齿感（提花织造特征） */
function weave(m, pairs) {
  const h = m.length, w = m[0].length;
  const out = m.map(r => r.slice());
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const c = m[y][x];
    const nb = [getp(m, x + 1, y), getp(m, x, y + 1), getp(m, x - 1, y), getp(m, x, y - 1)];
    if (!nb.some(v => v !== c)) continue;          // 非边界不动
    if (((x + y) & 1) === 0) continue;             // 棋盘格隔点
    const t = nb.find(v => v !== c);
    const swap = pairs[c];
    if (swap !== undefined && (t === swap || nb.some(v => v === swap))) out[y][x] = swap;
  }
  return out;
}

/* ---------- 1. 八芒星阵 / octagram  248×288  单元 124×144 ---------- */
function octagram(w = 248, h = 288) {
  const PAL = P([
    [14, 22, 44],    // 0 底：深藏青
    [24, 38, 74],    // 1 暗环
    [58, 92, 148],   // 2 中蓝
    [188, 154, 86],  // 3 金
    [240, 232, 208], // 4 米白
    [246, 204, 118], // 5 亮金
  ]);
  const m = mk(w, h, 0);
  const ux = 124, uy = 144, cx = ux / 2, cy = uy / 2, R = 50;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const dx = ((x % ux) + ux) % ux - cx;
    const dy = ((y % uy) + uy) % uy - cy;
    const ax = Math.abs(dx), ay = Math.abs(dy);
    const box = Math.max(ax, ay);                    // 正方位
    const dia = (ax + ay) / Math.SQRT2;              // 45°方位
    const star = Math.min(box, dia);                 // 八芒轮廓
    let c = 0;
    if (star < 6) c = 4;
    else if (star < 12) c = 5;
    else if (star < 20) c = 3;
    else if (star < 26) c = 1;
    else if (star < 33) c = 2;
    else if (star < 37) c = 1;
    else if (box > 56 && box < 61) c = 1;            // 外圈方框
    else if (dia > 56 && dia < 61) c = 1;            // 外圈斜框
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 1, 1: 2, 2: 1 }), PAL };
}

/* ---------- 2. 菱格织 / diamond-lattice  248×288  单元 62×36 ---------- */
function diamondLattice(w = 248, h = 288) {
  const PAL = P([
    [22, 54, 46],    // 0 墨绿底
    [200, 190, 160], // 1 米黄
    [92, 130, 108],  // 2 中绿
    [246, 240, 222], // 3 亮米
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 36;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const dx = ((x % ux) + ux) % ux - ux / 2;
    const dy = ((y % uy) + uy) % uy - uy / 2;
    const d = Math.abs(dx) / (ux / 2) + Math.abs(dy) / (uy / 2);
    let c;
    if (d < 0.20) c = 3;
    else if (d < 0.34) c = 1;
    else if (d < 0.46) c = 2;
    else if (d < 0.62) c = 1;
    else if (d < 0.76) c = 2;
    else c = 0;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 2, 2: 0, 1: 3 }), PAL };
}

/* ---------- 3. 水玉波纹 / dot-wave  248×288 ---------- */
function dotWave(w = 248, h = 288) {
  const PAL = P([
    [16, 30, 56],    // 0 深蓝
    [42, 74, 122],   // 1 中蓝
    [214, 228, 244], // 2 冷白
    [122, 168, 212], // 3 浅蓝
  ]);
  const m = mk(w, h, 0);
  const TAU = Math.PI * 2;
  for (let y = 0; y < h; y++) {
    const yy = y + 12 * Math.sin(TAU * y / 96);
    for (let x = 0; x < w; x++) {
      const band = Math.floor((((yy % h) + h) % h) / (h / 6)) % 2;
      m[y][x] = band ? 1 : 0;
    }
  }
  // 大圆点（单元 62×72）
  for (let gy = 0; gy < h; gy += 72) for (let gx = 0; gx < w; gx += 62) {
    const px = gx + 31 + (Math.floor(gy / 72) % 2 ? 0 : 31) % 62;
    for (let dy = -15; dy <= 15; dy++) for (let dx = -15; dx <= 15; dx++) {
      const d = Math.hypot(dx, dy);
      if (d <= 15) setp(m, gx + 31 + dx, gy + 36 + dy, d < 10 ? 2 : 3);
    }
    // 小点
    for (let dy = -5; dy <= 5; dy++) for (let dx = -5; dx <= 5; dx++) {
      if (Math.hypot(dx, dy) <= 5) setp(m, gx + (dx + 31) + 31, gy + (dy + 36) - 36, 3);
    }
  }
  return { m: weave(m, { 0: 1, 1: 0 }), PAL };
}

/* ---------- 4. 阶梯纹 / step-tread  248×288  单元 62×48 ---------- */
function stepTread(w = 248, h = 288) {
  const PAL = P([
    [64, 40, 32],    // 0 深棕
    [150, 74, 50],   // 1 陶红
    [206, 168, 124], // 2 沙
    [238, 226, 206], // 3 米白
    [96, 52, 38],    // 4 赭
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 48;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const lx = ((x % ux) + ux) % ux;
    const ly = ((y % uy) + uy) % uy;
    const step = Math.floor((lx + ly) / 8);      // 0..13
    let c;
    if (step % 4 === 0) c = 3;
    else if (step % 4 === 1) c = 2;
    else if (step % 4 === 2) c = 1;
    else c = 4;
    if (lx < 3 || ly < 3) c = 0;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 4, 4: 0, 1: 4, 2: 3 }), PAL };
}

/* ---------- 5. 千鸟变体 / houndstooth  248×216 ---------- */
function houndstooth(w = 248, h = 216) {
  const PAL = P([
    [18, 18, 22],    // 0 近黑
    [236, 232, 222], // 1 米白
    [74, 74, 82],    // 2 灰
  ]);
  const m = mk(w, h, 0);
  const S = 4;                          // 4 倍放大
  const N = 8;                          // 基础 8×8 单元，放大后 32
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const u = Math.floor(x / S) % N, v = Math.floor(y / S) % N;
    const d = (u - v + N) % N;
    let c = (d < 3 || d > 5) ? 1 : 0;
    // 中心补点，形成千鸟的"眼睛"
    if (u >= 2 && u <= 5 && v >= 2 && v <= 5) c = ((u * 3 + v * 5) % 7 < 3) ? 0 : 1;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 2, 2: 0 }), PAL };
}

/* ---------- 6. 蜂巢格 / honeycomb  248×288  单元 62×48 ---------- */
function honeycomb(w = 248, h = 288) {
  const PAL = P([
    [40, 30, 62],    // 0 深紫
    [124, 96, 168],  // 1 紫
    [206, 196, 226], // 2 浅紫
    [242, 238, 248], // 3 近白
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 48;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    // 双偏移中心求最近距离 → 六边形格
    const cx1 = ((x % ux) + ux) % ux, cy1 = ((y % uy) + uy) % uy;
    let best = 1e9;
    for (const [ox, oy] of [[0, 0], [ux / 2, uy / 2]]) {
      let dx = Math.abs(((x + ux / 2 - (ox + ux / 2)) % ux + ux) % ux - ux / 2);
      let dy = Math.abs(((y + uy / 2 - (oy + uy / 2)) % uy + uy) % uy - uy / 2);
      const d = Math.max(dx * 0.62 + dy * 0.38, dy);
      if (d < best) best = d;
    }
    let c;
    if (best < 6) c = 3;
    else if (best < 10) c = 2;
    else if (best < 15) c = 1;
    else c = 0;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 1, 1: 0, 2: 1 }), PAL };
}

/* ---------- 出图 ---------- */
const ITEMS = [
  { key: 'S001', slug: 'octagram', zh: '八芒星阵', en: 'Octagram Field', family: 'Heritage', gen: octagram },
  { key: 'S002', slug: 'diamond-lattice', zh: '菱格织', en: 'Diamond Lattice', family: 'Heritage', gen: diamondLattice },
  { key: 'S003', slug: 'dot-wave', zh: '水玉波纹', en: 'Dot Wave', family: 'Ocean', gen: dotWave },
  { key: 'S004', slug: 'step-tread', zh: '阶梯纹', en: 'Step Tread', family: 'Terracotta', gen: stepTread },
  { key: 'S005', slug: 'houndstooth', zh: '千鸟变体', en: 'Houndstooth', family: 'Classic Tailoring', gen: houndstooth },
  { key: 'S006', slug: 'honeycomb', zh: '蜂巢格', en: 'Honeycomb', family: 'Modern Weave', gen: honeycomb },
];

const report = [];
for (const it of ITEMS) {
  const { m, PAL } = it.gen();
  const h = m.length, w = m[0].length;
  const bytes = writeBMP8(`${OUT}/bmp/${it.key}_${it.slug}.bmp`, w, h, m, PAL);
  previewPNG(`${OUT}/png/${it.key}_${it.slug}.png`, m, PAL, 3, 2);
  const st = stats(m);
  report.push({ key: it.key, slug: it.slug, zh: it.zh, en: it.en, family: it.family, w, h, bytes, colors: st.colors, dominant: +(st.dominant * 100).toFixed(1), dist: st.dist });
}
console.log(JSON.stringify(report, null, 2));
fs.writeFileSync(OUT + '/manifest.json', JSON.stringify({ generated: new Date().toISOString(), items: report }, null, 2));
