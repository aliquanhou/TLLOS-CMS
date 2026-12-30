/**
 * 导出后台界面缺口词条（静态字面量口径）
 * 用法: node dump-missing.mjs <en.admin.json> <out.json> <file...>
 */
import fs from 'node:fs'

const [dictPath, outPath, ...files] = process.argv.slice(2)
const rawDict = JSON.parse(fs.readFileSync(dictPath, 'utf8'))
const dict = rawDict.messages ?? rawDict

const CJK = /[\u4e00-\u9fa5]/
const strRe = /'([^'\\]|\\.)*'|"([^"\\]|\\.)*"|`([^`\\]|\\.)*`/g
const found = new Map()

for (const f of files) {
  const src = fs.readFileSync(f, 'utf8')
  let m
  while ((m = strRe.exec(src))) {
    const raw = m[0]
    const body = raw.slice(1, -1)
    if (!CJK.test(body)) continue
    if (/^[\s<>=/]*$/.test(body)) continue
    const s = body.replace(/\\n/g, ' ').trim()
    if (!s || s.length > 200) continue
    if (!found.has(s)) found.set(s, f)
  }
}

const missing = []
for (const [s, f] of found) {
  if (dict[s]) continue
  missing.push({ key: s, file: f.split(/[\\/]/).slice(-2).join('/') })
}
missing.sort((a, b) => a.key.localeCompare(b.key, 'zh'))
fs.writeFileSync(outPath, JSON.stringify(missing, null, 2), 'utf8')
console.log(`总中文串 ${found.size}，缺口 ${missing.length} -> ${outPath}`)
