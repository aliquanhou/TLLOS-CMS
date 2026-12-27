/* 商城图案生成底座：8bit BMP 写出 + PNG 预览 + 环绕绘制工具
 * 尺寸口径：花宽取 2976 的因数（124/186/248/372/496...），花高取 72 的倍数（72/144/216/288/360/432）
 * 目的：图案可在整圈 2976 针无缝平铺，无封边缝
 */
import fs from 'node:fs';
import zlib from 'node:zlib';

/* ---------- 矩阵 ---------- */
export const mk = (w, h, c = 0) => Array.from({ length: h }, () => new Array(w).fill(c));
export const wrap = (v, n) => ((v % n) + n) % n;
export const setp = (m, x, y, c) => {
  const h = m.length, w = m[0].length;
  m[wrap(Math.round(y), h)][wrap(Math.round(x), w)] = c;
};
export const getp = (m, x, y) => {
  const h = m.length, w = m[0].length;
  return m[wrap(y, h)][wrap(x, w)];
};
export const rect = (m, x0, y0, w, h, c) => {
  for (let y = y0; y < y0 + h; y++) for (let x = x0; x < x0 + w; x++) setp(m, x, y, c);
};
export const line = (m, x0, y0, x1, y1, c) => {
  const dx = Math.abs(x1 - x0), dy = Math.abs(y1 - y0);
  const sx = x0 < x1 ? 1 : -1, sy = y0 < y1 ? 1 : -1;
  let err = dx - dy, x = x0, y = y0, guard = 0;
  for (;;) {
    setp(m, x, y, c);
    if ((x === x1 && y === y1) || guard++ > 100000) break;
    const e2 = 2 * err;
    if (e2 > -dy) { err -= dy; x += sx; }
    if (e2 < dx) { err += dx; y += sy; }
  }
};
/* 只在指定底色上膨胀（笔画变粗一圈，避免压掉其他色层） */
export function dilateOn(m, target, onlyOn, grow = 1) {
  const h = m.length, w = m[0].length;
  let cur = m.map(r => r.slice());
  const isOnly = v => (Array.isArray(onlyOn) ? onlyOn.includes(v) : v === onlyOn);
  for (let g = 0; g < grow; g++) {
    const out = cur.map(r => r.slice());
    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
      if (cur[y][x] !== target) continue;
      for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
        const yy = wrap(y + dy, h), xx = wrap(x + dx, w);
        if (isOnly(out[yy][xx])) out[yy][xx] = target;
      }
    }
    cur = out;
  }
  return cur;
}
/* 邻域混色（给亮部加一圈暗晕，出辉光） */
export function bloomOn(m, src, halo, onlyOn, radius = 1) {
  const h = m.length, w = m[0].length;
  const out = m.map(r => r.slice());
  const isOnly = v => (Array.isArray(onlyOn) ? onlyOn.includes(v) : v === onlyOn);
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    if (m[y][x] !== src) continue;
    for (let dy = -radius; dy <= radius; dy++) for (let dx = -radius; dx <= radius; dx++) {
      if (!dx && !dy) continue;
      const yy = wrap(y + dy, h), xx = wrap(x + dx, w);
      if (isOnly(out[yy][xx])) out[yy][xx] = halo;
    }
  }
  return out;
}

/* ---------- PNG 预览（真彩，最近邻放大 + n×n 平铺） ---------- */
function crc32(buf) {
  let c, crc = 0xffffffff;
  for (let n = 0; n < buf.length; n++) {
    c = (crc ^ buf[n]) & 0xff;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    crc = (crc >>> 8) ^ c;
  }
  return (crc ^ 0xffffffff) >>> 0;
}
function chunk(type, data) {
  const len = Buffer.alloc(4); len.writeUInt32BE(data.length);
  const td = Buffer.concat([Buffer.from(type, 'ascii'), data]);
  const crc = Buffer.alloc(4); crc.writeUInt32BE(crc32(td));
  return Buffer.concat([len, td, crc]);
}
export function writePNG(file, w, h, rgb) {
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(w, 0); ihdr.writeUInt32BE(h, 4);
  ihdr[8] = 8; ihdr[9] = 2;
  const raw = Buffer.alloc((w * 3 + 1) * h);
  for (let y = 0; y < h; y++) {
    raw[y * (w * 3 + 1)] = 0;
    rgb.copy(raw, y * (w * 3 + 1) + 1, y * w * 3, (y + 1) * w * 3);
  }
  fs.writeFileSync(file, Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk('IHDR', ihdr), chunk('IDAT', zlib.deflateSync(raw, { level: 9 })), chunk('IEND', Buffer.alloc(0)),
  ]));
}
export function previewPNG(file, m, pal, scale = 3, rep = 2) {
  const h = m.length, w = m[0].length;
  const W2 = w * scale * rep, H2 = h * scale * rep;
  const rgb = Buffer.alloc(W2 * H2 * 3);
  for (let y = 0; y < H2; y++) for (let x = 0; x < W2; x++) {
    const v = m[Math.floor(y / scale) % h][Math.floor(x / scale) % w];
    const c = pal[v] || [255, 0, 255];
    const i = (y * W2 + x) * 3;
    rgb[i] = c[0]; rgb[i + 1] = c[1]; rgb[i + 2] = c[2];
  }
  writePNG(file, W2, H2, rgb);
}

/* ---------- 8bit 索引 BMP ---------- */
export function writeBMP8(file, w, h, m, pal) {
  const stride = Math.ceil(w / 4) * 4;
  const offBits = 14 + 40 + 1024;
  const imgSize = stride * h;
  const buf = Buffer.alloc(offBits + imgSize);
  buf.write('BM', 0, 2, 'ascii');
  buf.writeUInt32LE(buf.length, 2);
  buf.writeUInt32LE(offBits, 10);
  buf.writeUInt32LE(40, 14);
  buf.writeInt32LE(w, 18);
  buf.writeInt32LE(h, 22);
  buf.writeUInt16LE(1, 26);
  buf.writeUInt16LE(8, 28);
  buf.writeUInt32LE(imgSize, 34);
  buf.writeInt32LE(2835, 38);
  buf.writeInt32LE(2835, 42);
  buf.writeUInt32LE(256, 46);
  for (let i = 0; i < 256; i++) {
    const c = pal[i] || [0, 0, 0];
    const o = 54 + i * 4;
    buf[o] = c[2]; buf[o + 1] = c[1]; buf[o + 2] = c[0]; buf[o + 3] = 0;
  }
  for (let y = 0; y < h; y++) {
    const srcY = h - 1 - y;
    const base = offBits + y * stride;
    for (let x = 0; x < w; x++) buf[base + x] = m[srcY][x] & 0xff;
  }
  fs.writeFileSync(file, buf);
  return buf.length;
}

/* ---------- 工具 ---------- */
export const mulberry32 = seed => () => {
  seed |= 0; seed = (seed + 0x6d2b79f5) | 0;
  let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
  t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
  return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};
export function stats(m) {
  const h = m.length, w = m[0].length;
  const cnt = {};
  for (const row of m) for (const v of row) cnt[v] = (cnt[v] || 0) + 1;
  const n = w * h;
  const sorted = Object.entries(cnt).sort((a, b) => b[1] - a[1]);
  return {
    w, h, colors: Object.keys(cnt).length,
    dominant: sorted[0][1] / n,
    dist: sorted.map(([k, v]) => `${k}:${(v / n * 100).toFixed(1)}%`).join(' '),
  };
}
