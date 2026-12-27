// 扫描后台页面里出现的中文串，与英文语言包比对，列出未收录词条。
// 用法: node scan-missing-admin.mjs <en.admin.json> <file1.vue> [file2.vue ...]
import fs from 'node:fs'

const [dictPath, ...files] = process.argv.slice(2)
const rawDict = JSON.parse(fs.readFileSync(dictPath, 'utf8'))
const dict = rawDict.messages ?? rawDict

const CJK = /[\u4e00-\u9fa5]/
const strRe = /'([^'\\]|\\.)*'|"([^"\\]|\\.)*"|`([^`\\]|\\.)*`/g
const found = new Map()

for (const f of files) {
  const src = fs.readFileSync(f, 'utf8')
  // 只保留 <template> 与 <script> 中的中文字符串字面量
  let m
  while ((m = strRe.exec(src))) {
    const raw = m[0]
    const body = raw.slice(1, -1)
    if (!CJK.test(body)) continue
    // 纯标签/属性片段跳过
    if (/^[\s<>=/]*$/.test(body)) continue
    const s = body.replace(/\\n/g, ' ').trim()
    if (!s || s.length > 200) continue
    if (!found.has(s)) found.set(s, f)
  }
}

const missing = []
const ok = []
for (const [s, f] of found) {
  if (dict[s]) ok.push(s)
  else missing.push([s, f])
}

console.log(`扫描文件 ${files.length} 个，中文串 ${found.size} 个；已收录 ${ok.length}，缺失 ${missing.length}`)
for (const [s, f] of missing) {
  console.log(`  [缺失] ${s}   <- ${f.split(/[\\/]/).pop()}`)
}
