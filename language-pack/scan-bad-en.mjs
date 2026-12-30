// 扫描 en/admin.po 里质量差的译文（驼峰硬拼、与中文串长度严重不匹配等）
import fs from 'fs'

const text = fs.readFileSync('packs/en/admin.po', 'utf8')
const entries = []
const re = /^msgid "(.*)"\nmsgstr "(.*)"/gm
let m
while ((m = re.exec(text))) entries.push([m[1], m[2]])

const bad = []
for (const [zh, en] of entries) {
  if (!en) continue
  const camel = /^[A-Za-z]+$/.test(en) && /[A-Z]/.test(en.slice(1)) && en.length > 6
  const cjkLeft = /[\u4e00-\u9fa5]/.test(en)
  if (camel || cjkLeft) bad.push([zh, en])
}

console.log('total entries', entries.length, 'bad', bad.length)
console.log(bad.slice(0, 60).map(x => x.join('  =>  ')).join('\n'))
