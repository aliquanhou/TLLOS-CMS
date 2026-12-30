/**
 * 把批量英译词条合并进 PO（en / zh_CN）。
 *
 * - 键统一去掉首尾反引号：源码里是模板字符串写法，运行时渲染出来没有反引号。
 * - zh_CN 的 msgstr 就用原文，作为基线。
 * - 已存在的 msgid 只更新 msgstr，不重复追加。
 *
 * 用法: node merge-en-entries.mjs _en-ui-1.json _en-ui-2.json ...
 */
import fs from 'node:fs'
import path from 'node:path'

const here = path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1'))

const entries = {}
for (const f of process.argv.slice(2)) {
  Object.assign(entries, JSON.parse(fs.readFileSync(path.resolve(f), 'utf8')))
}

function esc(s) {
  return s.replace(/\\/g, '\\\\').replace(/"/g, '\\"')
}

function upsert(po, msgid, msgstr) {
  const id = `msgid "${esc(msgid)}"`
  const idx = po.indexOf(id)
  if (idx === -1) {
    return po.replace(/\s*$/, '') + `\n\n#: admin\n${id}\nmsgstr "${esc(msgstr)}"\n`
  }
  const after = po.slice(idx)
  const m = after.match(/^msgid "[^"]*"\n(msgstr "(?:[^"\\]|\\.)*")/)
  if (!m) return po
  const replaced = `${id}\nmsgstr "${esc(msgstr)}"`
  return po.slice(0, idx) + after.slice(0, m.index) + replaced + after.slice(m.index + m[0].length)
}

let added = 0
let updated = 0

for (const [locale, resolve] of [['en', (k, v) => v], ['zh_CN', (k) => k]]) {
  const file = path.join(here, 'packs', locale, 'admin.po')
  let po = fs.readFileSync(file, 'utf8')
  const before = (po.match(/^msgid "/gm) || []).length
  for (const [rawKey, en] of Object.entries(entries)) {
    const key = rawKey.replace(/^`|`$/g, '').trim()
    if (!key) continue
    const prev = po
    po = upsert(po, key, resolve(key, en))
    if (po !== prev) {
      if (prev.includes(`msgid "${esc(key)}"`)) updated += 1
      else added += 1
    }
  }
  fs.writeFileSync(file, po, 'utf8')
  const count = (po.match(/^msgid "/gm) || []).length
  console.log(`${locale}: ${before} -> ${count} msgid（新增 ${added} / 更新 ${updated}）`)
}
console.log(`词条源共 ${Object.keys(entries).length} 条`)
