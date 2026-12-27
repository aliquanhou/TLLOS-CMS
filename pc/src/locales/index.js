import { createI18n } from 'vue-i18n'
import zh from './zh'
import en from './en'

// 语言判定（三层，按优先级）：
//   1) URL 前缀 /en/… /ja/… —— 分享链接、搜索引擎收录用，一打开就是该语言
//   2) 站点默认语言 —— 后台「设置 → 语言」里配的默认语言，由 /api/v1/site/i18n 下发
//   3) 兜底中文
// 无前缀访问一律按「站点默认语言」渲染，而不是「这台设备上次选过的语言」：
// 同一个 URL 对不同访客返回不同语言，会让整页缓存和搜索引擎收录都失真。
const pathMatch = typeof window !== 'undefined' ? /^\/([a-z]{2}(?:-[a-z]{2,4})?)(\/|$)/.exec(window.location.pathname) : null
const pathLocale = pathMatch ? pathMatch[1] : null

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
}

function applyLocale(code) {
  const next = code || 'zh'
  ensureLocale(next)
  i18n.global.locale.value = next
  if (typeof document !== 'undefined') {
    document.documentElement.lang = next === 'zh' ? 'zh-CN' : next
    const meta = available.find((l) => l.code === next)
    document.documentElement.dir = meta && meta.direction === 'rtl' ? 'rtl' : 'ltr'
  }
  try {
    localStorage.setItem('tllos_locale', next)
  } catch (e) {
    // 隐私模式可能禁写，忽略即可
  }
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

  // URL 带前缀时一律以前缀为准（/en/、/ja/ 都是显式指定语言）
  const code = pathLocale || siteDefaultCode
  const applied = applyLocale(code)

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
