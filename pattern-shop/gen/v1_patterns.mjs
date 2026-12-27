/* 商城首批样张（6 款，3 个系列）
 * 每款独立数学对象、独立配色，全部四边连续、尺寸适配 2976 针
 */
import fs from 'node:fs';
import {
  mk, setp, getp, rect, line, wrap, dilateOn, bloomOn,
  writeBMP8, previewPNG, mulberry32, stats,
} from './lib_mall.mjs';

const OUT = 'E:/TLLOS-CMS/pattern-shop/v1';
fs.mkdirSync(OUT + '/bmp', { recursive: true });
fs.mkdirSync(OUT + '/png', { recursive: true });

const PAL256 = (arr) => { const p = new Array(256).fill([0, 0, 0]); arr.forEach((c, i) => p[i] = c); return p; };

/* ============ 1. 夜市电路 / neon-circuit  248×288 ============ */
function neonCircuit(w = 248, h = 288) {
  const PAL = PAL256([
    [7, 9, 16],      // 0 底：近黑
    [12, 34, 74],    // 1 暗晕：深蓝
    [0, 226, 255],   // 2 主光：青
    [255, 48, 178],  // 3 副光：品红
    [238, 250, 255], // 4 焊点：冷白
  ]);
  let m = mk(w, h, 0);
  const rnd = mulberry32(20261228);
  const step = 8;
  const cols = Math.floor(w / step), rows = Math.floor(h / step);

  const paths = [];
  for (let i = 0; i < 26; i++) {
    let gx = Math.floor(rnd() * cols), gy = Math.floor(rnd() * rows);
    const pts = [[gx, gy]];
    const segs = 3 + Math.floor(rnd() * 5);
    for (let s = 0; s < segs; s++) {
      const dir = Math.floor(rnd() * 4);
      const len = 2 + Math.floor(rnd() * 6);
      if (dir === 0) gx += len; else if (dir === 1) gx -= len;
      else if (dir === 2) gy += len; else gy -= len;
      pts.push([gx, gy]);
    }
    paths.push({ pts, color: rnd() < 0.55 ? 2 : 3 });
  }

  // 第一层：暗晕（粗）
  for (const p of paths) {
    for (let i = 0; i < p.pts.length - 1; i++) {
      const [x0, y0] = p.pts[i], [x1, y1] = p.pts[i + 1];
      for (let t = 0; t <= 1; t += 0.02) {
        const X = Math.round((x0 + (x1 - x0) * t) * step);
        const Y = Math.round((y0 + (y1 - y0) * t) * step);
        rect(m, X - 2, Y - 2, 5, 5, 1);
      }
    }
  }
  // 第二层：主线
  for (const p of paths) {
    for (let i = 0; i < p.pts.length - 1; i++) {
      const [x0, y0] = p.pts[i], [x1, y1] = p.pts[i + 1];
      for (let t = 0; t <= 1; t += 0.01) {
        const X = Math.round((x0 + (x1 - x0) * t) * step);
        const Y = Math.round((y0 + (y1 - y0) * t) * step);
        rect(m, X - 1, Y - 1, 2, 2, p.color);
      }
    }
  }
  // 第三层：焊点（拐角与端点）
  const marks = new Set();
  for (const p of paths) {
    for (let i = 0; i < p.pts.length; i++) {
      const [gx, gy] = p.pts[i];
      const key = gx + ',' + gy;
      if (marks.has(key)) continue;
      marks.add(key);
      if (i % 2 === 0) continue;
      const X = gx * step, Y = gy * step;
      rect(m, X - 2, Y - 2, 5, 5, 4);
    }
  }
  m = bloomOn(m, 4, 2, [0], 1);
  return { m, PAL };
}

/* ============ 2. 干涉涟漪 / interference  248×288 ============ */
function interference(w = 248, h = 288) {
  const PAL = PAL256([
    [6, 7, 12],      // 0 底
    [26, 10, 92],    // 1 深紫
    [34, 120, 220],  // 2 蓝
    [30, 220, 210],  // 3 青
    [250, 252, 255], // 4 白
  ]);
  const m = mk(w, h, 0);
  const c1 = [0, 0], c2 = [w / 2, h / 2];
  const k = 0.115;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const d1 = Math.hypot(x - c1[0], y - c1[1]);
    const d2 = Math.hypot(x - c2[0], y - c2[1]);
    const v = Math.cos(d1 * k) + Math.cos(d2 * k);
    let c = 0;
    if (v > 1.55) c = 4;
    else if (v > 0.75) c = 3;
    else if (v > 0.0) c = 3;
    else if (v > -0.8) c = 2;
    else if (v > -1.5) c = 1;
    m[y][x] = c;
  }
  return { m, PAL };
}

/* ============ 3. 远山层叠 / layered-ridge  248×288 ============ */
function layeredRidge(w = 248, h = 288) {
  const PAL = PAL256([
    [236, 231, 220],  // 0 天：米白
    [176, 186, 196],  // 1 远山：雾灰蓝
    [92, 112, 134],   // 2 中山：石板蓝
    [38, 50, 66],     // 3 近山：墨蓝
    [20, 27, 38],     // 4 谷：深墨
  ]);
  const m = mk(w, h, 0);
  const tri = u => 2 * Math.abs(u - Math.floor(u) - 0.5);
  const layers = [
    { amp: 34, base: 150, p: [62, 124, 248], pal: 1 },
    { amp: 40, base: 190, p: [124, 62, 248], pal: 2 },
    { amp: 46, base: 232, p: [82, 41, 248], pal: 3 },
  ];
  for (const L of layers) {
    for (let x = 0; x < w; x++) {
      let v = 0, wsum = 0;
      const fr = [1, 2, 4];
      L.p.forEach((pp, i) => {
        const u = (x % pp) / pp;
        v += tri(u) * fr[i];
        wsum += fr[i];
      });
      const top = Math.round(L.base + (v / wsum - 0.5) * 2 * L.amp);
      for (let y = top; y < h; y++) m[y][x] = L.pal;
    }
  }
  // 山脊高光：每层上边缘 1px 提亮
  for (const L of layers) {
    for (let x = 0; x < w; x++) {
      for (let y = 0; y < h; y++) {
        if (m[y][x] === L.pal && (y === 0 || m[y - 1][x] !== L.pal)) {
          m[y][x] = L.pal === 1 ? 0 : (L.pal === 2 ? 1 : 2);
          break;
        }
      }
    }
  }
  return { m, PAL };
}

/* ============ 4. 斜织缎 / diagonal-satin  186×216 ============ */
function diagonalSatin(w = 186, h = 216) {
  const PAL = PAL256([
    [16, 46, 40],     // 0 墨绿
    [232, 220, 188],  // 1 米黄
    [86, 122, 96],    // 2 中间调
  ]);
  const m = mk(w, h, 0);
  const S = 6;                     // 斜纹步距
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const a = (x + y) % 12;
    const b = (x - y + 1000) % 24;
    if (a < S) {
      m[y][x] = (b < 12) ? 1 : 2;
    } else {
      m[y][x] = 0;
    }
  }
  // 每隔一段插入十字节点（打破单调）
  for (let gy = 0; gy < h; gy += 36) for (let gx = 0; gx < w; gx += 62) {
    for (let dy = -2; dy <= 2; dy++) for (let dx = -2; dx <= 2; dx++) {
      const X = gx + dx, Y = gy + dy;
      if (Math.abs(dx) + Math.abs(dy) <= 2) setp(m, X, Y, 1);
    }
  }
  return { m, PAL };
}

/* ============ 5. 陶环套菱 / terracotta-ring  248×288 ============ */
function terracottaRing(w = 248, h = 288) {
  const PAL = PAL256([
    [70, 42, 34],     // 0 深棕
    [178, 86, 58],    // 1 陶土红
    [222, 194, 154],  // 2 沙
    [242, 234, 216],  // 3 米白
    [140, 64, 48],    // 4 赭
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 72;      // 248/62=4, 288/72=4
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const cx = wrap(x, ux) - ux / 2;
    const cy = wrap(y, uy) - uy / 2;
    const d = Math.abs(cx) * (uy / ux) + Math.abs(cy);
    let c = 0;
    if (d < 5) c = 3;
    else if (d < 9) c = 1;
    else if (d < 13) c = 2;
    else if (d < 19) c = 4;
    else if (d < 24) c = 2;
    else c = 0;
    m[y][x] = c;
  }
  // 角点小花：单元四角点阵，做小菱形点缀
  for (let gy = 0; gy < h; gy += uy) for (let gx = 0; gx < w; gx += ux) {
    for (const [ox, oy] of [[0, 0], [ux / 2, uy / 2]]) {
      const px = gx + ox + ux / 2, py = gy + oy;
      for (let dy = -3; dy <= 3; dy++) for (let dx = -3; dx <= 3; dx++) {
        if (Math.abs(dx) + Math.abs(dy) <= 2) setp(m, px + dx, py + dy, 3);
      }
    }
  }
  return { m, PAL };
}

/* ============ 6. 沙丘流纹 / dune-flow  372×288 ============ */
function duneFlow(w = 372, h = 288) {
  const PAL = PAL256([
    [120, 78, 46],    // 0 深棕
    [168, 116, 68],   // 1 棕
    [206, 160, 104],  // 2 驼
    [232, 200, 152],  // 3 沙
    [246, 228, 198],  // 4 浅沙
  ]);
  const m = mk(w, h, 0);
  const TAU = Math.PI * 2;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const u = x / w, v = y / h;
    let f = Math.sin(TAU * (3 * u + 0.35 * Math.sin(TAU * 2 * v)))
      + 0.72 * Math.sin(TAU * (5 * v + 0.30 * Math.sin(TAU * 3 * u)))
      + 0.45 * Math.sin(TAU * (2 * u + 4 * v));
    f = (f + 2.2) / 4.4;
    let c = Math.min(4, Math.max(0, Math.floor(f * 5)));
    m[y][x] = c;
  }
  return { m, PAL };
}

/* ============ 出图 ============ */
const ITEMS = [
  { key: 'S001', slug: 'neon-circuit', zh: '夜市电路', en: 'Neon Circuit', family: 'Midnight Neon', gen: neonCircuit },
  { key: 'S002', slug: 'interference', zh: '干涉涟漪', en: 'Interference Ripples', family: 'Midnight Neon', gen: interference },
  { key: 'S003', slug: 'layered-ridge', zh: '远山层叠', en: 'Layered Ridge', family: 'Nordic Calm', gen: layeredRidge },
  { key: 'S004', slug: 'diagonal-satin', zh: '斜织缎', en: 'Diagonal Satin', family: 'Nordic Calm', gen: diagonalSatin },
  { key: 'S005', slug: 'terracotta-ring', zh: '陶环套菱', en: 'Terracotta Rings', family: 'Terracotta', gen: terracottaRing },
  { key: 'S006', slug: 'dune-flow', zh: '沙丘流纹', en: 'Dune Flow', family: 'Terracotta', gen: duneFlow },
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
