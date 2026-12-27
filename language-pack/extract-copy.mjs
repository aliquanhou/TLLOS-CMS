/**
 * 从源码里提取"真正会显示出来的中文文案"
 *
 * 难点：很多字面量是代码表达式，例如
 *   isEdit ? '编辑导航' : '新增导航'
 *   `${m.name} 已更新`
 * 这类不能整句当词条，必须拆出里面的引号片段，并把 ${x} 归一成 {x}，
 * 这样才对应得上运行时真实渲染出来的句子（并走占位符模板层）。
 *
 * 用法: node extract-copy.mjs <en.admin.json> <out.json> <file...>
 */
import fs from 'node:fs'

const [dictPath, outPath, ...files] = process.argv.slice(2)
const rawDict = JSON.parse(fs.readFileSync(dictPath, 'utf8'))
const dict = rawDict.messages ?? rawDict

const CJK = /[\u4e00-\u9fa5]/
const VAR = /\$\{[^}]*\}/g

/** 把 ${...} 归一成 {arg}，顺序编号 */
function normalizeVars(s) {
  let i = 0
  return s.replace(VAR, () => `{arg${i++}}`)
}

/** 从一个字面量内部拆出所有引号包裹的片段 */
function innerQuoted(body) {
  const out = []
  const re = /'([^'\\]*(?:\\.[^'\\]*)*)'|"([^"\\]*(?:\\.[^"\\]*)*)"/g
  let m
  while ((m = re.exec(body))) {
    const v = (m[1] ?? m[2] ?? '').replace(/\\n/g, ' ').trim()
    if (v && CJK.test(v)) out.push(v)
  }
  return out
}

const strRe = /'([^'\\]|\\.)*'|"([^"\\]|\\.)*"|`([^`\\]|\\.)*`/g
const found = new Map()

for (const f of files) {
  const src = fs.readFileSync(f, 'utf8')
  strRe.lastIndex = 0
  let m
  while ((m = strRe.exec(src))) {
    const raw = m[0]
    const body = raw.slice(1, -1)
    if (!CJK.test(body)) continue

    // 代码表达式（三元、拼接、字段访问）只取里面的引号文案
    const looksLikeCode = /[?:+]|=>|\bif\b|\?\.|==|&&|\|\|/.test(body) || /['"]/.test(body)
    const candidates = looksLikeCode ? innerQuoted(body) : [body]

    for (const c of candidates) {
      const s = normalizeVars(c).replace(/\\n/g, ' ').replace(/\s+/g, ' ').trim()
      if (!s || s.length > 200) continue
      if (/^[\s<>=/'"`$&|?+:.\-]*$/.test(s)) continue
      // 纯 HTML 片段跳过
      if (/^<[^>]+>/.test(s) && !CJK.test(s.replace(/<[^>]*>/g, ''))) continue
      if (!found.has(s)) found.set(s, f)
    }
  }
}

const missing = []
const known = []
for (const [s, f] of found) {
  if (dict[s]) known.push(s)
  else missing.push({ key: s, file: f.split(/[\\/]/).slice(-2).join('/') })
}
missing.sort((a, b) => a.key.localeCompare(b.key, 'zh'))
fs.writeFileSync(outPath, JSON.stringify(missing, null, 2), 'utf8')

console.log(`可显示文案 ${found.size}（已收录 ${known.length} / 缺口 ${missing.length}）-> ${outPath}`)
