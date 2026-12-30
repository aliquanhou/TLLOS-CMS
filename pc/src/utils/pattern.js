/** 图案商城通用工具 */
import i18n from '@/locales'

/** 图片版本串：跟构建号走，发版就换 URL，避免浏览器把旧封面（含旧水印）缓存 7 天 */
const IMG_VER = typeof __BUILD_ID__ !== 'undefined' ? __BUILD_ID__ : '1'
const withVer = (u) => (!u || u === '/placeholder.svg' ? u : u + (u.includes('?') ? '&' : '?') + 'v=' + IMG_VER)

/** 把后端返回的相对路径拼成当前域名下的绝对地址（不带版本串，派生图要在此基础上改名） */
const baseImageUrl = (input) => {
  let img = input
  if (input && typeof input === 'object') {
    const p = input
    img = p.main_image || p.image || p.cover_image || (Array.isArray(p.images) ? p.images[0] : '') || ''
  }
  if (!img) return '/placeholder.svg'
  if (typeof img === 'string' && img.startsWith('http')) return img
  return location.origin + (String(img).startsWith('/') ? '' : '/') + img
}

export const imageUrl = (input) => withVer(baseImageUrl(input))

/**
 * 图片加载失败的统一兜底（绑到 <img @error>）。
 * 派生图（-t / -tile）是异步生成的，新上架花型可能还没生成，
 * 直接显示破图会让整屏卡片看起来全挂，所以按 缩略图 → 原图 → 占位图 逐级退。
 */
export const onImgError = (e) => {
  const el = e && e.target
  if (!el) return
  const cur = el.getAttribute('src') || ''
  if (/-(t|tile)\.jpg/.test(cur)) {
    el.setAttribute('src', cur.replace(/-(t|tile)\.jpg/, '.jpg'))
    return
  }
  if (!cur.includes('placeholder.svg')) el.setAttribute('src', '/placeholder.svg')
}

/** 列表/瀑布流用的缩略图（同一张预览的 420px 版本，省流量） */
export const thumbUrl = (input) => {
  const full = baseImageUrl(input)
  if (!full || full === '/placeholder.svg') return full
  // .../20261221-wm/j021.jpg -> .../20261221-wm/j021-t.jpg
  return withVer(full.replace(/\/([^/]+)\.jpg$/, '/$1-t.jpg'))
}

/** 详情页「循环平铺」用的严格周期图：j021.jpg -> j021-tile.jpg
 *  这张图不旋转、不等比拉伸错位，可以 CSS repeat 铺满容器而不露缝 */
export const tileUrl = (input) => {
  const full = baseImageUrl(input)
  if (!full || full === '/placeholder.svg') return full
  const name = full.split('/').pop()
  const base = name.replace(/\.jpe?g$/i, '').replace(/-t$/, '')
  return withVer(full.replace(/[^/]+$/, base + '-tile.jpg'))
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
  if (specs.colors) parts.push(i18n.global.t('product.colorUnit', { n: specs.colors }))
  if (specs.format) parts.push(specs.format)
  return parts.join(sep)
}

export const shortSpec = (specs) => {
  if (!specs) return 'BMP 原文件'
  const parts = []
  if (specs.width && specs.height) parts.push(`${specs.width}×${specs.height}`)
  if (specs.colors) parts.push(i18n.global.t('product.colorUnitShort', { n: specs.colors }))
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

/**
 * 币种：中文界面按人民币原价显示，其它语言界面按美元换算显示。
 * 汇率与后端 ShareCardService::USD_RATE 必须一致，改一处要同步改另一处。
 * 注意：只换「商品标价」的显示；订单/支付/优惠券那些是真实人民币结算金额，
 * 一律保持 ¥，避免客户看到 $ 却按人民币扣款。
 */
export const USD_RATE = typeof __USD_RATE__ !== 'undefined' ? Number(__USD_RATE__) : 7.2

const isCny = () => String(i18n.global.locale.value || 'zh').startsWith('zh')

/** 当前界面语言的货币符号 */
export const currencySymbol = () => (isCny() ? '¥' : '$')

/** 1 元这种整数价显示为 1，非整数保留两位；外币一律两位 */
export const priceText = (v) => {
  const n = Number(v || 0)
  if (!isCny()) {
    return (n / USD_RATE).toFixed(2)
  }
  return Number.isInteger(n) ? String(n) : n.toFixed(2)
}

/** 带符号的价格：¥19 / $2.64 */
export const money = (v) => currencySymbol() + priceText(v)

export const formatDate = (v) => {
  if (!v) return '—'
  const d = new Date(String(v).replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return String(v).slice(0, 10)
  const p = (x) => String(x).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}
