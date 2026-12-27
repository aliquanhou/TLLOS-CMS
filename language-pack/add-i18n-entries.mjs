// 给 admin 语言包追加「多语言」「内容翻译」两个新页面的词条（一次性脚本）
// 用法：node add-i18n-entries.mjs
import fs from 'fs'
import path from 'path'

const pairs = [
  ['多语言', 'Multilingual'],
  ['内容翻译', 'Content Translation'],
  ['站点语言', 'Site languages'],
  ['编译语言包', 'Compile language packs'],
  ['新增语言', 'Add language'],
  ['语言', 'Language'],
  ['URL 段', 'URL segment'],
  ['方向', 'Direction'],
  ['从右到左', 'Right to left'],
  ['从左到右', 'Left to right'],
  ['状态', 'Status'],
  ['默认语言', 'Default language'],
  ['已启用', 'Enabled'],
  ['未启用', 'Disabled'],
  ['界面词条覆盖率', 'UI string coverage'],
  ['操作', 'Actions'],
  ['启用', 'Enable'],
  ['停用', 'Disable'],
  ['设为默认', 'Set as default'],
  ['导出缺词', 'Export missing strings'],
  ['删除', 'Delete'],
  ['本地名', 'Native name'],
  ['中文名', 'Chinese name'],
  ['书写方向', 'Writing direction'],
  ['取消', 'Cancel'],
  ['创建', 'Create'],
  ['保存译文', 'Save translation'],
  ['刷新', 'Refresh'],
  ['翻译', 'Translate'],
  ['原文', 'Source'],
  ['原文（主表）', 'Source (main table)'],
  ['商品', 'Products'],
  ['商品分类', 'Product categories'],
  ['文章', 'Posts'],
  ['分类法术语', 'Taxonomy terms'],
  ['会员等级', 'Member levels'],
  ['名称', 'Name'],
  ['副标题', 'Subtitle'],
  ['描述', 'Description'],
  ['详情（HTML）', 'Detail (HTML)'],
  ['标题', 'Title'],
  ['摘要', 'Excerpt'],
  ['正文', 'Body'],
  ['别名', 'Slug'],
  ['已译', 'Translated'],
  ['（空）', '(empty)'],
  ['这种语言下这一类的条目已全部翻译完成。', 'All items of this type are fully translated for this language.'],
  ['没有可翻译的条目。', 'No items to translate.'],
  ['填写译文，留空则前台回落上一级语言', 'Enter the translation; leave empty to fall back to the previous language'],
  [
    '语言是一份数据，不是一个开关。启用一种语言，前台的 /<语言段>/ 路径、切换器、内容译文都会自动生效；界面词条来自该语言的 PO 语言包，内容译文在「内容翻译」页维护。',
    'A language is data, not a switch. Once enabled, the /<locale>/ routes, the switcher and content translations take effect automatically. UI strings come from that language\'s PO pack; content translations are maintained on the Content Translation page.'
  ],
  [
    '这里是内容层的译文：商品名、副标题、描述、详情，分类名，文章标题正文，会员等级名。译文只存在译文表里，不动主表原文；某个字段没有译文时前台自动回落上一级语言。',
    'Content-layer translations: product name, subtitle, description, detail; category names; post title and body; member level names. Translations live in a separate table and never touch the original columns. Missing fields fall back to the previous language.'
  ],
  [
    '新增语言后系统会自动生成 PO 语言包骨架；译者只需填 msgstr，编译后前台立即可用。未翻译的词条会按 目标语言 → 英文 → 源语言 逐级回落，不会出现空白。',
    'Adding a language scaffolds its PO packs automatically; translators only fill msgstr, and the front end picks it up after compiling. Untranslated strings fall back in the order target language → English → source language.'
  ],
  ['源语言：', 'Source:']
]

const root = path.resolve('packs')

function append(locale, mapping) {
  const file = path.join(root, locale, 'admin.po')
  let text = fs.readFileSync(file, 'utf8')
  const have = new Set()
  for (const m of text.matchAll(/^msgid "(.*)"$/gm)) have.add(m[1])

  const add = []
  for (const [zh, en] of mapping) {
    const msgid = zh
    if (have.has(msgid)) continue
    const msgstr = locale === 'zh_CN' ? zh : en
    add.push(`#: admin\nmsgid "${msgid}"\nmsgstr "${msgstr}"\n`)
  }
  if (!add.length) {
    console.log(`${locale}: nothing new`)
    return
  }
  if (!text.endsWith('\n')) text += '\n'
  text += '\n' + add.join('\n')
  fs.writeFileSync(file, text, 'utf8')
  console.log(`${locale}: +${add.length}`)
}

append('zh_CN', pairs)
append('en', pairs)
