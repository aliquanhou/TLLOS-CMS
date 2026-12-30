import { createRouter, createWebHistory } from 'vue-router'
import mallRoutes from './mallRoutes'
import { retranslate } from '@/i18n/dom-translate'

const routes = [
  { path: '/login', name: 'Login', component: () => import('@/views/login/index.vue'), meta: { public: true } },
  {
    path: '/', component: () => import('@/layouts/AdminLayout.vue'), redirect: '/dashboard',
    children: [
      // 工作台
      { path: 'dashboard', name: 'Dashboard', component: () => import('@/views/dashboard/index.vue'), meta: { title: '工作台' } },
      // 内容（平台地基：文章 / 页面 / 分类）
      { path: 'content/posts', name: 'ContentPosts', component: () => import('@/views/content/posts.vue'), meta: { title: '文章', postType: 'post', one: '文章' } },
      { path: 'content/pages', name: 'ContentPages', component: () => import('@/views/content/posts.vue'), meta: { title: '页面', postType: 'page', one: '页面' } },
      // 后台新建的内容类型：同一个列表组件，类型从路由参数来
      { path: 'content/type/:type', name: 'ContentTypePosts', component: () => import('@/views/content/posts.vue'), meta: { title: '内容', one: '内容' } },
      { path: 'content/edit', name: 'ContentEdit', component: () => import('@/views/content/edit.vue'), meta: { title: '编辑内容' } },
      { path: 'content/terms', name: 'ContentTerms', component: () => import('@/views/content/terms.vue'), meta: { title: '分类管理' } },
  { path: 'widgets/index', name: 'WidgetsIndex', component: () => import('@/views/content/widgets.vue'), meta: { title: '小工具' } },
  { path: 'fields/index', name: 'FieldsIndex', component: () => import('@/views/content/fields.vue'), meta: { title: '字段' } },
      // 商品管理
      // 订单管理
      // 商家管理
      // 用户管理
      { path: 'user/list', name: 'UserList', component: () => import('@/views/user/list.vue'), meta: { title: '用户列表' } },
      { path: 'user/level', name: 'UserLevel', component: () => import('@/views/user/level.vue'), meta: { title: '用户等级' } },
      { path: 'user/recharge', name: 'UserRecharge', component: () => import('@/views/user/recharge.vue'), meta: { title: '充值记录' } },
      { path: 'user/withdraw', name: 'UserWithdraw', component: () => import('@/views/user/withdraw.vue'), meta: { title: '提现管理' } },
      { path: 'user/address', name: 'UserAddress', component: () => import('@/views/user/address.vue'), meta: { title: '收货地址' } },
      { path: 'user/account-log', name: 'UserAccountLog', component: () => import('@/views/user/account-log.vue'), meta: { title: '账户日志' } },
      { path: 'user/auth', name: 'UserAuth', component: () => import('@/views/user/auth.vue'), meta: { title: '实名认证' } },
      { path: 'member/index', name: 'MemberCenter', component: () => import('@/views/member/index.vue'), meta: { title: '会员中心' } },
      { path: 'apihub/index', name: 'ApiHub', component: () => import('@/views/apihub/index.vue'), meta: { title: 'API 总成' } },
      { path: 'user-center/point', name: 'UserPoint', component: () => import('@/views/user-center/point.vue'), meta: { title: '用户积分' } },
      { path: 'user-center/favorite', name: 'UserFavorite', component: () => import('@/views/user-center/favorite.vue'), meta: { title: '用户收藏' } },
      // 分销管理
      // 营销管理
      // 应用管理
      { path: 'application/deposit', name: 'AppDeposit', component: () => import('@/views/application/deposit.vue'), meta: { title: '充值管理' } },
      { path: 'application/material', name: 'AppMaterial', component: () => import('@/views/application/material.vue'), meta: { title: '素材管理' } },
      { path: 'application/article', name: 'AppArticle', component: () => import('@/views/application/article.vue'), meta: { title: '文章资讯' } },
      { path: 'application/notice', name: 'AppNotice', component: () => import('@/views/application/notice.vue'), meta: { title: '消息管理' } },
      { path: 'application/announcement', name: 'AppAnnouncement', component: () => import('@/views/application/announcement.vue'), meta: { title: '商城公告' } },
      { path: 'application/collect', name: 'AppCollect', component: () => import('@/views/application/collect.vue'), meta: { title: '商品采集' } },
      { path: 'application/kefu', name: 'AppKefu', component: () => import('@/views/application/kefu.vue'), meta: { title: '客服设置' } },
      // 装修管理
      { path: 'decoration/index', name: 'Decoration', component: () => import('@/views/decoration/index.vue'), meta: { title: '页面装修' } },
      { path: 'theme/index', name: 'ThemeIndex', component: () => import('@/views/decorate/theme.vue'), meta: { title: '主题' } },
      { path: 'site/nav', name: 'SiteNav', component: () => import('@/views/decorate/nav.vue'), meta: { title: '站点菜单' } },
      { path: 'decoration/editor/:id', name: 'DecorationEditor', component: () => import('@/views/decoration/editor.vue'), meta: { title: '可视化装修' } },
      { path: 'decoration/template', name: 'DecorationTemplate', component: () => import('@/views/decoration/template.vue'), meta: { title: '模板管理' } },
      { path: 'decoration/banner', name: 'DecorationBanner', component: () => import('@/views/decoration/banner.vue'), meta: { title: '轮播图管理' } },
      { path: 'decoration/navigation', name: 'DecorationNavigation', component: () => import('@/views/decoration/navigation.vue'), meta: { title: '导航管理' } },
      { path: 'decoration/page', name: 'DecorationPage', component: () => import('@/views/decoration/page.vue'), meta: { title: '装修页面' } },
      { path: 'decoration/tabbar', name: 'DecorationTabbar', component: () => import('@/views/decoration/tabbar.vue'), meta: { title: '底部导航' } },
      // 财务管理
      // 渠道设置
      { path: 'channel/index', name: 'ChannelIndex', component: () => import('@/views/channel/index.vue'), meta: { title: '渠道列表' } },
      { path: 'channel/setting', name: 'ChannelSetting', component: () => import('@/views/channel/setting.vue'), meta: { title: '渠道配置' } },
      { path: 'channel/oa-menu', name: 'ChannelOaMenu', component: () => import('@/views/channel/oa-menu.vue'), meta: { title: '公众号菜单' } },
      { path: 'channel/oa-reply', name: 'ChannelOaReply', component: () => import('@/views/channel/oa-reply.vue'), meta: { title: '公众号回复' } },
      // 组织管理
      { path: 'org/index', name: 'Org', component: () => import('@/views/org/index.vue'), meta: { title: '组织架构' } },
      // 权限管理
      { path: 'permission/role', name: 'PermissionRole', component: () => import('@/views/permission/role.vue'), meta: { title: '角色管理' } },
      { path: 'permission/menu', name: 'PermissionMenu', component: () => import('@/views/permission/menu.vue'), meta: { title: '菜单管理' } },
      { path: 'permission/admin', name: 'PermissionAdmin', component: () => import('@/views/permission/admin.vue'), meta: { title: '管理员' } },
      { path: 'permission/job', name: 'PermissionJob', component: () => import('@/views/permission/job.vue'), meta: { title: '岗位管理' } },
      { path: 'permission/dept', name: 'PermissionDept', component: () => import('@/views/permission/dept.vue'), meta: { title: '部门管理' } },
      // 系统设置
      { path: 'system/config-center', name: 'ConfigCenter', component: () => import('@/views/system/configCenter.vue'), meta: { title: '配置中心' } },
      { path: 'system/config', name: 'SystemConfig', component: () => import('@/views/system/config.vue'), meta: { title: '基础配置' } },
      { path: 'system/payment', name: 'SystemPayment', component: () => import('@/views/system/payment.vue'), meta: { title: '支付配置' } },
      { path: 'system/map-config', name: 'MapConfig', component: () => import('@/views/system/mapConfig.vue'), meta: { title: '地图服务配置' } },
      { path: 'system/device-redirect', name: 'DeviceRedirect', component: () => import('@/views/system/deviceRedirect.vue'), meta: { title: '首页设备跳转配置' } },
      { path: 'system/express', name: 'SystemExpress', component: () => import('@/views/system/express.vue'), meta: { title: '物流配置' } },
      { path: 'system/delivery-type', name: 'SystemDeliveryType', component: () => import('@/views/system/delivery-type.vue'), meta: { title: '配送方式' } },
      { path: 'system/order-setting', name: 'SystemOrderSetting', component: () => import('@/views/system/order-setting.vue'), meta: { title: '订单设置' } },
      { path: 'system/transaction-setting', name: 'SystemTransactionSetting', component: () => import('@/views/system/transaction-setting.vue'), meta: { title: '交易设置' } },
      { path: 'system/user-setting', name: 'SystemUserSetting', component: () => import('@/views/system/user-setting.vue'), meta: { title: '用户设置' } },
      { path: 'system/web-setting', name: 'SystemWebSetting', component: () => import('@/views/system/web-setting.vue'), meta: { title: '网站设置' } },
      { path: 'system/notice-setting', name: 'SystemNoticeSetting', component: () => import('@/views/system/notice-setting.vue'), meta: { title: '通知设置' } },
      { path: 'system/sms-config', name: 'SystemSmsConfig', component: () => import('@/views/system/sms-config.vue'), meta: { title: '短信配置' } },
      { path: 'system/mail-config', name: 'SystemMailConfig', component: () => import('@/views/system/mail-config.vue'), meta: { title: '邮件配置' } },
      { path: 'system/storage', name: 'SystemStorage', component: () => import('@/views/system/storage.vue'), meta: { title: '存储设置' } },
      { path: 'seo/settings', name: 'SeoSettings', component: () => import('@/views/seo/settings.vue'), meta: { title: 'SEO 配置' } },
      { path: 'seo/pages', name: 'SeoPages', component: () => import('@/views/seo/pages.vue'), meta: { title: '页面 SEO' } },
      { path: 'seo/redirects', name: 'SeoRedirects', component: () => import('@/views/seo/redirects.vue'), meta: { title: '301 跳转' } },
      { path: 'system/storage-config', name: 'SystemStorageConfig', component: () => import('@/views/system/storage-config.vue'), meta: { title: '存储配置' } },
      { path: 'system/pay-scene', name: 'SystemPayScene', component: () => import('@/views/system/pay-scene.vue'), meta: { title: '支付场景' } },
      { path: 'system/dict', name: 'SystemDict', component: () => import('@/views/system/dict.vue'), meta: { title: '数据字典' } },
      { path: 'system/hot-search', name: 'SystemHotSearch', component: () => import('@/views/system/hot-search.vue'), meta: { title: '热门搜索' } },
      { path: 'system/crontab', name: 'SystemCrontab', component: () => import('@/views/system/crontab.vue'), meta: { title: '定时任务' } },
      { path: 'system/area', name: 'SystemArea', component: () => import('@/views/system/area.vue'), meta: { title: '地区管理' } },
      { path: 'system/express-template', name: 'SystemExpressTemplate', component: () => import('@/views/system/express-template.vue'), meta: { title: '快递模板' } },
      { path: 'system/file', name: 'SystemFile', component: () => import('@/views/system/file.vue'), meta: { title: '文件管理' } },
      { path: 'system/cache', name: 'SystemCache', component: () => import('@/views/system/cache.vue'), meta: { title: '系统缓存' } },
      { path: 'system/module', name: 'SystemModule', component: () => import('@/views/system/module.vue'), meta: { title: '模块与业务包' } },
      { path: 'system/languages', name: 'SystemLanguages', component: () => import('@/views/system/languages.vue'), meta: { title: '多语言' } },
      { path: 'system/translations', name: 'SystemTranslations', component: () => import('@/views/system/translations.vue'), meta: { title: '内容翻译' } },
      { path: 'system/media', name: 'SystemMedia', component: () => import('@/views/system/media.vue'), meta: { title: '媒体库' } },
      { path: 'system/info', name: 'SystemInfo', component: () => import('@/views/system/info.vue'), meta: { title: '系统信息' } },
      { path: 'system/upgrade', name: 'SystemUpgrade', component: () => import('@/views/system/upgrade.vue'), meta: { title: '系统升级' } },
      { path: 'system/log', name: 'SystemLog', component: () => import('@/views/system/log.vue'), meta: { title: '操作日志' } },
      // 开发工具
      { path: 'tools/generator', name: 'ToolsGenerator', component: () => import('@/views/tools/generator.vue'), meta: { title: '代码生成器' } },
      { path: 'tools/export', name: 'ToolsExport', component: () => import('@/views/tools/export.vue'), meta: { title: '数据导出' } },
  // 业务包自带的后台页面（商城等）。包没装时 mallRoutes 是空数组，这里什么也不注册。
  ...mallRoutes,
  // 兜底：没注册的路径（业务包已卸、旧书签还指着它的页面）回控制台，不白屏
  { path: ':pathMatch(.*)*', name: 'NotFound', redirect: '/dashboard' },
    ]
  }
]

const router = createRouter({ history: createWebHistory(import.meta.env.BASE_URL), routes })
router.beforeEach((to, from, next) => {
  const token = localStorage.getItem('tllos_admin_token')
  if (to.meta.public) return next()
  if (!token) return next('/login')
  next()
})

// 换页后补扫一次界面文字：新页面的数据是异步渲染的，
// MutationObserver 一般能覆盖，这里再兜一层，避免偶发的「个别文字没译」。
router.afterEach(() => {
  setTimeout(() => retranslate(), 120)
})
export default router
