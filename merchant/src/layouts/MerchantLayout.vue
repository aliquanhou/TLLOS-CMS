<template>
  <el-container class="merchant-layout" :class="{ 'mobile-layout': isMobile }">
    <!-- 移动端遮罩 -->
    <div v-if="isMobile && mobileSidebarVisible" class="mobile-mask" @click="closeMobileSidebar"></div>

    <el-aside
      :width="isMobile ? (mobileSidebarVisible ? '220px' : '0px') : (sidebarCollapsed ? '64px' : '220px')"
      class="sidebar"
      :class="{ 'mobile-sidebar': isMobile, 'mobile-sidebar-open': isMobile && mobileSidebarVisible }"
    >
      <div class="logo" @click="$router.push('/dashboard')">
        <span v-if="!isMobile && !sidebarCollapsed">TLLOS 商家后台</span>
        <span v-else>T</span>
      </div>
      <el-scrollbar class="menu-scroll">
        <el-menu
          :default-active="$route.path"
          :collapse="isMobile ? false : sidebarCollapsed"
          router
          background-color="#001529"
          text-color="#b7bdc6"
          active-text-color="#409eff"
        >
          <el-menu-item index="/dashboard">
            <el-icon><Odometer /></el-icon>
            <template #title>工作台</template>
          </el-menu-item>

          <el-sub-menu index="product">
            <template #title>
              <el-icon><Goods /></el-icon><span>商品管理</span>
            </template>
            <el-menu-item index="/product/list">商品列表</el-menu-item>
            <el-menu-item index="/product/category">商品分类</el-menu-item>
            <el-menu-item index="/product/review">商品评价</el-menu-item>
          </el-sub-menu>

          <el-sub-menu index="order">
            <template #title>
              <el-icon><Document /></el-icon><span>订单管理</span>
            </template>
            <el-menu-item index="/order/list">订单列表</el-menu-item>
            <el-menu-item index="/order/after-sale">售后管理</el-menu-item>
          </el-sub-menu>

          <el-sub-menu index="marketing">
            <template #title>
              <el-icon><Present /></el-icon><span>营销管理</span>
            </template>
            <el-menu-item index="/marketing/coupon">优惠券</el-menu-item>
            <el-menu-item index="/marketing/seckill">秒杀活动</el-menu-item>
          </el-sub-menu>

          <el-sub-menu index="finance">
            <template #title>
              <el-icon><Money /></el-icon><span>财务管理</span>
            </template>
            <el-menu-item index="/finance/list">财务明细</el-menu-item>
            <el-menu-item index="/finance/settlement">结算管理</el-menu-item>
          </el-sub-menu>

          <el-menu-item index="/data/overview">
            <el-icon><DataAnalysis /></el-icon>
            <template #title>数据概览</template>
          </el-menu-item>

          <el-menu-item index="/shop/info">
            <el-icon><Setting /></el-icon>
            <template #title>店铺设置</template>
          </el-menu-item>
        </el-menu>
      </el-scrollbar>
    </el-aside>

    <el-container>
      <el-header class="header">
        <div class="header-left">
          <el-icon v-if="isMobile" class="collapse-btn mobile-menu-btn" @click="toggleMobileSidebar">
            <Menu v-if="!mobileSidebarVisible" />
            <Close v-else />
          </el-icon>
          <el-icon v-else class="collapse-btn" @click="toggleSidebar">
            <Fold v-if="!sidebarCollapsed" />
            <Expand v-else />
          </el-icon>

          <!-- 面包屑 -->
          <el-breadcrumb separator="/" class="breadcrumb">
            <el-breadcrumb-item :to="{ path: '/dashboard' }">首页</el-breadcrumb-item>
            <el-breadcrumb-item v-if="breadcrumb.parent">{{ breadcrumb.parent }}</el-breadcrumb-item>
            <el-breadcrumb-item v-if="breadcrumb.current && breadcrumb.current !== '工作台'">
              {{ breadcrumb.current }}
            </el-breadcrumb-item>
          </el-breadcrumb>
        </div>

        <div class="header-right">
          <el-dropdown @command="handleCommand">
            <div class="user-info">
              <el-avatar :size="32" icon="UserFilled" />
              <span v-if="!isMobile" class="username">{{ userInfo.nickname || '商家' }}</span>
              <el-icon><ArrowDown /></el-icon>
            </div>
            <template #dropdown>
              <el-dropdown-menu>
                <el-dropdown-item command="logout">退出登录</el-dropdown-item>
              </el-dropdown-menu>
            </template>
          </el-dropdown>
        </div>
      </el-header>

      <el-main class="main-content"><router-view /></el-main>
    </el-container>
  </el-container>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import {
  Menu, Close, Fold, Expand, ArrowDown,
  Odometer, Goods, Document, Present, Money, DataAnalysis, Setting, UserFilled
} from '@element-plus/icons-vue'

const router = useRouter()
const route = useRoute()
const userInfo = ref({})

// ===== 自适应 =====
const isMobile = ref(false)
const mobileSidebarVisible = ref(false)
const sidebarCollapsed = ref(false)

const checkMobile = () => {
  isMobile.value = window.innerWidth < 768
  if (!isMobile.value) mobileSidebarVisible.value = false
}
onMounted(() => {
  checkMobile()
  window.addEventListener('resize', checkMobile)
  const info = localStorage.getItem('tllos_merchant_user')
  if (info) userInfo.value = JSON.parse(info)
})
onUnmounted(() => window.removeEventListener('resize', checkMobile))

const toggleMobileSidebar = () => { mobileSidebarVisible.value = !mobileSidebarVisible.value }
const closeMobileSidebar = () => { mobileSidebarVisible.value = false }
const toggleSidebar = () => { sidebarCollapsed.value = !sidebarCollapsed.value }

// ===== 面包屑：根据当前路由反查菜单层级 =====
// 菜单路径 -> [父级标题, 当前页标题]
const breadcrumbMap = {
  '/dashboard':          { parent: '',        current: '工作台' },
  '/product/list':       { parent: '商品管理', current: '商品列表' },
  '/product/create':     { parent: '商品管理', current: '新增商品' },
  '/product/category':   { parent: '商品管理', current: '商品分类' },
  '/product/review':     { parent: '商品管理', current: '商品评价' },
  '/order/list':         { parent: '订单管理', current: '订单列表' },
  '/order/after-sale':   { parent: '订单管理', current: '售后管理' },
  '/marketing/coupon':   { parent: '营销管理', current: '优惠券' },
  '/marketing/seckill':  { parent: '营销管理', current: '秒杀活动' },
  '/finance/list':       { parent: '财务管理', current: '财务明细' },
  '/finance/settlement': { parent: '财务管理', current: '结算管理' },
  '/data/overview':      { parent: '',        current: '数据概览' },
  '/shop/info':          { parent: '',        current: '店铺设置' },
}

const breadcrumb = computed(() => {
  // 精确匹配
  if (breadcrumbMap[route.path]) return breadcrumbMap[route.path]
  // 动态路由匹配（如 /product/edit/123, /order/detail/456）
  const path = route.path
  if (path.startsWith('/product/edit/')) return { parent: '商品管理', current: '编辑商品' }
  if (path.startsWith('/order/detail/')) return { parent: '订单管理', current: '订单详情' }
  // 兜底：用路由 meta.title
  return { parent: '', current: route.meta.title || '' }
})

const handleCommand = (cmd) => {
  if (cmd === 'logout') {
    localStorage.removeItem('tllos_merchant_token')
    localStorage.removeItem('tllos_merchant_user')
    ElMessage.success('已退出')
    router.push('/login')
  }
}
</script>

<style scoped>
.merchant-layout { height: 100vh; }
.sidebar { background: #001529; transition: width 0.3s; overflow: hidden; }
.logo {
  height: 60px; display: flex; align-items: center; justify-content: center;
  color: #fff; font-size: 16px; font-weight: bold;
  border-bottom: 1px solid #1f2d3d; cursor: pointer; white-space: nowrap;
}
.menu-scroll { height: calc(100vh - 60px); }
.sidebar :deep(.el-menu) { border-right: none; }

.header {
  background: #fff; display: flex; align-items: center; justify-content: space-between;
  box-shadow: 0 1px 4px rgba(0,0,0,.08); padding: 0 20px; height: 60px;
}
.header-left { display: flex; align-items: center; gap: 16px; min-width: 0; flex: 1; }
.collapse-btn { font-size: 20px; cursor: pointer; color: #606266; }
.breadcrumb { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.header-right { display: flex; align-items: center; gap: 16px; flex-shrink: 0; }
.user-info { display: flex; align-items: center; gap: 8px; cursor: pointer; }
.username { font-size: 14px; color: #303133; }
.main-content { background: #f0f2f5; padding: 20px; overflow-y: auto; }

/* 移动端 */
.mobile-layout .sidebar {
  position: fixed; top: 0; left: 0; height: 100vh; z-index: 1000;
  box-shadow: 2px 0 8px rgba(0,0,0,0.15);
}
.mobile-layout .mobile-sidebar {
  width: 0 !important; transform: translateX(-100%);
  transition: transform 0.3s ease, width 0.3s ease;
}
.mobile-layout .mobile-sidebar-open {
  width: 220px !important; transform: translateX(0);
}
.mobile-mask {
  position: fixed; top: 0; left: 0; width: 100%; height: 100%;
  background: rgba(0,0,0,0.5); z-index: 999;
}
.mobile-menu-btn { font-size: 22px; flex-shrink: 0; }

@media (max-width: 768px) {
  .header { padding: 0 12px; height: 56px; }
  .header-left { gap: 10px; }
  .header-right { gap: 8px; }
  .main-content { padding: 12px; }
  .logo { height: 56px; }
  .menu-scroll { height: calc(100vh - 56px); }
  .breadcrumb { font-size: 13px; }
}
@media (max-width: 480px) {
  .main-content { padding: 8px; }
}
</style>
