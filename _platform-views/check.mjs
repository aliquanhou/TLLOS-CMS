import fs from 'fs'
const dictSrc = fs.readFileSync('i18n-dict.php','utf8')
const keys = new Set([...dictSrc.matchAll(/'([^'\n]*[\u4e00-\u9fa5][^'\n]*)'\s*=>/g)].map(m=>m[1]))
const miss = new Map()
for (const f of fs.readdirSync('.').filter(f=>f.endsWith('.php') && !f.startsWith('i18n') && f!=='I18n.php')) {
  const s = fs.readFileSync(f,'utf8')
  const cands = []
  for (const m of s.matchAll(/>([^<>\n]*[\u4e00-\u9fa5][^<>\n]*)</g)) cands.push(m[1].trim())
  for (const m of s.matchAll(/'([^'\n]*[\u4e00-\u9fa5][^'\n]*)'/g)) cands.push(m[1].trim())
  for (const c of cands) {
    if (!c || c.length > 90) continue
    if (/[{$]/.test(c)) continue
    if (keys.has(c)) continue
    miss.set(c, f)
  }
}
console.log('missing=' + miss.size)
for (const [k,v] of miss) console.log(v + ' | ' + k)
