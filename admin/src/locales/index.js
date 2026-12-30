import { createI18n } from 'vue-i18n'
import zh from './zh'
import en from './en'

// 后台内置词典只覆盖中文与英文；其它语言（日语、韩语…）以中文原文为骨架，
// 再由语言包模块的 po/{locale}/admin.po 经 DOM 词典层整页译成目标语言。
//
// 为什么用中文骨架、不用英文骨架：
//   菜单名、面包屑、按钮文案里有一大批是后端下发的中文原文（「商品管理」「仪表盘」），
//   它们只能走 DOM 词典层按中文原文查词。若 vue-i18n 这边铺英文骨架，
//   组件内 t() 出的英文和 DOM 层译出的目标语言会同时出现在一屏，形成半英半日的界面。
//   统一成中文骨架后，两种来源的文案都落在「中文原文 → 目标语言」这一条通道上。
const current = localStorage.getItem('tllos_locale') || 'zh'

const messages = { zh, en }
if (current !== 'zh' && current !== 'en') {
  messages[current] = zh
}

const i18n = createI18n({
  legacy: false,
  locale: current,
  fallbackLocale: 'en',
  messages
})

export default i18n
