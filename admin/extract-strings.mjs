import fs from 'fs'
import path from 'path'

const ROOT = 'E:/TLLOS-CMS/admin/src'
const out = new Map()

function walk(dir) {
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name)
    if (e.isDirectory()) walk(p)
    else if (/\.(vue|js|ts)$/.test(e.name)) scan(p)
  }
}

function scan(file) {
  const s = fs.readFileSync(file, 'utf8')
  const rel = file.replace(ROOT + '/', '')
  // 引号字符串、模板字符串、模板纯文本
  const re = /(['"`])((?:(?!\1)[^\\]|\\.){1,400}?)\1/g
  let m
  while ((m = re.exec(s))) {
    const txt = m[2]
    if (!/[\u4e00-\u9fa5]/.test(txt)) continue
    if (/^\s*\/\//.test(txt)) continue
    add(txt.trim(), rel)
  }
  // 模板内纯文本节点 > 中文 <
  const re2 = />([^<>{}\n]{1,200}[\u4e00-\u9fa5][^<>{}\n]{0,200})</g
  while ((m = re2.exec(s))) {
    const txt = m[1].trim()
    if (!txt) continue
    add(txt, rel)
  }
}

function add(txt, rel) {
  if (!txt || txt.length > 300) return
  if (!/[A-Za-z\u4e00-\u9fa5]/.test(txt)) return
  const cur = out.get(txt)
  if (cur) { cur.n++; if (!cur.files.includes(rel)) cur.files.push(rel) }
  else out.set(txt, { n: 1, files: [rel] })
}

walk(ROOT)
const rows = [...out.entries()]
  .map(([zh, v]) => ({ zh, n: v.n, files: v.files.length }))
  .sort((a, b) => b.n - a.n || a.zh.length - b.zh.length)

fs.writeFileSync('E:/TLLOS-CMS/admin/i18n-strings.json', JSON.stringify(rows, null, 1), 'utf8')
console.log('唯一中文串=' + rows.length)
console.log('字符总数=' + rows.reduce((a, b) => a + b.zh.length, 0))
console.log('前 25 条:')
rows.slice(0, 25).forEach(r => console.log(`  ${r.n}x [${r.files}f] ${r.zh.slice(0, 40)}`))
