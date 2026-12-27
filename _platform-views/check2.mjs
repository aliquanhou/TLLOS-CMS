import fs from 'fs'
const dictSrc = fs.readFileSync('i18n-dict.php','utf8')
const keys = new Set([...dictSrc.matchAll(/'([^'\n]*[\u4e00-\u9fa5][^'\n]*)'\s*=>/g)].map(m=>m[1]))
const miss = new Set()
for (const f of fs.readdirSync('.').filter(f=>f.endsWith('.php') && !f.startsWith('i18n') && f!=='I18n.php')) {
  let s = fs.readFileSync(f,'utf8')
  // 去掉 PHP 代码块，只留静态 HTML
  s = s.replace(/<\?(?:php|=)[\s\S]*?\?>/g, '\u0001')
  for (const m of s.matchAll(/>([\s\S]{0,300}?)</g)) {
    const t = m[1].replace(/\u0001/g,' ').replace(/\s+/g,' ').trim()
    if (!t || !/[\u4e00-\u9fa5]/.test(t)) continue
    if (keys.has(t)) continue
    miss.add(f + ' | ' + t)
  }
}
console.log('missing=' + miss.size)
for (const s of miss) console.log(s)
