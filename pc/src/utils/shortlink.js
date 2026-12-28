// 分享短链：把商品/分类 id 编成 base62，配合后端 /s/{code} 做 302。
// 目的就一个——发出去是一串短地址，复制到微信、QQ 里不会被截断、也不像乱码。

const CHARS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'

export function encodeId(num) {
  let n = Number(num) || 0
  if (n <= 0) return '0'
  let out = ''
  while (n > 0) {
    out = CHARS[n % 62] + out
    n = Math.floor(n / 62)
  }
  return out
}

// 分享出去统一用主域，不带语言前缀，避免对方打开落到 /en/ 或 /ja/
export const SHARE_ORIGIN = 'https://shop.tllos.com'

export const shortPattern = (id) => `${SHARE_ORIGIN}/s/p${encodeId(id)}`
export const shortCategory = (id) => `${SHARE_ORIGIN}/s/c${encodeId(id)}`
export const shortHome = () => `${SHARE_ORIGIN}/s/h`
