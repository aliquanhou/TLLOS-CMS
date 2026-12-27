import fs from 'fs'
const files = fs.readdirSync('.').filter(f => f.endsWith('.php'))
const set = new Set()
for (const f of files) {
  const s = fs.readFileSync(f, 'utf8')
  // 引号内的中文串
  for (const m of s.matchAll(/'([^'\n]*[\u4e00-\u9fa5][^'\n]*)'/g)) set.add(m[1].trim())
  for (const m of s.matchAll(/"([^"\n]*[\u4e00-\u9fa5][^"\n]*)"/g)) set.add(m[1].trim())
  // HTML 文本节点
  for (const m of s.matchAll(/>([^<>\n]*[\u4e00-\u9fa5][^<>\n]*)</g)) set.add(m[1].trim())
}
const arr = [...set].filter(Boolean).sort((a,b)=>a.length-b.length)
console.log('total=' + arr.length)
console.log(arr.join('\n'))
