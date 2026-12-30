import { createRouter, createWebHistory } from 'vue-router'
import i18n from '@/locales'

// 商城 SPA 挂在 /shop/ 下；带语言前缀时是 /en/shop/、/zh/shop/、/ja/shop/ …
// （站点默认语言不带前缀，其它语言都带）
// 资源由 vite base 固定成 /shop/assets（绝对路径），这里只切换路由 base。
//
// 语言段识别不写死语言清单：URL 第一段是 2-3 字母（可带 -xx）就当语言前缀，
// 这样后台新开一种语言，前端不用改代码也不用发版。
// 注意 /shop（4 字母）、/articles、/api 这类站点路径不会命中该规则。
const langSeg = typeof window !== 'undefined'
  ? window.location.pathname.match(/^\/([a-z]{2,3}(?:-[a-z]{2,4})?)(?=\/)/)
  : null
const ROUTER_BASE = langSeg ? `/${langSeg[1]}/shop/` : '/shop/'

const routes = [
  // 独立页（无主布局）
  { path: '/login', component: () => import('@/views/login/index.vue'), meta: { public: true, noLayout: true } },
  { path: '/register', redirect: '/login' },

  // 主布局
  {
    path: '/',
    component: () => import('@/layouts/PcLayout.vue'),
    children: [
      { path: '', redirect: '/home' },
      { path: 'home', component: () => import('@/views/home/index.vue') },

      // —— 浏览与购买（核心链）——
      { path: 'patterns', component: () => import('@/views/pattern/library.vue'), meta: { breadcrumb: [{ title: '花型库' }] } },
      { path: 'pattern/:id', component: () => import('@/views/pattern/detail.vue'), meta: { breadcrumb: [{ title: '花型库', path: '/patterns' }, { title: '图案详情' }] } },
      { path: 'checkout', component: () => import('@/views/checkout/index.vue'), meta: { breadcrumb: [{ title: '花型库', path: '/patterns' }, { title: '确认订单' }] } },
      { path: 'pay/:orderNo', component: () => import('@/views/pay/index.vue'), meta: { breadcrumb: [{ title: '我的订单', path: '/orders' }, { title: '支付' }] } },
      { path: 'pay/result/:orderNo', component: () => import('@/views/pay/result.vue'), meta: { breadcrumb: [{ title: '支付结果' }] } },

      // —— 交付与账户 ——
      { path: 'downloads', component: () => import('@/views/pattern/download.vue'), meta: { breadcrumb: [{ title: '订单下载' }] } },
      { path: 'my-patterns', component: () => import('@/views/pattern/mine.vue'), meta: { breadcrumb: [{ title: '我的图案' }] } },
      { path: 'orders', component: () => import('@/views/order/list.vue'), meta: { breadcrumb: [{ title: '我的订单' }] } },
      { path: 'order/:id', component: () => import('@/views/order/detail.vue'), meta: { breadcrumb: [{ title: '我的订单', path: '/orders' }, { title: '订单详情' }] } },
      { path: 'user', component: () => import('@/views/user/index.vue'), meta: { breadcrumb: [{ title: '我的' }] } },
      { path: 'user/profile', component: () => import('@/views/user/Profile.vue'), meta: { breadcrumb: [{ title: '我的', path: '/user' }, { title: '资料' }] } },
      { path: 'coupons', component: () => import('@/views/coupon/index.vue'), meta: { breadcrumb: [{ title: '领券中心' }] } },

      // —— 支撑页 ——
      { path: 'help', component: () => import('@/views/help/index.vue'), meta: { breadcrumb: [{ title: '使用帮助' }] } },
      { path: 'about', component: () => import('@/views/about/index.vue'), meta: { breadcrumb: [{ title: '关于我们' }] } },
      { path: 'contact', component: () => import('@/views/about/index.vue'), meta: { breadcrumb: [{ title: '联系我们' }] } },
      { path: 'agreement/user', component: () => import('@/views/agreement/user.vue'), meta: { breadcrumb: [{ title: '用户协议' }] } },
      { path: 'agreement/privacy', component: () => import('@/views/agreement/privacy.vue'), meta: { breadcrumb: [{ title: '隐私政策' }] } },
    ],
  },

  // —— 旧路径兼容（实物商城时代的外链、收藏夹）——
  { path: '/products', redirect: '/patterns' },
  { path: '/product/list', redirect: '/patterns' },
  { path: '/product/:id', redirect: (to) => `/pattern/${to.params.id}` },
  { path: '/category', redirect: '/patterns' },
  { path: '/search', redirect: (to) => ({ path: '/patterns', query: { keyword: to.query.keyword || to.query.q || '' } }) },
  { path: '/cart', redirect: '/patterns' },
  { path: '/download', redirect: '/downloads' },
  { path: '/order/list', redirect: '/orders' },
  { path: '/privacy', redirect: '/agreement/privacy' },
  { path: '/shop/:id', redirect: '/patterns' },
  { path: '/brand', redirect: '/patterns' },
  { path: '/flash-sale', redirect: '/patterns' },
  { path: '/new-arrivals', redirect: '/patterns' },
  { path: '/address', redirect: '/user' },
  { path: '/address/edit', redirect: '/user' },
  { path: '/collects', redirect: '/user' },
  { path: '/my-reviews', redirect: '/user' },
  { path: '/messages', redirect: '/user' },
  { path: '/after-sale', redirect: '/user' },
  { path: '/review', redirect: '/user' },
  { path: '/distribution/:pathMatch(.*)*', redirect: '/user' },

  // 兜底 404
  { path: '/:pathMatch(.*)*', component: () => import('@/views/NotFound.vue') },
]

// 商城是站点里的一个频道，不是站点根：路由 base 跟着构建 base 走（生产 = /shop/）
// scrollBehavior：换页一律回到顶部，只有浏览器「后退/前进」才恢复原位置。
// 不写它，Vue Router 会保留上一页的滚动偏移——从一屏很长的花型库点进详情，
// 落地时直接停在详情页底部，看起来像"打开就滚到底"。
const router = createRouter({
  history: createWebHistory(ROUTER_BASE),
  routes,
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) return savedPosition
    if (to.hash) return { el: to.hash, behavior: 'smooth' }
    return { top: 0, left: 0 }
  },
})

// 公开浏览：只有"我的图案 / 我的订单 / 个人中心"等私有页才要求登录
const PUBLIC_PREFIXES = [
  '/home', '/patterns', '/pattern/', '/checkout', '/pay',
  '/download', '/downloads', '/help', '/about', '/contact', '/agreement',
]

router.beforeEach((to, from, next) => {
  if (to.meta.public || to.meta.noLayout) return next()
  if (localStorage.getItem('tllos_pc_token')) return next()
  const isPublic = PUBLIC_PREFIXES.some((p) => to.path === p || to.path.startsWith(p))
  if (isPublic) return next()
  next('/login')
})

// 浏览器标签标题跟随语言：英文站不再出现中文标题
const TITLE_EN = {
  '花型库': 'Pattern Library',
  '图案详情': 'Pattern Detail',
  '确认订单': 'Confirm Order',
  '支付': 'Payment',
  '支付结果': 'Payment Result',
  '订单下载': 'Order Download',
  '我的图案': 'My Patterns',
  '我的订单': 'My Orders',
  '订单详情': 'Order Detail',
  '我的': 'My Account',
  '资料': 'Profile',
  '领券中心': 'Coupons',
  '登录': 'Log In',
  '关于我们': 'About',
  '使用帮助': 'Help',
  '用户协议': 'User Agreement',
  '隐私政策': 'Privacy Policy',
}

const TITLE_JA = {
  '花型库': 'パターンライブラリ',
  '图案详情': 'パターン詳細',
  '确认订单': '注文内容の確認',
  '支付': 'お支払い',
  '支付结果': '決済結果',
  '订单下载': '注文ダウンロード',
  '我的图案': 'マイパターン',
  '我的订单': '注文履歴',
  '订单详情': '注文詳細',
  '我的': 'マイページ',
  '资料': 'プロフィール',
  '领券中心': 'クーポン',
  '登录': 'ログイン',
  '关于我们': '会社概要',
  '联系我们': 'お問い合わせ',
  '使用帮助': 'ヘルプ',
  '用户协议': '利用規約',
  '隐私政策': 'プライバシーポリシー',
}

router.afterEach((to) => {
  const crumbs = to.meta?.breadcrumb || []
  const last = crumbs.length ? crumbs[crumbs.length - 1].title : ''
  // 用当前界面语言判断，而不是 URL 前缀（站点默认语言不是中文时无前缀也要按该语言出标题）
  const cur = String(i18n.global.locale.value || 'zh')
  const isJa = cur === 'ja'
  const isZh = cur === 'zh' || cur === 'zh_CN'
  document.documentElement.lang = isJa ? 'ja' : (isZh ? 'zh-CN' : 'en')
  if (isJa) {
    document.title = `${TITLE_JA[last] || 'パターンライブラリ'} · TLLOS パターンライブラリ`
    return
  }
  if (!last) return
  document.title = isZh
    ? `${last} · TLLOS 花型库`
    : `${TITLE_EN[last] || 'Pattern Library'} · TLLOS Pattern Library`
})

export default router
