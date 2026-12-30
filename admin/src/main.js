import { createApp } from 'vue'
import { createPinia } from 'pinia'
import ElementPlus from 'element-plus'
import 'element-plus/dist/index.css'
import zhCn from 'element-plus/es/locale/lang/zh-cn'
import en from 'element-plus/es/locale/lang/en'
import ja from 'element-plus/es/locale/lang/ja'
import * as ElementPlusIconsVue from '@element-plus/icons-vue'
import App from './App.vue'
import router from './router'
import i18n from './locales'
import { installDomTranslate } from './i18n/dom-translate'
import './assets/main.css'
import './assets/theme.css'

const app = createApp(App)
for (const [key, component] of Object.entries(ElementPlusIconsVue)) {
  app.component(key, component)
}
// Element Plus 自带组件文案（分页、日期选择、表格空数据等）跟界面语言走
const EP_LOCALES = { zh: zhCn, en: en, ja: ja }
const bootLocale = localStorage.getItem('tllos_locale') || 'zh'
app.use(createPinia())
app.use(router)
app.use(i18n)
app.use(ElementPlus, { locale: EP_LOCALES[bootLocale] || en })
app.mount('#app')

// 非中文界面：在渲染完成后翻译界面文字（语言=中文时完全不介入）
// 语言可以是任意已启用语言；目标语言词条优先，英文只补缺口。
if (bootLocale !== 'zh') {
  installDomTranslate(bootLocale)
}
