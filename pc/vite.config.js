import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'
import AutoImport from 'unplugin-auto-import/vite'
import Components from 'unplugin-vue-components/vite'
import { ElementPlusResolver } from 'unplugin-vue-components/resolvers'
import viteCompression from 'vite-plugin-compression'

// 本地开发：接口与静态资源默认代理到生产站（只读浏览用）
// 需要指向本地后端时：set DEV_API_TARGET=http://127.0.0.1:8000
const DEV_API_TARGET = process.env.DEV_API_TARGET || 'https://shop.tllos.com'

// 构建标记：写进入口与语言包请求，改一次发一次都能绕开浏览器旧缓存
const BUILD_ID = new Date().toISOString().replace(/[-:TZ.]/g, '').slice(0, 14)

// 人民币→美元换算，用于非中文界面的商品标价显示。
// 与后端 app/Services/ShareCardService::USD_RATE 必须一致；改汇率两处一起改。
const USD_RATE = process.env.VITE_USD_RATE || '7.2'

export default defineConfig({
  define: {
    __BUILD_ID__: JSON.stringify(BUILD_ID),
    __USD_RATE__: JSON.stringify(USD_RATE),
  },
  plugins: [
    vue(),
    AutoImport({
      resolvers: [ElementPlusResolver()],
    }),
    Components({
      resolvers: [ElementPlusResolver()],
    }),
    viteCompression({
      verbose: true,
      disable: false,
      threshold: 10240,
      algorithm: 'gzip',
      ext: '.gz',
    }),
  ],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  server: {
    port: 5180,
    host: '0.0.0.0',
    strictPort: true,
    proxy: {
      '/api': { target: DEV_API_TARGET, changeOrigin: true, secure: false },
      '/images': { target: DEV_API_TARGET, changeOrigin: true, secure: false },
      '/storage': { target: DEV_API_TARGET, changeOrigin: true, secure: false },
      '/placeholder.svg': { target: DEV_API_TARGET, changeOrigin: true, secure: false },
    },
  },
  optimizeDeps: {
    include: ['vue', 'vue-router', 'pinia', 'axios', 'element-plus', 'vue-i18n'],
  },
  // 商城 SPA 挂在 /shop/ 下（站点根归内容系统），产物发布到后端 public/shop
  base: '/shop/',
  build: {
    outDir: 'dist',
    chunkSizeWarningLimit: 2000,
    rollupOptions: {
      output: {
        manualChunks: {
          'vue-vendor': ['vue', 'vue-router', 'pinia'],
          'utils': ['axios', 'vue-i18n'],
        },
      },
    },
  },
})
