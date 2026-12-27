import { createApp } from 'vue'
import { createPinia } from 'pinia'
import ElementPlus from 'element-plus'
import 'element-plus/dist/index.css'
import zhCn from 'element-plus/es/locale/lang/zh-cn'
import en from 'element-plus/es/locale/lang/en'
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
app.use(createPinia())
app.use(router)
app.use(i18n)
app.use(ElementPlus, { locale: i18n.global.locale.value === 'zh' ? zhCn : en })
app.mount('#app')

// 非中文界面：在渲染完成后翻译界面文字（语言=中文时完全不介入）
// 语言可以是任意已启用语言；先铺英文词典，再用该语言的 PO 覆盖已译部分。
const bootLocale = localStorage.getItem('tllos_locale') || 'zh'
if (bootLocale !== 'zh') {
  installDomTranslate(bootLocale)
}
