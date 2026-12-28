import { createApp } from "vue"
import { createPinia } from "pinia"
import * as ElementPlusIconsVue from "@element-plus/icons-vue"
import App from "./App.vue"
import router from "./router"
import i18n, { bootstrapLocale } from "./locales"
import { masonry } from "./directives/masonry"
import "./assets/design_system.css"
import "./assets/main.css"
import "./assets/responsive.css"
import "./assets/mobile-enhance.css"
import "./assets/home-enhance.css"
import "./assets/pattern.css"

const app = createApp(App)
// 真瀑布流指令：所有商品列表统一用它，避免 column-count 的竖排阅读顺序
app.directive("masonry", masonry)
for (const [key, component] of Object.entries(ElementPlusIconsVue)) {
  app.component(key, component)
}
app.use(createPinia())
app.use(router)
app.use(i18n)

// 先定语言再挂载：站点默认语言由后端下发，避免先闪中文再切英文
bootstrapLocale()
  .catch(() => {})
  .finally(() => app.mount("#app"))

