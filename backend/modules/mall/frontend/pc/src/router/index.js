import { createRouter, createWebHistory } from 'vue-router'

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
const router = createRouter({ history: createWebHistory(import.meta.env.BASE_URL), routes })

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

export default router
