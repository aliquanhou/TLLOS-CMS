<template>
  <el-container class="admin-layout" :class="{ 'mobile-layout': isMobile }">
    <!-- 移动端遮罩层 -->
    <div v-if="isMobile && mobileSidebarVisible" class="mobile-mask" @click="closeMobileSidebar"></div>
    
    <el-aside 
      :width="isMobile ? (mobileSidebarVisible ? '220px' : '0px') : (appStore.sidebarCollapsed ? '64px' : '220px')" 
      class="sidebar"
      :class="{ 'mobile-sidebar': isMobile, 'mobile-sidebar-open': isMobile && mobileSidebarVisible }"
    >
      <div class="logo" @click="$router.push('/')" title="TLLOS 站点平台">
        <span v-if="!isMobile && !appStore.sidebarCollapsed">TLLOS</span>
        <span v-else>T</span>
      </div>
      <el-scrollbar class="menu-scroll">
        <el-menu :default-active="$route.path" :collapse="isMobile ? false : appStore.sidebarCollapsed" router background-color="#001529" text-color="#b7bdc6" active-text-color="#1890ff">
          <NavMenuItem
            v-for="node in navTree"
            :key="node.id"
            :node="node"
            @navigate="handleMenuClick"
          />
        </el-menu>
      </el-scrollbar>
    </el-aside>
    
    <el-container>
      <el-header class="header">
        <div class="header-left">
          <!-- 移动端汉堡菜单按钮 -->
          <el-icon v-if="isMobile" class="collapse-btn mobile-menu-btn" @click="toggleMobileSidebar">
            <Menu v-if="!mobileSidebarVisible" />
            <Close v-else />
          </el-icon>
          <el-icon v-else class="collapse-btn" @click="appStore.toggleSidebar()">
            <Fold v-if="!appStore.sidebarCollapsed" />
            <Expand v-else />
          </el-icon>
          <el-breadcrumb separator="/" class="admin-breadcrumb">
            <el-breadcrumb-item :to="{ path: '/dashboard' }">首页</el-breadcrumb-item>
            <el-breadcrumb-item v-if="breadcrumbItems.parent">{{ breadcrumbItems.parent }}</el-breadcrumb-item>
            <el-breadcrumb-item v-if="breadcrumbItems.current && breadcrumbItems.current !== '工作台'">
              {{ breadcrumbItems.current }}
            </el-breadcrumb-item>
          </el-breadcrumb>
        </div>
        <div class="header-right">
          <el-button v-if="!isMobile" type="primary" plain size="small" @click="openDoc" style="margin-right: 12px">
            📘 技术文档
          </el-button>
          <el-dropdown @command="handleLocale">
            <el-button text>{{ currentLangLabel }}</el-button>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item
                  v-for="lang in languages"
                  :key="lang.code"
                  :command="lang.code"
                >{{ lang.native }}</el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
          <el-dropdown @command="handleCommand">
            <div class="user-info">
              <el-avatar :size="32" icon="UserFilled" />
              <span v-if="!isMobile" class="username">{{ userStore.userInfo?.nickname || '管理员' }}</span>
            </div>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item command="profile">个人中心</el-dropdown-item>
                <el-dropdown-item command="logout" divided>退出登录</el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </div>
      </el-header>
      <el-main class="main-content"><router-view /></el-main>
    </el-container>
  </el-container>

  <DocDialog v-model="docVisible" :module="docModule" :page="docPage" :title="docTitle" />
  <HelpDrawer v-model="helpVisible" :module="helpModule" :page="helpPage" :title="helpTitle" />
</template>

<script setup>
import DocDrawer from "@/components/DocDrawer.vue"
import NavMenuItem from "@/components/NavMenuItem.vue"
import { ref, computed, onMounted, onUnmounted } from "vue"
import { useRoute } from "vue-router"
import { Menu, Close, Fold, Expand } from '@element-plus/icons-vue'
import { getNavigation } from '@/api/permission'
import { getI18nSetting } from '@/api/systemExtra'

const route = useRoute()
const docVisible = ref(false)
const helpVisible = ref(false)
const helpModule = ref("")
const helpPage = ref("_index")
const helpTitle = ref("帮助文档")
const docModule = ref("")
const docPage = ref("_index")
const docTitle = ref("技术文档")

// 移动端检测
const isMobile = ref(false)
const mobileSidebarVisible = ref(false)

const checkMobile = () => {
  isMobile.value = window.innerWidth < 768
  if (!isMobile.value) {
    mobileSidebarVisible.value = false
  }
}

onMounted(() => {
  checkMobile()
  window.addEventListener('resize', checkMobile)
  loadNavigation()
  syncLocaleFromSite()
})

// 后台可选语言：来自语言注册表（后台「设置 → 语言」里启用了哪些，这里就列哪些）
const languages = ref([
  { code: 'zh', native: '简体中文' },
  { code: 'en', native: 'English' },
])
const currentLangLabel = computed(() => {
  const hit = languages.value.find((l) => l.code === appStore.locale)
  return hit ? hit.native : String(appStore.locale || 'zh').toUpperCase()
})

// 首次进入（运营者没手动切过语言）跟随「站点默认语言」，一起改就一起变
const syncLocaleFromSite = async () => {
  try {
    const r = await getI18nSetting()
    const d = r?.data || {}
    if (Array.isArray(d.languages) && d.languages.length) {
      languages.value = d.languages.map((l) => ({
        code: String(l.code),
        native: String(l.native || l.name || l.code),
        direction: l.direction === 'rtl' ? 'rtl' : 'ltr',
      }))
    }
    if (localStorage.getItem('tllos_locale_user')) return
    const code = String(d.default_code || 'zh')
    const current = localStorage.getItem('tllos_locale') || 'zh'
    if (code !== current) {
      appStore.setLocale(code)
      setTimeout(() => location.reload(), 200)
    }
  } catch (e) {
    // 接口异常不影响后台使用
  }
}

onUnmounted(() => {
  window.removeEventListener('resize', checkMobile)
})

const toggleMobileSidebar = () => {
  mobileSidebarVisible.value = !mobileSidebarVisible.value
}

const closeMobileSidebar = () => {
  mobileSidebarVisible.value = false
}

const handleMenuClick = () => {
  if (isMobile.value) {
    mobileSidebarVisible.value = false
  }
}

// 路由到文档的映射
const pathToModule = {
  'dashboard': 'dashboard',
  'product': 'product',
  'goods': 'product',
  'order': 'order',
  'merchant': 'merchant',
  'shop': 'merchant',
  'user': 'user',
  'user-center': 'user',
  'distribute': 'distribute',
  'distribution': 'distribute',
  'marketing': 'marketing',
  'application': 'application',
  'app': 'application',
  'decoration': 'decorate',
  'decorate': 'decorate',
  'finance': 'finance',
  'channel': 'channel',
  'org': 'organization',
  'organization': 'organization',
  'permission': 'permission',
  'system': 'system',
  'tools': 'tools',
  'tool': 'tools',
}

const pathToPage = {
  'list': 'list',
  'index': '_index',
  'category': 'category',
  'categories': 'category',
  'comment': 'comment',
  'comments': 'comment',
  'review': 'comment',
  'brand': 'brand',
  'brands': 'brand',
  'sku': 'list',
  'type': 'list',
  'stock-warning': 'list',
  'after-sale': 'after-sale',
  'refund': 'refund',
  'log': 'list',
  'audit': 'audit',
  'account-log': 'account-log',
  'menu': 'menu',
  'permission': 'list',
  'level': 'levels',
  'levels': 'level',
  'recharge': 'recharge',
  'withdraw': 'withdraw',
  'address': 'address',
  'auth': 'real-name',
  'point': 'point',
  'points': 'point',
  'favorite': 'list',
  'favorites': 'list',
  'overview': 'overview',
  'goods': 'goods',
  'order': 'orders',
  'orders': 'orders',
  'agent': 'agents',
  'agents': 'agents',
  'apply': 'agents',
  'setting': 'settings',
  'settings': 'settings',
  'coupon': 'coupon',
  'coupons': 'coupon',
  'member-discount': 'discount',
  'discount': 'discount',
  'seckill': 'seckill',
  'seckills': 'seckill',
  'group': 'group',
  'groups': 'group',
  'pt-open': 'group',
  'deposit': 'deposit',
  'material': 'material',
  'article': 'article',
  'articles': 'article',
  'notice': 'notice',
  'announcement': 'notice',
  'collect': 'list',
  'kefu': 'kefu',
  'page': 'pages',
  'pages': 'pages',
  'tabbar': 'navigations',
  'template': 'templates',
  'templates': 'templates',
  'banner': 'banners',
  'banners': 'banners',
  'navigation': 'navigations',
  'navigations': 'navigations',
  'income': 'income',
  'settlement': 'settlement',
  'settlement-record': 'settlement',
  'config': 'basic',
  'payment': 'pay',
  'pay': 'pay',
  'express': 'logistics',
  'logistics': 'logistics',
  'delivery-type': 'logistics',
  'order-setting': 'order',
  'transaction-setting': 'order',
  'user-setting': 'order',
  'web-setting': 'basic',
  'notice-setting': 'order',
  'sms-config': 'basic',
  'storage': 'basic',
  'pay-scene': 'pay',
  'dict': 'dict',
  'hot-search': 'dict',
  'crontab': 'dict',
  'area': 'logistics',
  'express-template': 'logistics',
  'file': 'log',
  'cache': 'log',
  'info': 'basic',
  'upgrade': 'basic',
  'dept': 'dept',
  'role': 'role',
  'admin': 'admin',
  'job': 'job',
  'generator': 'generator',
  'export': 'export',
  'oa-menu': 'menu',
  'oa-reply': 'reply',
}

const pageTitleMap = {
  'list': '列表', 'index': '总览', '_index': '模块总览', 'overview': '概览',
  'category': '分类', 'comment': '评价', 'brand': '品牌',
  'after-sale': '售后管理', 'refund': '退款管理',
  'audit': '入驻审核',
  'level': '等级', 'levels': '等级',
  'agents': '分销商', 'agent': '分销商', 'orders': '订单', 'settings': '设置', 'setting': '设置',
  'coupon': '优惠券', 'discount': '会员折扣', 'seckill': '限时秒杀', 'group': '拼团活动',
  'deposit': '充值管理', 'material': '素材管理', 'article': '文章资讯', 'notice': '消息管理', 'kefu': '客服设置',
  'pages': '页面装修', 'page': '页面装修', 'template': '模板管理', 'templates': '模板管理', 'banner': '轮播图', 'banners': '轮播图', 'navigation': '导航图标', 'navigations': '导航图标', 'tabbar': '底部导航',
  'income': '订单收款', 'withdraw': '提现管理', 'settlement': '商家结算',
  'config': '渠道配置', 'menu': '菜单管理', 'reply': '自动回复',
  'dept': '部门管理', 'job': '岗位管理',
  'role': '角色管理', 'admin': '管理员管理',
  'basic': '基础配置', 'pay': '支付配置', 'logistics': '物流配置', 'order': '订单设置', 'log': '操作日志', 'dict': '数据字典',
  'generator': '代码生成器', 'export': '数据导出',
}

const openDoc = () => {
  const path = route.path
  const parts = path.split('/').filter(Boolean)
  
  let module = ''
  let page = '_index'
  let title = '技术文档'
  
  if (parts.length === 0) {
    module = 'dashboard'
    title = '工作台 - 全局架构总纲'
  } else if (parts.length === 1) {
    const rawModule = parts[0]
    module = pathToModule[rawModule] || rawModule
    title = module.charAt(0).toUpperCase() + module.slice(1) + ' - 模块总览'
  } else {
    const rawModule = parts[0]
    const rawPage = parts[1]
    module = pathToModule[rawModule] || rawModule
    page = pathToPage[rawPage] || rawPage
    title = (pageTitleMap[rawPage] || rawPage.charAt(0).toUpperCase() + rawPage.slice(1).replace(/-/g, ' ')) + ' - 技术文档'
  }
  
  docModule.value = module
  docPage.value = page
  docTitle.value = title
  docVisible.value = true
  setTimeout(() => {
    const dialog = document.querySelector(".doc-dialog")
    if (dialog) dialog.classList.add("doc-dialog-maximized")
  }, 100)
}

const openHelp = () => {
  const path = route.path
  const parts = path.split('/').filter(Boolean)
  if (parts.length === 0) {
    helpModule.value = 'dashboard'
    helpPage.value = '_index'
    helpTitle.value = '工作台 - 帮助文档'
  } else if (parts.length === 1) {
    helpModule.value = pathToModule[parts[0]] || parts[0]
    helpPage.value = '_index'
    helpTitle.value = parts[0] + ' - 模块帮助'
  } else {
    helpModule.value = pathToModule[parts[0]] || parts[0]
    helpPage.value = pathToPage[parts[1]] || parts[1]
    helpTitle.value = (pageTitleMap[parts[1]] || parts[1]) + ' - 帮助文档'
  }
  helpVisible.value = true
}

import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useAppStore } from '@/stores/app'
import { useUserStore } from '@/stores/user'
import { ElMessageBox, ElMessage } from 'element-plus'

const router = useRouter()
const { t, locale } = useI18n()
const appStore = useAppStore()
const userStore = useUserStore()

// 接口不可用时的兜底菜单（**不是真源**，仅保证后台不至于完全没有入口）。
// 真源是数据库 admin_menus：由 `php artisan menu:sync-platform` 维护，
// 经 GET /api/v1/admin/navigation 下发树形结构（J-04）。
const fallbackGroups = [
  // ── 仪表盘
  { key: 'workbench', title: '仪表盘', icon: 'Odometer', children: [
    { path: '/dashboard', title: '仪表盘', icon: 'Odometer' },
  ]},

  // ── 内容（平台地基）
  { key: 'content', title: '内容', icon: 'Document', children: [
    { path: '/content/posts', title: '文章', icon: 'Document' },
    { path: '/content/pages', title: '页面', icon: 'Files' },
    { path: '/content/terms', title: '分类', icon: 'Collection' },
    { path: '/fields/index', title: '字段', icon: 'Tickets' },
  ]},

  // ── 媒体
  { key: 'media', title: '媒体库', icon: 'Picture', children: [
    { path: '/system/media', title: '媒体库', icon: 'Picture' },
  ]},

  // ── 外观
  { key: 'appearance', title: '外观', icon: 'Brush', children: [
    { path: '/theme/index', title: '主题', icon: 'Brush' },
    { path: '/widgets/index', title: '小工具', icon: 'Grid' },
    { path: '/decoration/index', title: '页面装修', icon: 'Monitor' },
    { path: '/decoration/page', title: '装修页面', icon: 'Document' },
    { path: '/decoration/navigation', title: '导航图标', icon: 'Grid' },
    { path: '/decoration/tabbar', title: '底部导航', icon: 'Menu' },
    { path: '/decoration/banner', title: '轮播图', icon: 'Picture' },
    { path: '/decoration/template', title: '模板管理', icon: 'Files' },
  ]},

  // ── 模块（插件）
  { key: 'modules', title: '模块', icon: 'Grid', children: [
    { path: '/system/module', title: '模块与业务包', icon: 'Grid' },
  ]},

  // ── 用户
  { key: 'users', title: '用户', icon: 'User', children: [
    { path: '/user/list', title: '用户列表', icon: 'List' },
    { path: '/member/index', title: '会员中心', icon: 'UserFilled' },
    { path: '/user/level', title: '用户等级', icon: 'Medal' },
    { path: '/user/recharge', title: '充值记录', icon: 'Wallet' },
    { path: '/user/withdraw', title: '提现管理', icon: 'CreditCard' },
    { path: '/user/address', title: '收货地址', icon: 'Location' },
    { path: '/user/account-log', title: '账户日志', icon: 'Document' },
    { path: '/user/auth', title: '实名认证', icon: 'Postcard' },
    { path: '/user-center/point', title: '用户积分', icon: 'Star' },
    { path: '/user-center/favorite', title: '用户收藏', icon: 'Heart' },
  ]},

  // ── 商城（业务模块，可整体停用）
  { key: 'mall', title: '商城', icon: 'ShoppingBag', children: [
    { key: 'mall-goods', title: '商品', icon: 'Goods', children: [
      { path: '/product/list', title: '商品列表', icon: 'List' },
      { path: '/product/category', title: '商品分类', icon: 'Menu' },
      { path: '/product/comment', title: '商品评价', icon: 'ChatDotRound' },
      { path: '/product/sku', title: '商品SKU', icon: 'Grid' },
      { path: '/product/brand', title: '品牌管理', icon: 'Flag' },
      { path: '/product/type', title: '商品类型', icon: 'Collection' },
      { path: '/product/stock-warning', title: '库存预警', icon: 'Warning' },
    ]},
    { key: 'mall-order', title: '订单', icon: 'Document', children: [
      { path: '/order/list', title: '订单列表', icon: 'List' },
      { path: '/order/after-sale', title: '订单售后', icon: 'RefreshLeft' },
      { path: '/order/log', title: '订单日志', icon: 'Document' },
      { path: '/order/download-log', title: '下载凭证', icon: 'Download' },
      { path: '/cashier/index', title: '收款总览', icon: 'Money' },
    ]},
    { key: 'mall-marketing', title: '营销', icon: 'Present', children: [
      { path: '/marketing/coupon', title: '优惠券', icon: 'Ticket' },
      { path: '/marketing/member-discount', title: '会员折扣', icon: 'Discount' },
      { path: '/marketing/seckill', title: '限时秒杀', icon: 'AlarmClock' },
      { path: '/marketing/group', title: '拼团活动', icon: 'Users' },
      { path: '/marketing/pt-open', title: '拼团开团', icon: 'User' },
    ]},
    { key: 'mall-distribute', title: '分销', icon: 'Share', children: [
      { path: '/distribute/overview', title: '分销概览', icon: 'DataAnalysis' },
      { path: '/distribute/goods', title: '分销商品', icon: 'Goods' },
      { path: '/distribute/order', title: '分销订单', icon: 'Document' },
      { path: '/distribute/level', title: '分销等级', icon: 'Medal' },
      { path: '/distribute/agent', title: '分销商', icon: 'User' },
      { path: '/distribute/apply', title: '分销申请', icon: 'CircleCheck' },
      { path: '/distribute/setting', title: '分销设置', icon: 'Setting' },
    ]},
    { key: 'mall-merchant', title: '商家', icon: 'Shop', children: [
      { path: '/merchant/list', title: '商家列表', icon: 'List' },
      { path: '/merchant/audit', title: '入驻审核', icon: 'CircleCheck' },
      { path: '/merchant/category', title: '商家分类', icon: 'Menu' },
      { path: '/merchant/account-log', title: '账户日志', icon: 'Document' },
      { path: '/merchant/menu', title: '商家菜单', icon: 'Menu' },
      { path: '/merchant/permission', title: '商家权限', icon: 'Key' },
      { path: '/merchant/level', title: '商家等级', icon: 'Medal' },
    ]},
    { key: 'mall-finance', title: '财务', icon: 'Money', children: [
      { path: '/finance/income', title: '订单收款', icon: 'Money' },
      { path: '/finance/refund', title: '退款记录', icon: 'Refund' },
      { path: '/finance/withdraw', title: '提现管理', icon: 'CreditCard' },
      { path: '/finance/settlement', title: '商家结算', icon: 'AccountBook' },
      { path: '/finance/settlement-record', title: '结算记录', icon: 'Document' },
    ]},
    { key: 'mall-app', title: '应用', icon: 'Grid', children: [
      { path: '/application/deposit', title: '充值管理', icon: 'Wallet' },
      { path: '/application/material', title: '素材管理', icon: 'Picture' },
      { path: '/application/article', title: '旧版文章', icon: 'Document' },
      { path: '/application/notice', title: '消息管理', icon: 'Bell' },
      { path: '/application/announcement', title: '商城公告', icon: 'Promotion' },
      { path: '/application/collect', title: '商品采集', icon: 'Download' },
      { path: '/application/kefu', title: '客服设置', icon: 'Service' },
    ]},
  ]},

  // ── 设置
  { key: 'settings', title: '设置', icon: 'Setting', children: [
    { path: '/system/config', title: '基础配置', icon: 'Setting' },
    { path: '/system/web-setting', title: '网站设置', icon: 'Monitor' },
    { path: '/system/payment', title: '支付配置', icon: 'Wallet' },
    { path: '/system/pay-scene', title: '支付场景', icon: 'Wallet' },
    { path: '/system/express', title: '物流配置', icon: 'Van' },
    { path: '/system/delivery-type', title: '配送方式', icon: 'Van' },
    { path: '/system/express-template', title: '快递模板', icon: 'Van' },
    { path: '/system/order-setting', title: '订单设置', icon: 'Setting' },
    { path: '/system/transaction-setting', title: '交易设置', icon: 'Money' },
    { path: '/system/user-setting', title: '用户设置', icon: 'User' },
    { path: '/system/notice-setting', title: '通知设置', icon: 'Bell' },
    { path: '/system/sms-config', title: '短信配置', icon: 'Message' },
    { path: '/system/mail-config', title: '邮件配置', icon: 'Promotion' },
    { path: '/system/storage', title: '存储设置', icon: 'Folder' },
    { path: '/system/dict', title: '数据字典', icon: 'Collection' },
    { path: '/system/hot-search', title: '热门搜索', icon: 'Search' },
    { path: '/system/area', title: '地区管理', icon: 'Location' },
    { path: '/system/crontab', title: '定时任务', icon: 'AlarmClock' },
    { path: '/channel/setting', title: '渠道配置', icon: 'Connection' },
    { path: '/channel/oa-menu', title: '公众号菜单', icon: 'Menu' },
    { path: '/channel/oa-reply', title: '公众号回复', icon: 'ChatDotRound' },
    { path: '/system/cache', title: '系统缓存', icon: 'Refresh' },
    { path: '/system/info', title: '系统信息', icon: 'InfoFilled' },
    { path: '/system/upgrade', title: '系统升级', icon: 'Upload' },
    { path: '/system/log', title: '操作日志', icon: 'Document' },
  ]},

  // ── 权限
  { key: 'permission', title: '权限', icon: 'Key', children: [
    { path: '/permission/role', title: '角色管理', icon: 'UserFilled' },
    { path: '/permission/menu', title: '菜单管理', icon: 'Menu' },
    { path: '/permission/admin', title: '管理员', icon: 'User' },
    { path: '/permission/job', title: '岗位管理', icon: 'Postcard' },
    { path: '/permission/dept', title: '部门管理', icon: 'OfficeBuilding' },
    { path: '/org/index', title: '组织架构', icon: 'Share' },
  ]},

  // ── 工具
  { key: 'tools', title: '工具', icon: 'Tools', children: [
    { path: '/tools/generator', title: '代码生成器', icon: 'MagicStick' },
    { path: '/tools/export', title: '数据导出', icon: 'Download' },
    { path: '/apihub/index', title: 'API 总成', icon: 'Connection' },
    { path: '/system/file', title: '文件管理', icon: 'Folder' },
  ]},
]

// ===== 侧边栏导航：以数据库菜单为唯一真源 =====
let fallbackSeq = 0
const toNavNodes = list =>
  list.map(item => {
    const children = item.children ? toNavNodes(item.children) : []
    // 旧兜底结构里"只有一个子项的分组"是包装层，展平掉，避免多出一级
    if (!item.path && children.length === 1 && !children[0].children.length) {
      return children[0]
    }
    return {
      id: `fb-${++fallbackSeq}`,
      name: item.title,
      path: item.path || '',
      icon: item.icon,
      children
    }
  })

const navTree = ref([])

const loadNavigation = async () => {
  try {
    const res = await getNavigation()
    const list = res.data
    if (Array.isArray(list) && list.length) {
      navTree.value = list
      return
    }
    navTree.value = toNavNodes(fallbackGroups)
  } catch (e) {
    // 接口异常时静默降级，保证后台仍可操作
    navTree.value = toNavNodes(fallbackGroups)
  }
}

// ===== 多级面包屑：在导航树中反查命中路径的祖先链（支持任意层级） =====
const findTrail = (nodes, target, trail = []) => {
  for (const node of nodes) {
    const cur = trail.concat(node)
    const p = node.path
    if (p) {
      if (p === target) return cur
      if (p.includes('/:') && target.startsWith(p.split('/:')[0])) return cur
    }
    if (Array.isArray(node.children) && node.children.length) {
      const hitTrail = findTrail(node.children, target, cur)
      if (hitTrail) return hitTrail
    }
  }
  return null
}

const breadcrumbItems = computed(() => {
  const path = route.path
  if (path === '/dashboard' || path === '/') {
    return { parent: '', current: '仪表盘' }
  }

  const trail = findTrail(navTree.value, path)
  if (trail && trail.length) {
    return {
      parent: trail.slice(0, -1).map(n => n.name).join(' / '),
      current: trail[trail.length - 1].name
    }
  }

  // 兜底：用路由 meta.title
  return { parent: '', current: route.meta.title || '' }
})

const handleLocale = cmd => {
  appStore.setLocale(cmd)
  localStorage.setItem('tllos_locale_user', '1')
  locale.value = cmd
  const hit = languages.value.find((l) => l.code === cmd)
  ElMessage.success(cmd === 'zh' ? '已切换为中文' : `Language: ${hit ? hit.native : cmd}`)
  setTimeout(() => location.reload(), 300)
}
const handleCommand = async cmd => {
  if (cmd === 'logout') { await ElMessageBox.confirm('确定退出登录？', '提示', { type: 'warning' }); await userStore.logout(); router.push('/login') }
}
</script>

<style scoped>
.admin-layout { height: 100vh; }
.sidebar { background: #001529; transition: width 0.3s; overflow: hidden; }
.logo { height: 60px; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 16px; font-weight: bold; border-bottom: 1px solid #1f2d3d; cursor: pointer; }
.menu-scroll { height: calc(100vh - 60px); overflow-y: auto; overflow-x: hidden; }
.sidebar :deep(.el-menu) { border-right: none; }
/* 子菜单展开不依赖 max-height 动画：某些环境（rAF 被节流的浏览器壳）动画会停在
   max-height:0 的初始帧，子项照样渲染却把后面的菜单压在上面，视觉上就是"菜单叠字"。
   这里直接关掉该容器的收缩动画，展开即全高，宁可少一个动效也不让布局错。 */
.sidebar :deep(.el-sub-menu .el-menu) { max-height: none !important; overflow: visible; }
.sidebar :deep(.el-menu--inline) { transition: none !important; }
.header { background: #fff; display: flex; align-items: center; justify-content: space-between; box-shadow: 0 1px 4px rgba(0,0,0,.08); padding: 0 20px; }
.header-left { display: flex; align-items: center; gap: 16px; min-width: 0; flex: 1; }
.collapse-btn { font-size: 20px; cursor: pointer; color: #606266; flex-shrink: 0; }
.admin-breadcrumb { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.header-right { display: flex; align-items: center; gap: 16px; }
.user-info { display: flex; align-items: center; gap: 8px; cursor: pointer; }
.username { font-size: 14px; color: #303133; }
.main-content { background: #f0f2f5; padding: 20px; overflow-y: auto; }

/* 移动端响应式样式 */
.mobile-layout .sidebar {
  position: fixed;
  top: 0;
  left: 0;
  height: 100vh;
  z-index: 1000;
  box-shadow: 2px 0 8px rgba(0,0,0,0.15);
}
.mobile-layout .mobile-sidebar {
  width: 0 !important;
  transform: translateX(-100%);
  transition: transform 0.3s ease, width 0.3s ease;
}
.mobile-layout .mobile-sidebar-open {
  width: 220px !important;
  transform: translateX(0);
}
.mobile-mask {
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(0,0,0,0.5);
  z-index: 999;
}
.mobile-menu-btn {
  font-size: 22px;
}

/* 移动端全局优化 */
@media (max-width: 768px) {
  .header {
    padding: 0 12px;
    height: 56px;
  }
  .header-left {
    gap: 10px;
  }
  .header-right {
    gap: 8px;
  }
  .main-content {
    padding: 12px;
  }
  .logo {
    height: 56px;
  }
  .menu-scroll {
    height: calc(100vh - 56px);
  }
  .admin-breadcrumb {
    font-size: 13px;
  }
}

/* 超小屏幕优化 */
@media (max-width: 480px) {
  .admin-breadcrumb {
    font-size: 12px;
  }
  .main-content {
    padding: 8px;
  }
}
</style>
