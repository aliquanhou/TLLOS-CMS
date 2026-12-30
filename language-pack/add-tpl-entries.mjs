/**
 * 把「带变量文案」词条写进 PO（en / zh_CN）。
 * 数据源：admin/src/i18n/dict-admin-9.js（前端内置词典同源），避免两处手写漂移。
 *
 * 用法：node add-tpl-entries.mjs
 */
import fs from 'node:fs'
import path from 'node:path'
import { pathToFileURL } from 'node:url'

const here = path.dirname(new URL(import.meta.url).pathname.replace(/^\/([A-Za-z]:)/, '$1'))
const dictFile = path.join(here, '..', 'admin', 'src', 'i18n', 'dict-admin-9.js')
const mod = await import(pathToFileURL(dictFile).href)
const entries = mod.default

function esc(s) {
  return s.replace(/\\/g, '\\\\').replace(/"/g, '\\"')
}

/** 把一条 msgid 写进 po 文本：存在则替换其 msgstr，不存在则追加 */
function upsert(po, msgid, msgstr) {
  const id = `msgid "${esc(msgid)}"`
  const idx = po.indexOf(id)
  if (idx === -1) {
    return po.replace(/\s*$/, '') + `\n\n#: admin\n${id}\nmsgstr "${esc(msgstr)}"\n`
  }
  // 找到该 msgid 之后的第一个 msgstr 行并替换
  const after = po.slice(idx)
  const m = after.match(/^msgid "[^"]*"\n(msgstr "(?:[^"\\]|\\.)*")/)
  if (!m) return po
  const replaced = `msgid "${esc(msgid)}"\nmsgstr "${esc(msgstr)}"`
  return po.slice(0, idx) + after.slice(0, m.index) + replaced + after.slice(m.index + m[0].length)
}

for (const [locale, resolve] of [['en', (k, v) => v], ['zh_CN', (k) => k]]) {
  const file = path.join(here, 'packs', locale, 'admin.po')
  let po = fs.readFileSync(file, 'utf8')
  let n = 0
  for (const [k, v] of Object.entries(entries)) {
    const before = po
    po = upsert(po, k, resolve(k, v))
    if (po !== before) n += 1
  }
  fs.writeFileSync(file, po, 'utf8')
  const count = (po.match(/^msgid "/gm) || []).length
  console.log(`${locale}: 写入 ${n} 条，当前 msgid 总数 ${count}`)
}
