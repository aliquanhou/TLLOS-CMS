/** 图案商城通用工具 */

/** 把后端返回的相对路径拼成当前域名下的绝对地址 */
export const imageUrl = (input) => {
  let img = input
  if (input && typeof input === 'object') {
    const p = input
    img = p.main_image || p.image || p.cover_image || (Array.isArray(p.images) ? p.images[0] : '') || ''
  }
  if (!img) return '/placeholder.svg'
  if (typeof img === 'string' && img.startsWith('http')) return img
  return location.origin + (String(img).startsWith('/') ? '' : '/') + img
}

/** 列表/瀑布流用的缩略图（同一张预览的 420px 版本，省流量） */
export const thumbUrl = (input) => {
  const full = imageUrl(input)
  if (!full || full === '/placeholder.svg') return full
  // .../20261221-wm/j021.jpg -> .../20261221-wm/j021-t.jpg
  return full.replace(/\/([^/]+)\.jpg$/, '/$1-t.jpg')
}

/** 详情页「循环平铺」用的严格周期图：j021.jpg -> j021-tile.jpg
 *  这张图不旋转、不等比拉伸错位，可以 CSS repeat 铺满容器而不露缝 */
export const tileUrl = (input) => {
  const full = imageUrl(input)
  if (!full || full === '/placeholder.svg') return full
  const name = full.split('/').pop()
  const base = name.replace(/\.jpe?g$/i, '').replace(/-t$/, '')
  return full.replace(/[^/]+$/, base + '-tile.jpg')
}

/** 从商品名里取编号 J001 */
export const patternNo = (name) => {
  const m = String(name || '').match(/J\s*\d{1,4}/i)
  return m ? m[0].replace(/\s+/g, '').toUpperCase() : ''
}

/** 参数文本：92×91 px · 8 bit · 256 色 · BMP */
export const specText = (specs, sep = ' · ') => {
  if (!specs) return ''
  const parts = []
  if (specs.width && specs.height) parts.push(`${specs.width}×${specs.height} px`)
  if (specs.bits) parts.push(`${specs.bits} bit`)
  if (specs.colors) parts.push(`${specs.colors} 色`)
  if (specs.format) parts.push(specs.format)
  return parts.join(sep)
}

export const shortSpec = (specs) => {
  if (!specs) return 'BMP 原文件'
  const parts = []
  if (specs.width && specs.height) parts.push(`${specs.width}×${specs.height}`)
  if (specs.colors) parts.push(`${specs.colors}色`)
  else if (specs.bits) parts.push(`${specs.bits}bit`)
  parts.push(specs.format || 'BMP')
  return parts.join(' · ')
}

export const formatBytes = (bytes) => {
  const n = Number(bytes || 0)
  if (!n) return '—'
  if (n < 1024) return n + ' B'
  if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KB'
  return (n / 1024 / 1024).toFixed(2) + ' MB'
}

/** 1 元这种整数价显示为 1，非整数保留两位 */
export const priceText = (v) => {
  const n = Number(v || 0)
  return Number.isInteger(n) ? String(n) : n.toFixed(2)
}

export const formatDate = (v) => {
  if (!v) return '—'
  const d = new Date(String(v).replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return String(v).slice(0, 10)
  const p = (x) => String(x).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}
