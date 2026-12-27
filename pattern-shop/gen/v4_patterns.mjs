/* 商城首批样张 v4 —— 定稿候选 6 款
 * 在 v3 基础上：放大菱格单元、波带随横向起伏、阶梯降噪、织纹抖动收敛、配色调高级
 */
import fs from 'node:fs';
import { mk, setp, getp, writeBMP8, previewPNG, stats } from './lib_mall.mjs';

const OUT = 'E:/TLLOS-CMS/pattern-shop/v4';
fs.mkdirSync(OUT + '/bmp', { recursive: true });
fs.mkdirSync(OUT + '/png', { recursive: true });

const P = (arr) => { const p = new Array(256).fill([0, 0, 0]); arr.forEach((c, i) => p[i] = c); return p; };

/* 织纹抖动：仅边界、仅 1/3 像素（收敛，避免毛刺） */
function weave(m, pairs, ratio = 3) {
  const h = m.length, w = m[0].length;
  const out = m.map(r => r.slice());
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const c = m[y][x];
    const nb = [getp(m, x + 1, y), getp(m, x, y + 1), getp(m, x - 1, y), getp(m, x, y - 1)];
    if (!nb.some(v => v !== c)) continue;
    if (((x + 2 * y) % ratio) !== 0) continue;
    const swap = pairs[c];
    if (swap === undefined) continue;
    if (nb.some(v => v === swap)) out[y][x] = swap;
  }
  return out;
}

/* ---------- 1. 八芒星阵 / octagram  248×288 ---------- */
function octagram(w = 248, h = 288) {
  const PAL = P([
    [13, 20, 40],    // 0 深藏青
    [26, 42, 78],    // 1 暗蓝
    [54, 86, 140],   // 2 钴蓝
    [196, 158, 82],  // 3 金
    [244, 236, 214], // 4 米白
    [248, 206, 122], // 5 亮金
  ]);
  const m = mk(w, h, 0);
  const ux = 124, uy = 144, R = 52;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const dx = ((x % ux) + ux) % ux - ux / 2;
    const dy = ((y % uy) + uy) % uy - uy / 2;
    const ax = Math.abs(dx), ay = Math.abs(dy);
    const box = Math.max(ax, ay);
    const dia = (ax + ay) / Math.SQRT2;
    const star = Math.min(box, dia);
    let c = 0;
    if (star < 5) c = 4;
    else if (star < 10) c = 5;
    else if (star < 17) c = 3;
    else if (star < 23) c = 1;
    else if (star < 30) c = 2;
    else if (star < 34) c = 1;
    else c = 0;
    // 单元四角地花：小菱形（跨越单元边界自动拼接成完整菱形）
    const gx = ((x % (ux / 2)) + ux / 2) % (ux / 2) - ux / 4;
    const gy = ((y % (uy / 2)) + uy / 2) % (uy / 2) - uy / 4;
    if (Math.abs(gx) / (ux / 4) + Math.abs(gy) / (uy / 4) < 0.30) c = 3;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 1, 1: 2, 2: 1, 3: 5 }, 3), PAL };
}

/* ---------- 2. 菱格织 / diamond-lattice  248×288  单元 62×72 ---------- */
function diamondLattice(w = 248, h = 288) {
  const PAL = P([
    [20, 50, 44],    // 0 墨绿
    [206, 196, 166], // 1 米黄
    [78, 116, 96],   // 2 中绿
    [244, 238, 220], // 3 亮米
    [44, 82, 70],    // 4 深绿
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 72;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const dx = ((x % ux) + ux) % ux - ux / 2;
    const dy = ((y % uy) + uy) % uy - uy / 2;
    const d = Math.abs(dx) / (ux / 2) + Math.abs(dy) / (uy / 2);
    let c;
    if (d < 0.16) c = 3;
    else if (d < 0.30) c = 1;
    else if (d < 0.42) c = 4;
    else if (d < 0.58) c = 1;
    else if (d < 0.74) c = 2;
    else c = 0;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 2, 2: 4, 4: 2, 1: 3 }, 3), PAL };
}

/* ---------- 3. 水玉波纹 / dot-wave  248×288 ---------- */
function dotWave(w = 248, h = 288) {
  const PAL = P([
    [18, 32, 58],    // 0 深蓝
    [46, 80, 128],   // 1 中蓝
    [216, 230, 246], // 2 冷白
    [118, 164, 210], // 3 浅蓝
    [30, 54, 92],    // 4 暗蓝
  ]);
  const m = mk(w, h, 0);
  const TAU = Math.PI * 2;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const yy = y + 10 * Math.sin(TAU * x / 124);          // 随横向起伏
    const band = Math.floor((((yy % h) + h) % h) / (h / 6)) % 2;
    m[y][x] = band ? 1 : 0;
  }
  // 大圆点（单元 62×72，奇偶行错位半步）
  for (let ry = 0; ry < h / 72; ry++) for (let cx = 0; cx < w / 62; cx++) {
    const px = cx * 62 + 31 + (ry % 2 ? 31 : 0);
    const py = ry * 72 + 36;
    for (let dy = -16; dy <= 16; dy++) for (let dx = -16; dx <= 16; dx++) {
      const d = Math.hypot(dx, dy);
      if (d <= 16) setp(m, px + dx, py + dy, d < 11 ? 2 : 3);
    }
    // 相邻小点
    for (let dy = -5; dy <= 5; dy++) for (let dx = -5; dx <= 5; dx++) {
      if (Math.hypot(dx, dy) <= 5) setp(m, px + dx + 31, py + dy, 3);
    }
  }
  return { m: weave(m, { 0: 1, 1: 0, 3: 2 }, 4), PAL };
}

/* ---------- 4. 细斜纹 / fine-twill  248×288 ---------- */
function fineTwill(w = 248, h = 288) {
  const PAL = P([
    [58, 44, 38],    // 0 深棕
    [146, 92, 62],   // 1 赭
    [196, 156, 116], // 2 驼
    [234, 218, 194], // 3 米
    [110, 68, 50],   // 4 褐
  ]);
  const m = mk(w, h, 0);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const s = (x + y) % 6;
    let c;
    if (s === 0) c = 3;
    else if (s === 1) c = 2;
    else if (s === 2) c = 3;
    else if (s === 3) c = 1;
    else if (s === 4) c = 2;
    else c = 0;
    // 纵向 24 一档的明暗（216/24 整除，288/24 整除）
    if ((y % 24) === 0) c = 4;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 4, 4: 0, 1: 2, 2: 3 }, 3), PAL };
}

/* ---------- 5. 千鸟 / houndstooth  248×216 ---------- */
function houndstooth(w = 248, h = 216) {
  const PAL = P([
    [22, 28, 44],    // 0 藏青
    [238, 232, 218], // 1 米白
    [66, 76, 100],   // 2 灰蓝
  ]);
  const m = mk(w, h, 0);
  const S = 4, N = 8;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const u = Math.floor(x / S) % N, v = Math.floor(y / S) % N;
    const d = (u - v + N) % N;
    let c = (d < 3 || d > 5) ? 1 : 0;
    if (u >= 2 && u <= 5 && v >= 2 && v <= 5) c = ((u * 3 + v * 5) % 7 < 3) ? 0 : 1;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 2, 2: 0 }, 4), PAL };
}

/* ---------- 6. 紫菱阵 / violet-lattice  248×288 ---------- */
function violetLattice(w = 248, h = 288) {
  const PAL = P([
    [46, 34, 66],    // 0 深紫
    [126, 98, 168],  // 1 紫
    [204, 194, 226], // 2 浅紫
    [242, 240, 248], // 3 近白
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 48;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const lx = ((x % ux) + ux) % ux - ux / 2;
    const ly = ((y % uy) + uy) % uy - uy / 2;
    const d = Math.abs(lx) / (ux / 2) + Math.abs(ly) / (uy / 2);
    let c;
    if (d < 0.14) c = 3;
    else if (d < 0.26) c = 2;
    else if (d < 0.44) c = 1;
    else if (d < 0.60) c = 0;
    else if (d < 0.76) c = 1;
    else c = 0;
    // 交错行再补一个小菱，形成领结错位
    const offY = (Math.floor(x / ux) % 2) ? uy / 2 : 0;
    const ly2 = ((y + offY) % uy + uy) % uy - uy / 2;
    const d2 = Math.abs(lx) / (ux / 2) * 1.4 + Math.abs(ly2) / (uy / 2);
    if (d2 < 0.18) c = 2;
    m[y][x] = c;
  }
  return { m: weave(m, { 0: 1, 1: 0, 2: 1 }, 3), PAL };
}

/* ---------- 出图 ---------- */
const ITEMS = [
  { key: 'S001', slug: 'octagram-field', zh: '八芒星阵', en: 'Octagram Field', family: 'Heritage Ornament', gen: octagram },
  { key: 'S002', slug: 'diamond-lattice', zh: '菱格织', en: 'Diamond Lattice', family: 'Heritage Ornament', gen: diamondLattice },
  { key: 'S003', slug: 'dot-wave', zh: '水玉波纹', en: 'Dot Wave', family: 'Ocean Blue', gen: dotWave },
  { key: 'S004', slug: 'fine-twill', zh: '细斜纹', en: 'Fine Twill', family: 'Terracotta', gen: fineTwill },
  { key: 'S005', slug: 'houndstooth', zh: '千鸟格', en: 'Houndstooth', family: 'Classic Tailoring', gen: houndstooth },
  { key: 'S006', slug: 'violet-lattice', zh: '紫菱阵', en: 'Violet Lattice', family: 'Modern Weave', gen: violetLattice },
];

const report = [];
const rendered = [];
for (const it of ITEMS) {
  const { m, PAL } = it.gen();
  const h = m.length, w = m[0].length;
  const bytes = writeBMP8(`${OUT}/bmp/${it.key}_${it.slug}.bmp`, w, h, m, PAL);
  previewPNG(`${OUT}/png/${it.key}_${it.slug}.png`, m, PAL, 3, 2);
  const st = stats(m);
  rendered.push({ it, m, PAL });
  report.push({ key: it.key, slug: it.slug, zh: it.zh, en: it.en, family: it.family, w, h, bytes, colors: st.colors, dominant: +(st.dominant * 100).toFixed(1), dist: st.dist });
}
console.log(JSON.stringify(report, null, 2));
fs.writeFileSync(OUT + '/manifest.json', JSON.stringify({ generated: new Date().toISOString(), items: report }, null, 2));

/* 总览拼图 */
import { writePNG } from './lib_mall.mjs';
{
  const COLS = 3, ROWS = 2, CELL = 400, PAD = 14;
  const W = COLS * CELL, H = ROWS * CELL;
  const rgb = Buffer.alloc(W * H * 3, 255);
  rendered.forEach(({ m, PAL }, i) => {
    const h = m.length, w = m[0].length;
    const s = Math.min((CELL - PAD * 2) / w, (CELL - PAD * 2) / h);
    const dw = Math.floor(w * s), dh = Math.floor(h * s);
    const ox = (i % COLS) * CELL + Math.floor((CELL - dw) / 2);
    const oy = Math.floor(i / COLS) * CELL + Math.floor((CELL - dh) / 2);
    for (let y = 0; y < dh; y++) for (let x = 0; x < dw; x++) {
      const c = PAL[m[Math.floor(y / s)][Math.floor(x / s)]] || [255, 0, 255];
      const p = ((oy + y) * W + ox + x) * 3;
      rgb[p] = c[0]; rgb[p + 1] = c[1]; rgb[p + 2] = c[2];
    }
  });
  writePNG(OUT + '/png/_sheet.png', W, H, rgb);
  console.log('sheet ->', OUT + '/png/_sheet.png');
}
