/**
 * 后台界面英文渲染层
 *
 * 只在 locale=en 时安装；语言=中文时什么都不做。
 * 只处理「界面文字」：文本节点、placeholder、title、aria-label。
 * 绝不修改 input/textarea 的值、富文本内容、代码块、脚本与样式。
 *
 * 翻译分三层，依次尝试：
 *   1. 整串命中词典（最准）
 *   2. 数字模板规则（如「今日新增 12」「14 待发货订单」这类拼接串）
 *   3. 长词条优先的子串替换（兜底，仅限短文本，避免误伤长段落）
 */
import baseDict from './dom-dict'

// 词典来源：语言包模块（/api/v1/i18n/en/admin）优先，内置词典兜底。
// 加词条/加语言只改服务器上的 PO，不用重新发前端包。
const dict = { ...baseDict }

const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'CODE', 'PRE', 'TEXTAREA', 'INPUT', 'NOSCRIPT', 'SVG'])
const HAS_CJK = /[\u4e00-\u9fa5]/

function sortedKeys(d) {
  return Object.keys(d).filter((k) => k.length >= 2 && d[k]).sort((a, b) => b.length - a.length)
}

// 长词条优先，避免「订单」先于「待发货订单」被替换
let KEYS = sortedKeys(dict)

/**
 * 带变量的界面文案（确认框、错误提示、抽屉标题等）在 PO 里写成占位符形式：
 *   msgid "把 {name} 设为站点默认语言？…"
 *   msgstr "Set {name} as the site default language? …"
 * 这里把这类词条编译成正则模板，运行时先整串匹配、再按占位符回填，
 * 这样带变量的句子也能走语言包维护，不必为每句话改前端代码。
 */
let TEMPLATES = []

const RE_SPECIAL = /[.*+?^${}()|[\]\\]/g

function escapeRe(s) {
  return s.replace(RE_SPECIAL, '\\$&')
}

function buildTemplates() {
  const out = []
  for (const [k, v] of Object.entries(dict)) {
    if (!k || !v || !k.includes('{')) continue
    const names = []
    let re = ''
    let last = 0
    const slot = /\{(\w+)\}/g
    let m
    while ((m = slot.exec(k))) {
      re += escapeRe(k.slice(last, m.index)) + '(.+?)'
      names.push(m[1])
      last = m.index + m[0].length
    }
    re += escapeRe(k.slice(last))
    let apply
    try {
      apply = (match, depth) => {
        let s = v
        for (let i = 0; i < names.length; i++) {
          // 占位符填进去的值本身也可能是中文（如主题名），先翻一层再回填，
          // 否则整句回填后仍含中文会被判为半中半英而放弃。
          let slot = match[i + 1]
          if (HAS_CJK.test(slot)) slot = translateCore(slot, (depth || 0) + 1)
          s = s.split(`{${names[i]}}`).join(slot)
        }
        return s.replace(/\{(\w+)\}/g, '')
      }
    } catch (e) {
      continue
    }
    try {
      out.push({ re: new RegExp('^' + re + '$'), apply })
    } catch (e) { /* 非法模式忽略 */ }
  }
  // 更长的模板优先，避免短模板吃掉长句子
  out.sort((a, b) => b.re.source.length - a.re.source.length)
  return out
}

TEMPLATES = buildTemplates()

/** 前端短码 → 语言包 locale（zh → zh_CN，zh-tw → zh_TW） */
function packLocaleOf(code) {
  if (code === 'zh') return 'zh_CN'
  if (code === 'zh-tw') return 'zh_TW'
  return code
}

/** 拉取语言包模块的 admin 域词条，失败就继续用内置词典 */
export async function loadRemotePack(locale = 'en') {
  try {
    // cache: 'no-cache' = 每次向服务端校验 ETag（未变则 304，几乎零开销），
    // 避免 max-age 内的旧词典造成「新加词条不生效、界面半中半英」。
    const res = await fetch(`/api/v1/i18n/${packLocaleOf(locale)}/admin`, {
      headers: { Accept: 'application/json' },
      cache: 'no-cache'
    })
    if (!res.ok) return 0
    const json = await res.json()
    const msgs = json?.data?.messages
    if (!msgs || typeof msgs !== 'object') return 0
    let n = 0
    for (const [k, v] of Object.entries(msgs)) {
      if (k && typeof v === 'string' && v) {
        dict[k] = v
        n += 1
      }
    }
    KEYS = sortedKeys(dict)
    TEMPLATES = buildTemplates()
    memo.clear()
    return n
  } catch (e) {
    return 0
  }
}

/**
 * 加载某语言的后台词条。
 * 先铺英文（英文已全量，保证没有中文残留），再用目标语言覆盖已译部分。
 */
export async function loadPackFor(locale) {
  await loadRemotePack('en')
  if (locale && locale !== 'en' && locale !== 'zh') {
    await loadRemotePack(locale)
  }
  return Object.keys(dict).length
}

const RULES = [
  // 列表标题与统计：「订单列表（共 1302 单）」
  [/（共 (\d+) 单）/g, '($1 orders)'],
  [/（共 (\d+) 件）/g, '($1 items)'],
  [/（共 (\d+) 人）/g, '($1 members)'],
  [/（共 (\d+) 家）/g, '($1 merchants)'],
  [/（共 (\d+) 条）/g, '($1 items)'],
  [/（共 (\d+) 个）/g, '($1)'],
  [/合计 (\d+) 人/g, '$1 total'],
  // 日期区间
  [/(\d{4}-\d{2}-\d{2})\s*至\s*(\d{4}-\d{2}-\d{2})/g, '$1 – $2'],
  // 仪表盘数字串
  [/^今日 (\d+) 单$/, '$1 orders today'],
  [/^今日新增 (\d+)$/, '$1 new today'],
  [/^待审 (\d+)$/, '$1 pending'],
  [/^今日 ¥([\d.,]+)$/, '¥$1 today'],
  [/^销售额 ¥([\d.,]+) \/ 订单 (\d+) 单$/, '¥$1 / $2 orders'],
  [/^(\d+) 文章 草稿 (\d+) · 待审 (\d+)$/, '$1 posts · $2 drafts · $3 pending'],
  [/^(\d+) 媒体文件 今日新增 (\d+)$/, '$1 media files · $2 new today'],
  [/^(\d+) 分类\/标签 文章分类 (\d+)$/, '$1 categories / tags · $2 post categories'],
  [/^(\d+) 评论 待审 (\d+)$/, '$1 comments · $2 pending'],
  [/^(\d+) 用户 今日新增 (\d+)$/, '$1 users · $2 new today'],
  [/^(\d+) 待发货订单$/, '$1 orders to ship'],
  [/^(\d+) 库存预警$/, '$1 low stock alerts'],
  [/^(\d+) 本月订单$/, '$1 orders this month'],
  [/^(\d+) 页面 (.+)$/, '$1 pages · $2'],
  [/^(\d+) 个?模块生效$/, '$1 modules active'],
  [/^(\d+) \/ (\d+) 个模块生效$/, '$1 / $2 modules active'],
  [/^消费 1 元得 (\d+) 分$/, 'Spend CNY 1 to earn $1 points'],
  [/^商家 (\d+) 家$/, '$1 merchants'],
  [/^草稿 (\d+) · 待审 (\d+)$/, '$1 drafts · $2 pending'],
  [/^(\d+) 草稿 · 待审 (\d+)$/, '$1 drafts · $2 pending'],
  [/^(\d+) 单$/, '$1 orders'],
  [/^(\d+) 家$/, '$1 merchants'],
  [/^(\d+) 条$/, '$1 items'],
  [/^(.+) · 待审 (\d+)$/, '$1 · $2 pending'],
  [/^共 (\d+) 种类型$/, '$1 content types'],
  [/^更新: (.+)$/, 'Updated: $1'],
  [/^由 (.+) 更新$/, 'Updated by $1'],
]

const memo = new Map()

/**
 * 长句按中文句末标点切段：只要每一段都能整段译出，就拼接成完整英文句。
 * 这样说明书式的长文案不必整句收录，也不会出现半中半英。
 */
function translateBySegments(s) {
  if (s.length < 20) return null
  const parts = s.split(/(?<=[。！？])/).map((p) => p.trim()).filter(Boolean)
  if (parts.length < 2) return null
  const out = []
  for (const p of parts) {
    const bare = p.replace(/[。！？]$/, '')
    const hit = dict[bare]
    if (!hit) return null
    out.push(hit.replace(/[。.]$/, '') + '.')
  }
  return out.join(' ')
}

function translateCore(rawInput, depth = 0) {
  // 归一化不可见空白：NBSP、窄空格在模板里很常见，会让整串比对静默失败
  const s = rawInput.replace(/[\u00a0\u2007\u202f]/g, ' ').replace(/\s+/g, ' ').trim()
  const exact = dict[s]
  if (exact) return exact
  const cached = depth === 0 ? memo.get(s) : undefined
  if (cached !== undefined) return cached

  // 带变量的文案：按语言包里的 {占位符} 模板回填
  if (HAS_CJK.test(s) && s.length <= 200 && depth < 2) {
    for (const t of TEMPLATES) {
      const hit = s.match(t.re)
      if (hit) {
        const filled = t.apply(hit, depth)
        if (!HAS_CJK.test(filled)) {
          if (depth === 0) memo.set(s, filled)
          return filled
        }
      }
    }
  }

  let out = s
  for (const [re, rep] of RULES) out = out.replace(re, rep)
  // 兜底子串替换：只处理短文本；只有整段译净才采用，
  // 否则会出现「Distributors品」这种半中半英的碎片，比保留原文更糟。
  // 替换时两侧留空格，避免「新增」+「语言」粘成 NewLanguage 这种硬拼词。
  if (HAS_CJK.test(out) && out.length <= 40) {
    let sub = out
    for (const k of KEYS) {
      if (sub.includes(k)) sub = sub.split(k).join(' ' + dict[k] + ' ')
    }
    sub = sub.replace(/[ \t]{2,}/g, ' ').replace(/\s+([,.;:!?])/g, '$1').trim()
    if (!HAS_CJK.test(sub)) out = sub
  }
  if (!HAS_CJK.test(out)) {
    const clean = out.replace(/[ \t]{2,}/g, ' ').trim()
    if (depth === 0) memo.set(s, clean)
    return clean
  }
  const segmented = translateBySegments(s)
  if (segmented) {
    if (depth === 0) memo.set(s, segmented)
    return segmented
  }
  if (depth === 0) memo.set(s, s)
  return s
}

let installed = false
let observer = null
const pending = new Set()
let flushTimer = null

function shouldSkip(el) {
  if (!el || !el.tagName) return true
  if (SKIP_TAGS.has(el.tagName)) return true
  if (el.isContentEditable) return true
  if (el.closest && el.closest('[contenteditable="true"], .no-i18n, .el-message-box__input')) return true
  return false
}

function translateText(node) {
  const raw = node.nodeValue
  if (!raw) return
  const key = raw.trim()
  if (!key || !HAS_CJK.test(key)) return
  const next = translateCore(key)
  if (next === key) return
  const lead = raw.match(/^\s*/)[0]
  const trail = raw.match(/\s*$/)[0]
  node.nodeValue = lead + next + trail
}

/**
 * 拼接串聚合：模板里写 `会员列表（共 {{ n }} 人）` 时，浏览器会渲染成
 * 3 个相邻文本节点，单个节点都不完整，整串词条永远匹配不上。
 * 这里把「父元素下全是纯文本子节点」的兄弟节点合并取词，命中后把译文写回
 * 第一个节点、其余置空；只有回填结果完全不含中文才采用，避免半中半英。
 */
function mergeTextNodes(el) {
  const kids = el && el.childNodes
  if (!kids || kids.length < 2 || kids.length > 8) return
  let raw = ''
  for (let i = 0; i < kids.length; i++) {
    const k = kids[i]
    if (k.nodeType !== 3) return
    raw += k.nodeValue
  }
  const key = raw.trim()
  if (!key || key.length > 200 || !HAS_CJK.test(key)) return
  const next = translateCore(key)
  if (next === key || HAS_CJK.test(next)) return
  const lead = raw.match(/^\s*/)[0]
  const trail = raw.match(/\s*$/)[0]
  kids[0].nodeValue = lead + next + trail
  for (let i = 1; i < kids.length; i++) kids[i].nodeValue = ''
}

function translateAttrs(el) {
  if (!el.getAttribute) return
  for (const attr of ['placeholder', 'title', 'aria-label']) {
    const v = el.getAttribute(attr)
    if (!v) continue
    const key = v.trim()
    if (!HAS_CJK.test(key)) continue
    const next = translateCore(key)
    if (next !== key) el.setAttribute(attr, next)
  }
}

function walk(root) {
  if (!root) return
  if (root.nodeType === 3) {
    if (!shouldSkip(root.parentElement)) translateText(root)
    return
  }
  if (root.nodeType !== 1 || shouldSkip(root)) return
  translateAttrs(root)
  mergeTextNodes(root)
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT)
  let n = walker.currentNode
  while ((n = walker.nextNode())) {
    if (n.nodeType === 3) {
      if (!shouldSkip(n.parentElement)) translateText(n)
    } else {
      translateAttrs(n)
      mergeTextNodes(n)
    }
  }
}

function schedule(root) {
  pending.add(root)
  if (flushTimer) return
  flushTimer = setTimeout(() => {
    flushTimer = null
    const roots = [...pending]
    pending.clear()
    for (const r of roots) {
      try { walk(r) } catch (e) { /* 单个节点失败不影响整页 */ }
    }
  }, 16)
}

export function installDomTranslate(locale = 'en') {
  if (installed) return
  installed = true
  const start = () => {
    walk(document.body)
    observer = new MutationObserver((list) => {
      for (const m of list) {
        if (m.type === 'childList') {
          m.addedNodes.forEach((n) => schedule(n))
        } else if (m.type === 'characterData') {
          // 变量更新会改写单个文本节点，只有回到父元素重新聚合才能再翻译整串
          schedule(m.target.parentElement || m.target)
        }
      }
    })
    observer.observe(document.body, { childList: true, subtree: true, characterData: true })
  }
  // 先取语言包模块的词条（失败不影响，内置词典照常工作）
  loadPackFor(locale).finally(() => {
    if (document.body) start()
    else document.addEventListener('DOMContentLoaded', start, { once: true })
  })
}

export function uninstallDomTranslate() {
  if (observer) observer.disconnect()
  observer = null
  installed = false
}

/**
 * 手动补扫一次（路由切换后、或一次性大量数据渲染后调用）。
 * 中文界面没装翻译层，这里直接返回，不会误翻。
 */
export function retranslate(root) {
  if (!installed) return
  try {
    walk(root || document.body)
  } catch (e) { /* 忽略 */ }
}
