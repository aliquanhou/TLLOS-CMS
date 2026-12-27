import { createI18n } from 'vue-i18n'
import zh from './zh'
import en from './en'

// 后台内置词典只覆盖中文与英文；其它语言先用英文骨架撑住，
// 再由语言包模块的 po/{locale}/admin.po 逐条覆盖（界面文案主要靠 DOM 词典层）。
const current = localStorage.getItem('tllos_locale') || 'zh'

const messages = { zh, en }
if (current !== 'zh' && current !== 'en') {
  messages[current] = en
}

const i18n = createI18n({
  legacy: false,
  locale: current,
  fallbackLocale: 'en',
  messages
})

export default i18n
