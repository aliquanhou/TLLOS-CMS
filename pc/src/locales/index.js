import { createI18n } from 'vue-i18n'
import zh from './zh'
import en from './en'
import shareTw from './share-tw'

// 语言判定（三层，按优先级）：
//   1) URL 前缀 /en/… /ja/… —— 分享链接、搜索引擎收录用，一打开就是该语言
//   2) 站点默认语言 —— 后台「设置 → 语言」里配的默认语言，由 /api/v1/site/i18n 下发
//   3) 兜底中文
// 无前缀访问一律按「站点默认语言」渲染，而不是「这台设备上次选过的语言」：
// 同一个 URL 对不同访客返回不同语言，会让整页缓存和搜索引擎收录都失真。
const pathMatch = typeof window !== 'undefined' ? /^\/([a-z]{2}(?:-[a-z]{2,4})?)(\/|$)/.exec(window.location.pathname) : null
const pathLocale = pathMatch ? pathMatch[1] : null

/* ---------- 跨站语言同步 ----------
   shop.tllos.com 与 bmp.tllos.com（CAD）是两个子域，localStorage 不互通。
   两边都用 .tllos.com 下的 cookie 记语言选择：任一站点选过，另一个站点
   打开就是同一种语言。CAD 端同时认 ?lang= 参数，所以从商城跳过去时
   直接带参，双保险。 */
const LANG_COOKIE = 'tllos_lang'

function readLangCookie() {
  if (typeof document === 'undefined' || !document.cookie) return ''
  const m = document.cookie.match(new RegExp('(?:^|;\\s*)' + LANG_COOKIE + '=([^;]*)'))
  return m ? decodeURIComponent(m[1]) : ''
}

export function writeLangCookie(code) {
  if (typeof document === 'undefined' || !code) return
  try {
    const host = location.hostname
    // 根域共享（.tllos.com）；本地 / IP 访问不能设 domain，否则浏览器直接丢弃
    const domain = /(^|\.)tllos\.com$/i.test(host) ? ';domain=.tllos.com' : ''
    const secure = location.protocol === 'https:' ? ';secure' : ''
    document.cookie =
      LANG_COOKIE + '=' + encodeURIComponent(code) +
      ';path=/;max-age=31536000;samesite=lax' + domain + secure
  } catch (e) {
    // 隐私模式或第三方上下文禁写，忽略
  }
}

/** 把各种来源的语言标识收敛成本站 code：zh-CN→zh，zh-TW→zh-tw，en-US→en */
export function normalizeLang(v) {
  const s = String(v || '').trim().toLowerCase().replace(/_/g, '-')
  if (!s) return ''
  if (s === 'zh' || s === 'zh-cn' || s === 'cn' || s === 'zh-hans' || s === 'zh-sg') return 'zh'
  if (s === 'zh-tw' || s === 'zh-hk' || s === 'zh-mo' || s === 'zh-hant' || s === 'tw') return 'zh-tw'
  return s.split('-')[0]
}

/** 本站 code → CAD 端语言 id（CAD 用 zh-CN / zh-TW 这种大小写形式） */
export function langForBmp(code) {
  if (code === 'zh') return 'zh-CN'
  if (code === 'zh-tw') return 'zh-TW'
  return code
}

function localeFromQuery() {
  if (typeof window === 'undefined') return ''
  try {
    return new URLSearchParams(window.location.search).get('lang') || ''
  } catch (e) {
    return ''
  }
}

const i18n = createI18n({
  legacy: false,
  locale: pathLocale || 'zh',
  fallbackLocale: ['en', 'zh'],
  messages: { zh, en }
})

// 站点默认语言的短码（zh / en / ja …）：URL 前缀策略按它决定——
// 默认语言无前缀，其它语言带前缀，这样老链接不动、外语站又能被独立收录。
let siteDefaultCode = 'zh'

// 本站启用的语言：[{code, locale, native, direction}]，由 /site/i18n 下发
let available = [
  { code: 'zh', locale: 'zh_CN', native: '简体中文', direction: 'ltr' },
  { code: 'en', locale: 'en', native: 'English', direction: 'ltr' }
]

export function getSiteDefaultCode() {
  return siteDefaultCode
}

/** 本站启用的语言清单（语言切换器用） */
export function availableLocales() {
  return available
}

/** 某语言在 URL 上的前缀（默认语言返回空串） */
export function localePrefix(code) {
  return code === siteDefaultCode ? '' : '/' + code
}

/** 下一个要切到的语言（按后台排序循环） */
export function nextLocale(current) {
  const codes = available.map((l) => l.code)
  if (codes.length <= 1) return current
  const i = codes.indexOf(current)
  return codes[(i + 1) % codes.length]
}

/** 前端短码 → 语言包 locale（zh → zh_CN，zh-tw → zh_TW） */
function packLocaleOf(code) {
  if (code === 'zh') return 'zh_CN'
  if (code === 'zh-tw') return 'zh_TW'
  return code
}

/**
 * 注册一种语言。
 * 语言包模块按语义 key 存词条（nav.library 这种），英文已全量，
 * 所以新语言先用英文骨架撑着，再由 po/{locale}/site.po 逐条覆盖——
 * 这样「刚加的语言」也不会白屏或满屏中文。
 */
function ensureLocale(code) {
  if (i18n.global.availableLocales.includes(code)) return
  const skeleton = code === 'zh' ? zh : en
  i18n.global.setLocaleMessage(code, JSON.parse(JSON.stringify(skeleton)))
  // 繁体骨架是英文，新功能不补会掉成英文；只补「分享」这一段，不动整份 zh_TW 语言包
  if (code === 'zh-tw') {
    i18n.global.mergeLocaleMessage(code, JSON.parse(JSON.stringify(shareTw)))
  }
}

function applyLocale(code) {
  const next = code || 'zh'
  ensureLocale(next)
  i18n.global.locale.value = next
  if (typeof document !== 'undefined') {
    document.documentElement.lang = langForBmp(next)
    const meta = available.find((l) => l.code === next)
    document.documentElement.dir = meta && meta.direction === 'rtl' ? 'rtl' : 'ltr'
  }
  try {
    localStorage.setItem('tllos_locale', next)
  } catch (e) {
    // 隐私模式可能禁写，忽略即可
  }
  // 注意：这里不再写根域 cookie。
  // 浏览某语言的页面 ≠ 用户选了这门语言：从搜索结果点进 /en/… 的英文用户，
  // 不能因此被钉成英文（回头访问中文链接会被 cookie 带到英文页）。
  // cookie 只由「语言切换器」显式写入（见 PcLayout.pickLang），代表用户的真实选择。
  return next
}

if (typeof document !== 'undefined') {
  document.documentElement.lang = pathLocale === 'en' ? 'en' : 'zh-CN'
}

/** 挂载前调用：确定本次访问的语言，返回最终 locale */
export async function bootstrapLocale() {
  // 站点语言配置决定「哪种语言不带前缀」，必须最先拿到
  const site = await fetchSiteI18n()
  siteDefaultCode = site.defaultCode
  if (site.languages.length > 0) available = site.languages

  // 优先级：URL 语言前缀 > ?lang= > .tllos.com cookie > 站点默认语言
  //   前缀 /en/ 是显式语言（分享链接、搜索引擎收录用），永远最优先；
  //   ?lang= 是跨站跳转带过来的（CAD 那边跳回来时就靠它）；
  //   cookie 是用户在任一子站手动选过语言后留下的记录，两端共享。
  // 只认已启用的语言：后台关掉的语言即使 cookie 里还留着也不能用，
  // 否则会拿英文骨架渲染出半英半中的页面。
  const enabled = available.map((l) => l.code)
  const pick = (...candidates) => {
    for (const c of candidates) {
      const n = normalizeLang(c)
      if (n && enabled.includes(n)) return n
    }
    return siteDefaultCode
  }
  const code = pick(pathLocale, localeFromQuery())
  const applied = applyLocale(code)

  // 无 URL 语言信号（既没前缀、也没 ?lang=）时，看用户是否在语言切换器里
  // 明确选过别的语言（根域 cookie）。选过就跳到该语言的规范前缀地址：
  // 语言永远由 URL 决定，cookie 只负责「把你送到该去的那条 URL」，
  // 绝不就地换语言渲染——否则同一 URL 对不同访客返回不同语言，收录必失真。
  if (!pathLocale && !localeFromQuery()) {
    const preferred = pick(readLangCookie())
    const path = typeof window !== 'undefined' ? window.location.pathname : ''
    if (preferred !== siteDefaultCode && path && path !== '/') {
      window.location.replace('/' + preferred + path + window.location.search)
      return preferred
    }
  }

  // 再从语言包模块取这一语言的 site 域词条，覆盖内置文案。
  // 改词条只需改服务器 PO，不必重新发前端包；接口不可用时内置文案照常工作。
  await loadSitePack(applied)

  return applied
}

/** 站点语言配置；接口不可用时按「只有中文」处理 */
async function fetchSiteI18n() {
  try {
    const res = await fetch(`/api/v1/site/i18n?b=${__BUILD_ID__}`, { headers: { Accept: 'application/json' } })
    if (res.ok) {
      const json = await res.json()
      const data = json?.data || {}
      const languages = Array.isArray(data.languages) ? data.languages : []
      return {
        defaultCode: data.default_code === undefined ? 'zh' : String(data.default_code || 'zh'),
        languages: languages
          .filter((l) => l && l.code)
          .map((l) => ({
            code: String(l.code),
            locale: String(l.locale || l.code),
            native: String(l.native || l.name || l.code),
            direction: l.direction === 'rtl' ? 'rtl' : 'ltr'
          }))
      }
    }
  } catch (e) {
    // 接口不可用就按中文渲染，不白屏
  }
  return { defaultCode: 'zh', languages: [] }
}

/** 把扁平 key（a.b.c）展开成 vue-i18n 需要的嵌套结构 */
function unflatten(flat) {
  const out = {}
  for (const [k, v] of Object.entries(flat)) {
    const parts = k.split('.')
    let cur = out
    for (let i = 0; i < parts.length - 1; i++) {
      if (!cur[parts[i]] || typeof cur[parts[i]] !== 'object') cur[parts[i]] = {}
      cur = cur[parts[i]]
    }
    cur[parts[parts.length - 1]] = v
  }
  return out
}

function deepMerge(base, over) {
  const out = { ...base }
  for (const [k, v] of Object.entries(over)) {
    if (v && typeof v === 'object' && !Array.isArray(v) && out[k] && typeof out[k] === 'object') {
      out[k] = deepMerge(out[k], v)
    } else {
      out[k] = v
    }
  }
  return out
}

async function loadSitePack(code) {
  const packLocale = packLocaleOf(code)
  try {
    const res = await fetch(`/api/v1/i18n/${packLocale}/site?b=${__BUILD_ID__}`, { headers: { Accept: 'application/json' } })
    if (!res.ok) return 0
    const json = await res.json()
    const flat = json?.data?.messages
    if (!flat || typeof flat !== 'object') return 0
    const base = i18n.global.getLocaleMessage(code) || {}
    i18n.global.setLocaleMessage(code, deepMerge(base, unflatten(flat)))
    return Object.keys(flat).length
  } catch (e) {
    return 0
  }
}

// 供设置页等需要动态补词条的地方使用
export { loadSitePack }

export default i18n
