/* 商城首批样张 v2（6 款，3 系列）
 * v2 修正：全部改为「单元 motif + 地纹」结构，四边（上下左右）都周期连续
 * 尺寸：宽整除 2976（248/372），高为 72 的倍数或整圈可对齐
 */
import fs from 'node:fs';
import { mk, setp, rect, line, wrap, writeBMP8, previewPNG, stats } from './lib_mall.mjs';

const OUT = 'E:/TLLOS-CMS/pattern-shop/v2';
fs.mkdirSync(OUT + '/bmp', { recursive: true });
fs.mkdirSync(OUT + '/png', { recursive: true });

const P = (arr) => { const p = new Array(256).fill([0, 0, 0]); arr.forEach((c, i) => p[i] = c); return p; };

/* ---------- 1. 霓虹电路 / neon-circuit  248×288  单元 62×72 ---------- */
function neonCircuit(w = 248, h = 288) {
  const PAL = P([
    [9, 11, 18],     // 0 底
    [0, 208, 238],   // 1 青
    [150, 246, 255], // 2 亮青
    [236, 246, 255], // 3 焊点白
    [228, 52, 150],  // 4 品红
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 72, cx = ux / 2, cy = uy / 2;
  const R = 17;               // 八边形半径
  const W2 = 3;               // 线宽

  for (let gy = 0; gy < h; gy += uy) for (let gx = 0; gx < w; gx += ux) {
    // 八边形环（切比雪夫距离 12..17 之间为环）
    for (let ly = 0; ly < uy; ly++) for (let lx = 0; lx < ux; lx++) {
      const dx = Math.abs(lx - cx), dy = Math.abs(ly - cy);
      const d = Math.max(dx, dy) + Math.min(dx, dy) * 0.414;  // 近似八角
      if (d >= R - W2 && d <= R) setp(m, gx + lx, gy + ly, 2);
      else if (d >= R - W2 - 2 && d < R - W2) setp(m, gx + lx, gy + ly, 1);
    }
    // 四向辐射线（到单元边界中点，跨单元自然相接）
    for (let t = 0; t < cy - R; t++) for (let o = -1; o <= 1; o++) {
      setp(m, gx + cx + o, gy + cy - R - t, 1);   // 上
      setp(m, gx + cx + o, gy + cy + R + t, 1);   // 下
      setp(m, gx + cx - R - t, gy + cy + o, 1);   // 左
      setp(m, gx + cx + R + t, gy + cy + o, 1);   // 右
    }
    // 45° 斜引线（从八角斜角到单元四角）
    for (let t = 0; t < 10; t++) {
      setp(m, gx + cx + R * 0.72 + t, gy + cy + R * 0.72 + t, 4);
      setp(m, gx + cx - R * 0.72 - t, gy + cy - R * 0.72 - t, 4);
      setp(m, gx + cx + R * 0.72 + t, gy + cy - R * 0.72 - t, 4);
      setp(m, gx + cx - R * 0.72 - t, gy + cy + R * 0.72 + t, 4);
    }
    // 焊盘：单元四角 3×3（拼成 6×6）+ 中心小方
    for (let a = -1; a <= 1; a++) for (let b = -1; b <= 1; b++) {
      setp(m, gx + a, gy + b, 3);
      setp(m, gx + ux + a, gy + b, 3);
      setp(m, gx + a, gy + uy + b, 3);
      setp(m, gx + ux + a, gy + uy + b, 3);
    }
    // 八边形内侧高光
    for (let ly = 0; ly < uy; ly++) for (let lx = 0; lx < ux; lx++) {
      const dx = Math.abs(lx - cx), dy = Math.abs(ly - cy);
      const d = Math.max(dx, dy) + Math.min(dx, dy) * 0.414;
      if (d < R - W2 - 2 && d > 2 && (Math.abs(dx) < 2 || Math.abs(dy) < 2)) setp(m, gx + lx, gy + ly, 4);
    }
  }
  return { m, PAL };
}

/* ---------- 2. 光栅脉冲 / pulse-grid  248×288  周期 124×144 ---------- */
function pulseGrid(w = 248, h = 288) {
  const PAL = P([
    [7, 8, 13],      // 0 底
    [24, 28, 48],    // 1 暗条
    [38, 46, 78],    // 2 亮条
    [0, 228, 252],   // 3 脉冲青
    [245, 250, 255], // 4 高光
  ]);
  const m = mk(w, h, 0);
  const TAU = Math.PI * 2;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const band = Math.floor((x % 8) / 2) % 2;           // 每 8px 亮暗交替
    m[y][x] = band ? 2 : 1;
    const phase = (y % 144);
    const wave = 72 + 46 * Math.sin(TAU * x / 124);
    const d = Math.abs(phase - wave);
    if (d < 7) m[y][x] = 3;
    else if (d < 4) m[y][x] = 4;
    // 竖直细亮线，每 124 一根
    if ((x % 124) < 1) m[y][x] = 3;
  }
  return { m, PAL };
}

/* ---------- 3. 远山带 / ridge-band  248×288  横向周期 124 ---------- */
function ridgeBand(w = 248, h = 288) {
  const PAL = P([
    [238, 234, 224], // 0 天
    [176, 188, 200], // 1 远山
    [96, 118, 140],  // 2 中山
    [38, 50, 66],    // 3 近山
  ]);
  const m = mk(w, h, 0);
  const TAU = Math.PI * 2;
  for (let x = 0; x < w; x++) {
    const base = 120 + 52 * Math.sin(TAU * x / 124) + 18 * Math.sin(TAU * x / 62 + 1.1);
    for (let y = 0; y < h; y++) {
      const d = ((y - base) % h + h) % h;      // 以次带方式环绕，纵向必然连续
      if (d < 26) m[y][x] = 3;
      else if (d < 56) m[y][x] = 2;
      else if (d < 84) m[y][x] = 1;
      else m[y][x] = 0;
    }
  }
  // 带内细分层线（沿山形，1px 亮线，提升层次）
  for (let x = 0; x < w; x++) {
    const base = 120 + 52 * Math.sin(TAU * x / 124) + 18 * Math.sin(TAU * x / 62 + 1.1);
    for (const off of [10, 40, 70]) {
      const y = Math.round(base + off);
      const yy = ((y % h) + h) % h;
      m[yy][x] = m[yy][x] === 0 ? 1 : 0;
    }
  }
  return { m, PAL };
}

/* ---------- 4. 人字纹 / herringbone  248×216 ---------- */
function herringbone(w = 248, h = 216) {
  const PAL = P([
    [18, 48, 42],    // 0 墨绿
    [228, 216, 184], // 1 米黄
    [64, 100, 84],   // 2 中绿
  ]);
  const m = mk(w, h, 0);
  const fold = 124;                        // 248 = 2×124，折叠周期
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const u = x % fold;
    const k = u <= fold / 2 ? u : fold - u;   // 0..62 往返
    const s = (k + y) % 8;
    let c = s < 4 ? 1 : 0;
    // 每 4 条加一条中绿过渡，出织物质感
    if (s === 3 || s === 7) c = 2;
    // 32 高一档的明暗节奏（216 = 32×6.75 → 用 24，216%24=0）
    if ((y % 24) < 2) c = c === 0 ? 2 : 0;
    m[y][x] = c;
  }
  return { m, PAL };
}

/* ---------- 5. 陶菱满铺 / terracotta-lattice  248×288  单元 62×48 ---------- */
function terracottaLattice(w = 248, h = 288) {
  const PAL = P([
    [60, 36, 28],    // 0 深棕
    [176, 84, 56],   // 1 陶红
    [220, 192, 152], // 2 沙
    [241, 233, 215], // 3 米白
    [138, 64, 46],   // 4 赭
  ]);
  const m = mk(w, h, 0);
  const ux = 62, uy = 48;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const lx = ((x % ux) + ux) % ux - ux / 2;
    const ly = ((y % uy) + uy) % uy - uy / 2;
    const d = Math.abs(lx) / (ux / 2) + Math.abs(ly) / (uy / 2);   // 归一化 L1 → 菱形
    let c;
    if (d < 0.16) c = 3;
    else if (d < 0.34) c = 1;
    else if (d < 0.50) c = 2;
    else if (d < 0.70) c = 4;
    else if (d < 0.88) c = 2;
    else c = 0;
    m[y][x] = c;
  }
  // 地花：单元交错处小十字（每 ux/2, uy/2 一组，落点在菱形间隙）
  for (let gy = 0; gy < h; gy += uy / 2) for (let gx = 0; gx < w; gx += ux / 2) {
    if (((gx / (ux / 2)) + (gy / (uy / 2))) % 2 !== 0) continue;
    for (let d = -1; d <= 1; d++) { setp(m, gx + d, gy, 3); setp(m, gx, gy + d, 3); }
  }
  return { m, PAL };
}

/* ---------- 6. 沙丘波纹 / dune-wave  372×288  横向周期 372 ---------- */
function duneWave(w = 372, h = 288) {
  const PAL = P([
    [92, 56, 36],
    [132, 84, 54],
    [178, 126, 78],
    [216, 174, 122],
    [242, 224, 192],
  ]);
  const m = mk(w, h, 0);
  const TAU = Math.PI * 2;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    const f = y + 15 * Math.sin(TAU * x / 186) + 6 * Math.sin(TAU * x / 62 + 0.7);
    const band = Math.floor((((f % h) + h) % h) / (h / 5));
    m[y][x] = Math.min(4, band);
  }
  return { m, PAL };
}

/* ---------- 出图 ---------- */
const ITEMS = [
  { key: 'S001', slug: 'neon-circuit', zh: '霓虹电路', en: 'Neon Circuit', family: 'Midnight Neon', gen: neonCircuit },
  { key: 'S002', slug: 'pulse-grid', zh: '光栅脉冲', en: 'Pulse Grid', family: 'Midnight Neon', gen: pulseGrid },
  { key: 'S003', slug: 'ridge-band', zh: '远山横带', en: 'Ridge Band', family: 'Nordic Calm', gen: ridgeBand },
  { key: 'S004', slug: 'herringbone', zh: '人字织纹', en: 'Herringbone', family: 'Nordic Calm', gen: herringbone },
  { key: 'S005', slug: 'terracotta-lattice', zh: '陶菱满铺', en: 'Terracotta Lattice', family: 'Terracotta', gen: terracottaLattice },
  { key: 'S006', slug: 'dune-wave', zh: '沙丘波纹', en: 'Dune Wave', family: 'Terracotta', gen: duneWave },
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
