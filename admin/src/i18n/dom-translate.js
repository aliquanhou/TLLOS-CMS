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
// 日语词条里大量是汉字（注文/売上/設定…），不能只凭「有没有汉字」判断是否还留中文，
// 否则日语文案会被当成没译完而丢弃。带假名或谚文的，一定是译好的目标语言。
const HAS_KANA = /[\u3040-\u30ff]/
const HAS_HANGUL = /[\uac00-\ud7af]/
/** 是否仍是未翻译的中文（含汉字、且没有假名/谚文） */
function stillChinese(s) {
  return HAS_CJK.test(s) && !HAS_KANA.test(s) && !HAS_HANGUL.test(s)
}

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
  const msgs = await fetchPack(locale)
  return msgs ? applyPack(msgs) : 0
}

/** 只取回词条，不立刻写入词典（配合「目标语言优先、英文补缺口」） */
async function fetchPack(locale = 'en') {
  try {
    // cache: 'no-cache' = 每次向服务端校验 ETag（未变则 304，几乎零开销），
    // 避免 max-age 内的旧词典造成「新加词条不生效、界面半中半英」。
    const res = await fetch(`/api/v1/i18n/${packLocaleOf(locale)}/admin`, {
      headers: { Accept: 'application/json' },
      cache: 'no-cache'
    })
    if (!res.ok) return null
    const json = await res.json()
    const msgs = json?.data?.messages
    if (!msgs || typeof msgs !== 'object') return null
    return msgs
  } catch (e) {
    return null
  }
}

function applyPack(msgs) {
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
}

/**
 * 加载某语言的后台词条。
 *
 * 顺序很重要：**目标语言先铺，英文后补缺口**。
 * 反过来的话，目标语言没有的条目会先被写成英文，译好的条目虽然会被覆盖，
 * 但页面上仍是「大部分日语 + 零星英文」的拼接感；目标语言优先时，
 * 缺口才回落到英文（英文已全量，保证不会留中文）。
 */
export async function loadPackFor(locale) {
  const primary = locale && locale !== 'zh' ? locale : 'en'
  RULES = RULES_BY_LOCALE[primary] || RULES_BY_LOCALE.en
  SENTENCE_END = primary === 'ja' ? '。' : '.'
  HAN_TARGET = primary === 'ja' || primary.startsWith('zh')
  const own = await fetchPack(primary)
  const translated = new Set()
  if (own) {
    for (const [k, v] of Object.entries(own)) {
      if (k && typeof v === 'string' && v) translated.add(k)
    }
    applyPack(own)
  }
  if (primary !== 'en') {
    const fallback = await fetchPack('en')
    if (fallback) {
      const gap = {}
      for (const [k, v] of Object.entries(fallback)) {
        if (k && typeof v === 'string' && v && !translated.has(k)) gap[k] = v
      }
      applyPack(gap)
    }
  }
  return Object.keys(dict).length
}
// 动态拼接串的兜底规则（「订单列表（共 1302 单）」这类带数字的标题不在 PO 里）。
// 每种语言一套，绝不能拿英文规则套日语，否则页面上会冒出 "(12 orders)" 这种英文碎片。
const RULES_EN = [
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

const RULES_JA = [
  [/（共 (\d+) 单）/g, '（全 $1 件）'],
  [/（共 (\d+) 件）/g, '（全 $1 件）'],
  [/（共 (\d+) 人）/g, '（全 $1 人）'],
  [/（共 (\d+) 家）/g, '（全 $1 店）'],
  [/（共 (\d+) 条）/g, '（全 $1 件）'],
  [/（共 (\d+) 个）/g, '（全 $1 件）'],
  [/合计 (\d+) 人/g, '合計 $1 人'],
  [/(\d{4}-\d{2}-\d{2})\s*至\s*(\d{4}-\d{2}-\d{2})/g, '$1 – $2'],
  [/^今日 (\d+) 单$/, '本日 $1 件'],
  [/^今日新增 (\d+)$/, '本日新規 $1'],
  [/^待审 (\d+)$/, '承認待ち $1'],
  [/^今日 ¥([\d.,]+)$/, '本日 ¥$1'],
  [/^销售额 ¥([\d.,]+) \/ 订单 (\d+) 单$/, '売上 ¥$1 / 注文 $2 件'],
  [/^(\d+) 文章 草稿 (\d+) · 待审 (\d+)$/, '$1 記事 · 下書き $2 · 承認待ち $3'],
  [/^(\d+) 媒体文件 今日新增 (\d+)$/, '$1 メディア · 本日新規 $2'],
  [/^(\d+) 分类\/标签 文章分类 (\d+)$/, '$1 カテゴリ/タグ · 記事カテゴリ $2'],
  [/^(\d+) 评论 待审 (\d+)$/, '$1 コメント · 承認待ち $2'],
  [/^(\d+) 用户 今日新增 (\d+)$/, '$1 ユーザー · 本日新規 $2'],
  [/^(\d+) 待发货订单$/, '$1 件 発送待ち'],
  [/^(\d+) 库存预警$/, '$1 件 在庫警告'],
  [/^(\d+) 本月订单$/, '$1 件 今月の注文'],
  [/^(\d+) 页面 (.+)$/, '$1 ページ · $2'],
  [/^(\d+) 个?模块生效$/, '$1 モジュール有効'],
  [/^(\d+) \/ (\d+) 个模块生效$/, '$1 / $2 モジュール有効'],
  [/^消费 1 元得 (\d+) 分$/, '1 元の購入で $1 ポイント'],
  [/^商家 (\d+) 家$/, '加盟店 $1 店'],
  [/^草稿 (\d+) · 待审 (\d+)$/, '下書き $1 · 承認待ち $2'],
  [/^(\d+) 草稿 · 待审 (\d+)$/, '$1 下書き · 承認待ち $2'],
  [/^(\d+) 单$/, '$1 件'],
  [/^(\d+) 家$/, '$1 店'],
  [/^(\d+) 条$/, '$1 件'],
  [/^(.+) · 待审 (\d+)$/, '$1 · 承認待ち $2'],
  [/^共 (\d+) 种类型$/, '全 $1 種類'],
  [/^更新: (.+)$/, '更新: $1'],
  [/^由 (.+) 更新$/, '$1 が更新'],
]

const RULES_BY_LOCALE = { en: RULES_EN, ja: RULES_JA }

// 当前生效的规则集与句末标点，由 loadPackFor 按界面语言切换
let RULES = RULES_EN
let SENTENCE_END = '.'
// 目标语言是否属于汉字文化圈（日语等）：这些语言的译文本身就含汉字
let HAN_TARGET = false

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
    out.push(hit.replace(/[。.]$/, '') + SENTENCE_END)
  }
  return out.join(SENTENCE_END === '。' ? '' : ' ')
}

/**
 * 词条全覆盖替换：从左到右按最长词条切分，统计没能覆盖到的汉字数。
 * uncovered 为 0 才说明这句短文本里的中文被完整译出，可以放心采用。
 */
function substAll(s) {
  let text = ''
  let uncovered = 0
  let i = 0
  while (i < s.length) {
    let matched = null
    for (const k of KEYS) {
      if (s.startsWith(k, i)) {
        matched = k
        break
      }
    }
    if (matched) {
      text += ' ' + dict[matched] + ' '
      i += matched.length
      continue
    }
    const ch = s[i]
    if (HAS_CJK.test(ch)) uncovered++
    text += ch
    i++
  }
  text = text.replace(/[ \t]{2,}/g, ' ').replace(/\s+([,.;:!?])/g, '$1').trim()
  return { text, uncovered }
}

/** 是否还残留着中文词条（日语译文本就含汉字，只能按「有没有没被替换掉的词条」判断） */
function hasResidualWord(s) {
  for (const k of KEYS) {
    if (s.includes(k)) return true
  }
  return false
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
        // 汉字圈语言的译文本身就含汉字，不能拿「有没有汉字」判断，只要模板命中且确实改了就算译出
        const ok = filled && filled !== s && (HAN_TARGET || !stillChinese(filled))
        if (ok) {
          if (depth === 0) memo.set(s, filled)
          return filled
        }
      }
    }
  }

  let out = s
  for (const [re, rep] of RULES) out = out.replace(re, rep)
  // 规则都是整串锚定的标题/统计串，命中即可整体采用
  if (out !== s) {
    const clean = out.replace(/[ \t]{2,}/g, ' ').trim()
    if (depth === 0) memo.set(s, clean)
    return clean
  }

  // 兜底子串替换：只处理短文本，且要求原文里每个汉字都被词条覆盖到，
  // 否则会出现「Distributors品」这种半中半英的碎片，比保留原文更糟。
  // 用「覆盖率」判断而不是「结果里还有没有汉字」，才能兼顾日语（译文本就含汉字，
  // 但像「📘 技术文档」这种带符号/emoji 的串也需要被换掉）。
  let covered = false
  if (HAS_CJK.test(out) && out.length <= 40) {
    const sub = substAll(out)
    if (sub.uncovered === 0) {
      out = sub.text
      covered = true
    }
  }
  // uncovered 为 0 说明原文每个汉字都被词条吃掉了，这已经是可信译文；
  // 不能再拿「结果里有没有汉字」二次卡门——日语译文本身全是汉字，会被误判成没译完
  if (covered || !stillChinese(out)) {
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
// 语言包到位前不许翻译：内置词典是英文的，提前翻一遍会把中文换成英文，
// 而英文再也没法被目标语言词条认回来（词表的 key 是中文原文），整页就永久停在英文。
let packReady = false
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
  const textNodes = []
  for (let i = 0; i < kids.length; i++) {
    const k = kids[i]
    // Vue 的 v-if 会留下「<!---->」占位注释，不能因此放弃整串聚合
    if (k.nodeType === 8) continue
    if (k.nodeType !== 3) return
    raw += k.nodeValue
    textNodes.push(k)
  }
  if (textNodes.length < 2) return
  const key = raw.trim()
  if (!key || key.length > 200 || !HAS_CJK.test(key)) return
  const next = translateCore(key)
  if (next === key || (stillChinese(next) && !HAN_TARGET)) return
  const lead = raw.match(/^\s*/)[0]
  const trail = raw.match(/\s*$/)[0]
  textNodes[0].nodeValue = lead + next + trail
  for (let i = 1; i < textNodes.length; i++) textNodes[i].nodeValue = ''
}

/**
 * 整块翻译：统计卡片这类「标签 + 数字 + 单位」被拆在几个内联 span 里，
 * 逐节点翻只会得到「今日 1 件」这种半截结果。这里把整块文本取出来整句翻译。
 * 只接受「直接子元素都是空的内联标签」这种最轻的结构：
 * 一旦块里有 div/按钮/图标（说明是有布局或多行内容的容器），就交给逐节点翻译，
 * 否则会把整排按钮、整段列表合并成一串文字。
 */
const INLINE_TAGS = new Set(['SPAN', 'I', 'B', 'EM', 'STRONG', 'SMALL', 'FONT'])

function canBlockTranslate(el) {
  if (!el.childElementCount || el.childElementCount > 1) return false
  for (const kid of el.children) {
    if (!INLINE_TAGS.has(kid.tagName)) return false
    if (kid.childElementCount) return false
  }
  return true
}

function translateBlock(el) {
  if (!canBlockTranslate(el)) return
  const raw = el.textContent || ''
  const key = raw.replace(/[\u00a0\u2007\u202f]/g, ' ').replace(/\s+/g, ' ').trim()
  if (!key || key.length > 40 || !HAS_CJK.test(key)) return
  const next = translateCore(key)
  if (next === key || (stillChinese(next) && !HAN_TARGET)) return
  el.textContent = next
}

/**
 * 跨内联元素的整句翻译：`…真升级走服务器上的 <code>php artisan tllos:update</code>，升级前先 …`
 * 会被浏览器拆成「文本 + code + 文本」，单个文本节点都不完整，纯文本聚合又含元素。
 * 这里用整串文本命中文档级词条，再按行内元素的原文文字把译文切回前后两个文本节点，
 * 既译出整句，又保住 code / a 的结构与样式。
 */
const INLINE_FOR_SENTENCE = new Set(['CODE', 'A', 'STRONG', 'EM', 'B', 'I', 'KBD', 'SPAN'])

function translateInlineSentence(el) {
  if (!el || !el.childElementCount || el.childElementCount > 4) return false
  const tokens = []
  let full = ''
  for (const n of el.childNodes) {
    if (n.nodeType === 3) { full += n.nodeValue; continue }
    if (n.nodeType === 8) continue
    if (n.nodeType === 1 && INLINE_FOR_SENTENCE.has(n.tagName) && !n.childElementCount) {
      const t = n.textContent || ''
      if (!t.trim()) return false
      tokens.push({ node: n, text: t })
      full += t
      continue
    }
    return false
  }
  if (!tokens.length) return false
  const key = full.replace(/[\u00a0\u2007\u202f]/g, ' ').replace(/\s+/g, ' ').trim()
  if (!key || key.length < 10 || !HAS_CJK.test(key)) return false
  const hit = dict[key]
  if (!hit) return false

  // 按各内联元素的原文在译文里的先后位置切段，保住 code / a 的结构与样式
  const segs = []
  let cursor = 0
  for (const tk of tokens) {
    const t = tk.text.trim()
    const at = hit.indexOf(t, cursor)
    if (at < 0) return false
    segs.push({ text: hit.slice(cursor, at) })
    segs.push({ el: tk.node })
    cursor = at + t.length
  }
  segs.push({ text: hit.slice(cursor) })

  const textNodes = []
  for (const n of el.childNodes) {
    if (n.nodeType === 3) { textNodes.push(n); n.nodeValue = '' }
  }
  let ti = 0
  let last = null
  for (const seg of segs) {
    if (seg.el) { last = seg.el; continue }
    const val = seg.text.replace(/[ \t]{2,}/g, ' ').replace(/\s+$/, '')
    if (ti < textNodes.length) {
      textNodes[ti].nodeValue = val
      last = textNodes[ti]
      ti++
    } else if (val) {
      if (last && last.nodeValue !== undefined) last.nodeValue += val
      else {
        const tn = document.createTextNode(val)
        el.insertBefore(tn, last ? last.nextSibling : el.firstChild)
        last = tn
      }
    }
  }
  return true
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
  if (translateInlineSentence(root)) return
  mergeTextNodes(root)
  translateBlock(root)
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT)
  let n = walker.currentNode
  while ((n = walker.nextNode())) {
    if (n.nodeType === 3) {
      if (!shouldSkip(n.parentElement)) translateText(n)
    } else {
      translateAttrs(n)
      if (translateInlineSentence(n)) continue
      mergeTextNodes(n)
      translateBlock(n)
    }
  }
}

function schedule(root) {
  if (!packReady) return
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
    packReady = true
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
  if (!installed || !packReady) return
  try {
    walk(root || document.body)
  } catch (e) { /* 忽略 */ }
}

// 排障钩子：只读，方便在控制台核对某句到底被译成了什么
if (typeof window !== 'undefined') {
  window.__i18nDebug = {
    t: (s) => translateCore(s),
    info: () => ({
      jaRules: RULES === RULES_BY_LOCALE.ja,
      hanTarget: HAN_TARGET,
      keys: Object.keys(dict).length,
      today: dict['今日'],
      single: dict['单'],
      sales: dict['销售额'],
      ruleCount: RULES.length
    })
  }
}
