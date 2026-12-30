/**
 * 第 9 批界面词条：带变量的文案（占位符模板）
 *
 * 这里的键用 {名字} 表示变量位。DOM 翻译层会把它们编译成正则模板，
 * 运行时按顺序回填，所以「把 English 设为默认语言？」这类动态句子
 * 也能走词条维护，不必在页面里硬编码。
 *
 * 对应 PO：packs/en/admin.po 中同名 msgid，两边保持一致。
 */
export default {
  'ja / pt-br（留空自动生成）': 'ja / pt-br (auto-generated if left blank)',
  '日本語（切换器上显示的名字）': '日本語 (name shown in the language switcher)',
  '日语（后台列表显示）': 'Japanese (shown in the admin list)',
  '语言列表加载失败：{error}': 'Failed to load languages: {error}',
  'locale 和本地名必填': 'locale and native name are required',
  '语言已创建': 'Language created',
  '把 {name} 设为站点默认语言？原文内容将按该语言展示。':
    'Set {name} as the site default language? Original content will be shown in that language.',
  '默认语言已切换': 'Default language switched',
  '删除 {name}？该语言的语言包与内容译文会一并清理。':
    'Delete {name}? Its language pack and content translations will be removed as well.',
  '语言包已编译': 'Language packs compiled',
  '导出失败，可能没有缺词': 'Export failed — there may be no missing strings',
  '翻译 · #{id}': 'Translation · #{id}',
  '填写 {locale} 译文，留空则前台回落上一级语言':
    'Enter the {locale} translation; leave blank to fall back to the previous language',
  '待译清单加载失败：{error}': 'Failed to load the pending list: {error}',
}
