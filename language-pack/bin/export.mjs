// 把三端现有词条导出成 PO（gettext 格式）
//
// 域划分：
//   admin   租户后台界面（msgid = 中文原文，DOM 词典按原文查）
//   site    商城前台 SPA（msgid = 语义 key，如 nav.library）
//   console 平台控制台（msgid = 中文原文）
//
// 用法：node bin/export.mjs
import fs from 'fs'
import path from 'path'

const ROOT = path.resolve(import.meta.dirname, '..')
const SRC = 'E:/TLLOS-CMS'

const esc = s => String(s).replace(/\\/g, '\\\\').replace(/"/g, '\\"').replace(/\r/g, '').replace(/\n/g, '\\n')

function toPo(header, entries) {
  const lines = [
    'msgid ""',
    'msgstr ""',
    `"Project-Id-Version: TLLOS language-pack\\n"`,
    `"Domain: ${header.domain}\\n"`,
    `"Language: ${header.locale}\\n"`,
    `"MIME-Version: 1.0\\n"`,
    `"Content-Type: text/plain; charset=UTF-8\\n"`,
    `"Plural-Forms: nplurals=2; plural=(n != 1);\\n"`,
    '',
  ]
  for (const [k, v] of entries) {
    if (k === '' || v === '') continue
    lines.push(`#: ${header.domain}`)
    lines.push(`msgid "${esc(k)}"`)
    lines.push(`msgstr "${esc(v)}"`)
    lines.push('')
  }
  return lines.join('\n')
}

function write(locale, domain, entries) {
  const dir = path.join(ROOT, 'packs', locale)
  fs.mkdirSync(dir, { recursive: true })
  const file = path.join(dir, `${domain}.po`)
  fs.writeFileSync(file, toPo({ locale, domain }, entries), 'utf8')
  console.log(`${locale}/${domain}.po  ${entries.length} 条`)
}

// ---------- admin：DOM 词典（中文原文 => 英文） ----------
async function adminDict() {
  const mod = await import(`file:///${SRC}/admin/src/i18n/dom-dict.js`.replace(/\\/g, '/'))
  return mod.default
}

// ---------- platform console：PHP 词典 ----------
function consoleDict() {
  const src = fs.readFileSync(path.join(SRC, '_platform-views/i18n-dict.php'), 'utf8')
  const out = new Map()
  for (const m of src.matchAll(/'((?:[^'\\]|\\.)*)'\s*=>\s*'((?:[^'\\]|\\.)*)'/g)) {
    let k = m[1].replace(/\\'/g, "'").replace(/\\\\/g, '\\')
    let v = m[2].replace(/\\'/g, "'").replace(/\\\\/g, '\\')
    if (!k || k.includes('\\n')) continue
    out.set(k, v)
  }
  return out
}

// ---------- site：vue-i18n 嵌套对象 => 扁平 key ----------
async function flatLocales() {
  const zh = (await import(`file:///${SRC}/pc/src/locales/zh.js`.replace(/\\/g, '/'))).default
  const en = (await import(`file:///${SRC}/pc/src/locales/en.js`.replace(/\\/g, '/'))).default
  const flat = (obj, prefix = '', out = new Map()) => {
    for (const [k, v] of Object.entries(obj)) {
      const key = prefix ? `${prefix}.${k}` : k
      if (v && typeof v === 'object') flat(v, key, out)
      else out.set(key, String(v))
    }
    return out
  }
  return { zh: flat(zh), en: flat(en) }
}

const { zh: siteZh, en: siteEn } = await flatLocales()
write('zh_CN', 'site', [...siteZh])
write('en', 'site', [...siteEn])

const admin = await adminDict()
write('zh_CN', 'admin', Object.keys(admin).map(k => [k, k]))
write('en', 'admin', Object.entries(admin))

const cons = consoleDict()
write('zh_CN', 'console', [...cons.keys()].map(k => [k, k]))
write('en', 'console', [...cons])

console.log('done')
