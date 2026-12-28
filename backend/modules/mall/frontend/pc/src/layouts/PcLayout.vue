<template>
  <div class="pc-layout">
    <!-- 顶部状态条（数字资产口径） -->
    <div class="topstrip" v-if="!isMobile">
      <div class="pt-container topstrip__inner">
        <div class="topstrip__left">
          <span class="live"></span>
          <b class="pt-mono">{{ stats.total || '—' }}</b> 款花型在库
          <i>·</i> 统一 <b class="pt-mono">¥{{ stats.min_price || '—' }}</b>
          <i>·</i> 填手机号或邮箱 + 密码，下单即开通
        </div>
        <div class="topstrip__right">
          <router-link to="/download">已有订单？凭单号直接下载</router-link>
        </div>
      </div>
    </div>

    <!-- 主头部 -->
    <header class="hdr">
      <div class="pt-container hdr__inner">
        <button v-if="isMobile" class="hdr__menu" @click="drawer = true">
          <el-icon :size="20"><Menu /></el-icon>
        </button>

        <router-link to="/home" class="brand">
          <span class="brand__mark">T</span>
          <span class="brand__text">TLLOS<em>花型库</em></span>
        </router-link>

        <div class="hdr__search" v-if="!isMobile">
          <el-icon :size="15"><Search /></el-icon>
          <input
            v-model="kw"
            type="text"
            placeholder="搜索花型编号或关键词，如 J007 / 几何"
            @keyup.enter="doSearch"
          />
          <button @click="doSearch">搜索</button>
        </div>

        <nav class="hdr__nav" v-if="!isMobile">
          <router-link to="/patterns">花型库</router-link>
          <!-- 内容页是服务端渲染的真 HTML（模板层级），所以用原生 a 整页跳转 -->
          <a href="/articles">内容</a>
          <router-link to="/my-patterns">我的图案</router-link>
          <router-link to="/coupons">领券中心</router-link>
          <router-link to="/download">订单下载</router-link>
          <router-link to="/user" class="hdr__account">
            <el-icon :size="15"><User /></el-icon> 我的
          </router-link>
        </nav>
      </div>
    </header>

    <!-- 分类条（桌面） -->
    <nav class="catbar" v-if="!isMobile">
      <div class="pt-container catbar__inner">
        <router-link
          to="/patterns"
          class="catbar__item"
          :class="{ 'is-active': $route.path === '/patterns' && !$route.query.category_id }"
        >全部花型</router-link>
        <router-link
          v-for="c in categories"
          :key="c.id"
          :to="'/patterns?category_id=' + c.id"
          class="catbar__item"
          :class="{ 'is-active': String($route.query.category_id) === String(c.id) }"
        >{{ c.name }}<sup v-if="c.count" class="pt-mono">{{ c.count }}</sup></router-link>
      </div>
    </nav>

    <!-- 分类横滚（移动） -->
    <nav class="mcat" v-else>
      <router-link to="/patterns" class="mcat__item">全部</router-link>
      <router-link
        v-for="c in categories"
        :key="c.id"
        :to="'/patterns?category_id=' + c.id"
        class="mcat__item"
      >{{ c.name }}</router-link>
    </nav>

    <!-- 内容 -->
    <main class="main">
      <router-view v-slot="{ Component }">
        <transition name="fade" mode="out-in">
          <component :is="Component" />
        </transition>
      </router-view>
    </main>

    <!-- 页脚 -->
    <footer class="ftr" v-if="!isMobile">
      <div class="pt-container">
        <div class="ftr__top">
          <div class="ftr__brand">
            <div class="ftr__logo">TLLOS<span>花型库</span></div>
            <p>针织提花 BMP 图案原文件库<br />挑款 · 付款 · 立即下载 · 直接上机</p>
            <div class="ftr__contact">
              <span><el-icon :size="13"><Phone /></el-icon> 0532-85501573</span>
              <span><el-icon :size="13"><Message /></el-icon> service@tllos.com</span>
            </div>
          </div>

          <div class="ftr__cols">
            <div class="ftr__col">
              <h4>图案说明</h4>
              <span>BMP 原始像素</span>
              <span>8 / 16 / 256 色</span>
              <span>四方连续可循环</span>
              <span>标注花宽 × 花高</span>
            </div>
            <div class="ftr__col">
              <h4>购买与下载</h4>
              <router-link to="/help">下单与下载流程</router-link>
              <router-link to="/help">支付方式说明</router-link>
              <router-link to="/download">凭订单号下载</router-link>
              <router-link to="/my-patterns">我的图案</router-link>
            </div>
            <div class="ftr__col">
              <h4>授权范围</h4>
              <span>可用于生产打样</span>
              <span>可用于自有产品</span>
              <span>不得转售原文件</span>
              <span>不得二次分发</span>
            </div>
            <div class="ftr__col">
              <h4>支持</h4>
              <router-link to="/help">导入 CAD 教程</router-link>
              <router-link to="/help">常见问题</router-link>
              <router-link to="/about">关于我们</router-link>
              <router-link to="/agreement/user">用户协议</router-link>
            </div>
          </div>
        </div>

        <div class="ftr__bottom">
          <span>© 2026 TLLOS 花型库</span>
          <span>鲁ICP备2025191415号-2</span>
          <span class="ftr__note">数字内容商品，文件交付后不支持退换</span>
        </div>
      </div>
    </footer>

    <!-- 移动端底部导航 -->
    <nav class="mbnav" v-if="isMobile">
      <router-link to="/home" class="mbnav__item" :class="{ active: $route.path === '/home' }">
        <el-icon :size="20"><HomeFilled /></el-icon><span>首页</span>
      </router-link>
      <router-link to="/patterns" class="mbnav__item" :class="{ active: $route.path === '/patterns' }">
        <el-icon :size="20"><Grid /></el-icon><span>花型库</span>
      </router-link>
      <router-link to="/download" class="mbnav__item" :class="{ active: $route.path === '/download' }">
        <el-icon :size="20"><Download /></el-icon><span>下载</span>
      </router-link>
      <router-link :to="userStore.isLogin ? '/user' : '/login'" class="mbnav__item" :class="{ active: ['/user', '/login'].includes($route.path) }">
        <el-icon :size="20"><User /></el-icon><span>{{ userStore.isLogin ? '我的' : '登录' }}</span>
      </router-link>
    </nav>

    <!-- 移动端抽屉 -->
    <el-drawer v-model="drawer" direction="ltr" size="78%" :with-header="false">
      <div class="mdrawer">
        <div class="mdrawer__head">
          <span class="brand__mark">T</span>
          <b>TLLOS 花型库</b>
        </div>
        <div class="mdrawer__search">
          <input v-model="kw" placeholder="花型编号 / 关键词" @keyup.enter="doSearch" />
          <button @click="doSearch">搜</button>
        </div>
        <div class="mdrawer__account">
          <template v-if="userStore.isLogin">
            <div class="mdrawer__acc">
              <span class="mdrawer__avatar">{{ avatarText }}</span>
              <div class="mdrawer__acc-info">
                <b>{{ userStore.userInfo?.nickname || '会员' }}</b>
                <em>{{ userStore.userInfo?.mobile || userStore.userInfo?.email || userStore.userInfo?.account || '' }}</em>
              </div>
            </div>
            <div class="mdrawer__acc-btns">
              <router-link to="/user" class="mdrawer__acc-btn is-primary" @click="drawer = false">会员中心</router-link>
              <button class="mdrawer__acc-btn" @click="onLogout">退出登录</button>
            </div>
          </template>
          <template v-else>
            <div class="mdrawer__acc-btns">
              <router-link to="/login" class="mdrawer__acc-btn is-primary" @click="drawer = false">登录 / 开通会员</router-link>
            </div>
            <p class="mdrawer__acc-tip">下单时填手机号或邮箱 + 密码即开通；已有账号可直接登录</p>
          </template>
        </div>
        <div class="mdrawer__group">
          <div class="mdrawer__title">按风格</div>
          <router-link
            v-for="c in categories"
            :key="c.id"
            :to="'/patterns?category_id=' + c.id"
            class="mdrawer__link"
            @click="drawer = false"
          >{{ c.name }}<span class="pt-mono">{{ c.count }}</span></router-link>
        </div>
        <div class="mdrawer__group">
          <div class="mdrawer__title">常用</div>
          <router-link to="/patterns" class="mdrawer__link" @click="drawer = false">全部花型</router-link>
          <a href="/articles" class="mdrawer__link">内容</a>
          <router-link to="/my-patterns" class="mdrawer__link" @click="drawer = false">我的图案</router-link>
          <router-link to="/coupons" class="mdrawer__link" @click="drawer = false">领券中心</router-link>
          <router-link to="/download" class="mdrawer__link" @click="drawer = false">订单下载</router-link>
          <router-link to="/help" class="mdrawer__link" @click="drawer = false">帮助</router-link>
        </div>
      </div>
    </el-drawer>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import {
  Menu, Search, User, HomeFilled, Grid, Download, Phone, Message,
} from '@element-plus/icons-vue'
import { getPatternCategories, getPatternStats } from '@/api/pattern'
import { useUserStore } from '@/stores/user'

const router = useRouter()
const route = useRoute()
const userStore = useUserStore()

const isMobile = ref(window.innerWidth < 768)
const drawer = ref(false)
const kw = ref('')
const categories = ref([])
const stats = ref({ total: 0, min_price: null })

const avatarText = computed(() => {
  const u = userStore.userInfo || {}
  const src = String(u.nickname || u.mobile || u.email || 'T')
  return src.slice(0, 1).toUpperCase()
})

const onLogout = async () => {
  await userStore.logout()
  drawer.value = false
  ElMessage.success('已退出登录')
  router.push('/home')
}

const onResize = () => { isMobile.value = window.innerWidth < 768 }
const doSearch = () => {
  const q = kw.value.trim()
  router.push(q ? { path: '/patterns', query: { keyword: q } } : '/patterns')
  drawer.value = false
}

const loadMeta = async () => {
  try {
    const [c, s] = await Promise.all([
      getPatternCategories().catch(() => null),
      getPatternStats().catch(() => null),
    ])
    if (c?.data) categories.value = c.data.filter((x) => Number(x.count) > 0)
    if (s?.data) stats.value = { ...stats.value, ...s.data }
  } catch (e) { /* 静默 */ }
}

watch(() => route.fullPath, () => { drawer.value = false })

onMounted(() => {
  window.addEventListener('resize', onResize)
  loadMeta()
})
onBeforeUnmount(() => window.removeEventListener('resize', onResize))
</script>

<style scoped>
.pc-layout {
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: var(--pt-paper, #f7f6f2);
  overflow-x: hidden;
}
.main { flex: 1; }

/* ---------- 顶部状态条 ---------- */
.topstrip {
  background: var(--pt-ink, #101319);
  color: rgba(255, 255, 255, .62);
  font-size: 12px;
}
.topstrip__inner {
  display: flex;
  align-items: center;
  justify-content: space-between;
  height: 34px;
}
.topstrip__left { display: flex; align-items: center; gap: 6px; }
.topstrip__left b { color: #fff; font-weight: 700; }
.topstrip__left i { opacity: .35; font-style: normal; }
.live {
  width: 6px; height: 6px; border-radius: 50%;
  background: var(--pt-accent, #0f9d75);
  box-shadow: 0 0 0 3px rgba(15, 157, 117, .18);
  margin-right: 2px;
}
.topstrip__right a {
  color: rgba(255, 255, 255, .6);
  text-decoration: none;
  transition: color .16s;
}
.topstrip__right a:hover { color: #fff; }

/* ---------- 主头部 ---------- */
.hdr {
  background: #fff;
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
  position: sticky;
  top: 0;
  z-index: 100;
}
.hdr__inner {
  display: flex;
  align-items: center;
  gap: 22px;
  height: 64px;
}
.hdr__menu {
  border: 0; background: transparent; padding: 4px;
  color: var(--pt-text, #1a1d24); cursor: pointer;
}

.brand { display: flex; align-items: center; gap: 9px; text-decoration: none; flex-shrink: 0; }
.brand__mark {
  width: 28px; height: 28px; border-radius: 8px;
  background: var(--pt-ink, #101319);
  color: #fff; font-weight: 800; font-size: 15px;
  display: flex; align-items: center; justify-content: center;
  letter-spacing: -.02em;
}
.brand__text {
  font-size: 17px; font-weight: 800; letter-spacing: -.02em;
  color: var(--pt-text, #1a1d24); display: flex; align-items: baseline; gap: 5px;
}
.brand__text em {
  font-style: normal; font-size: 12px; font-weight: 500;
  color: var(--pt-muted, #9a978f); letter-spacing: 0;
}

.hdr__search {
  flex: 1;
  max-width: 520px;
  display: flex;
  align-items: center;
  gap: 8px;
  background: var(--pt-paper, #f7f6f2);
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: 999px;
  padding: 0 5px 0 14px;
  height: 38px;
  color: var(--pt-muted, #9a978f);
  transition: border-color .16s, background .16s;
}
.hdr__search:focus-within {
  border-color: var(--pt-line-strong, #d5d1c7);
  background: #fff;
}
.hdr__search input {
  flex: 1; min-width: 0; border: 0; outline: 0; background: transparent;
  font-size: 13.5px; color: var(--pt-text, #1a1d24);
}
.hdr__search input::placeholder { color: var(--pt-muted, #9a978f); }
.hdr__search button {
  height: 30px; padding: 0 16px; border: 0; border-radius: 999px;
  background: var(--pt-ink, #101319); color: #fff; font-size: 12.5px;
  font-weight: 600; cursor: pointer; white-space: nowrap;
}
.hdr__search button:hover { background: var(--pt-accent-dark, #0b7a5b); }

.hdr__nav { display: flex; align-items: center; gap: 22px; flex-shrink: 0; }
.hdr__nav a {
  font-size: 13.5px; color: var(--pt-sub, #5c6068);
  text-decoration: none; transition: color .16s; white-space: nowrap;
}
.hdr__nav a:hover, .hdr__nav a.router-link-active { color: var(--pt-text, #1a1d24); }
.hdr__nav a.router-link-active { font-weight: 600; }
.hdr__account {
  display: inline-flex; align-items: center; gap: 4px;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: 999px; padding: 6px 13px;
}

/* ---------- 分类条 ---------- */
.catbar {
  background: #fff;
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.catbar__inner {
  display: flex; align-items: center; gap: 4px;
  height: 44px; overflow-x: auto;
}
.catbar__inner::-webkit-scrollbar { display: none; }
.catbar__item {
  font-size: 13px; color: var(--pt-sub, #5c6068);
  text-decoration: none; padding: 5px 11px; border-radius: 999px;
  white-space: nowrap; transition: .15s;
  display: inline-flex; align-items: center; gap: 4px;
}
.catbar__item:hover { background: var(--pt-paper, #f7f6f2); color: var(--pt-text, #1a1d24); }
.catbar__item.is-active {
  background: var(--pt-ink, #101319); color: #fff; font-weight: 600;
}
.catbar__item sup { font-size: 9.5px; opacity: .55; }
.catbar__item.is-active sup { opacity: .7; }

/* ---------- 移动端分类横滚 ---------- */
.mcat {
  background: #fff; border-bottom: 1px solid var(--pt-line, #e8e5dd);
  display: flex; gap: 6px; padding: 8px 12px;
  overflow-x: auto;
}
.mcat::-webkit-scrollbar { display: none; }
.mcat__item {
  flex-shrink: 0; font-size: 12.5px; color: var(--pt-sub, #5c6068);
  text-decoration: none; padding: 5px 12px;
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: 999px;
  background: #fff;
}

/* ---------- 页脚 ---------- */
.ftr {
  background: var(--pt-ink, #101319);
  color: rgba(255, 255, 255, .55);
  margin-top: 56px;
  padding: 46px 0 22px;
}
.ftr__top { display: grid; grid-template-columns: 260px 1fr; gap: 48px; }
.ftr__logo {
  font-size: 19px; font-weight: 800; color: #fff; letter-spacing: -.02em;
  margin-bottom: 12px;
}
.ftr__logo span {
  font-size: 12px; font-weight: 500; color: rgba(255, 255, 255, .45);
  margin-left: 6px; letter-spacing: 0;
}
.ftr__brand p {
  margin: 0 0 16px; font-size: 12.5px; line-height: 1.8;
  color: rgba(255, 255, 255, .45);
}
.ftr__contact { display: flex; flex-direction: column; gap: 7px; font-size: 12px; }
.ftr__contact span { display: inline-flex; align-items: center; gap: 6px; }

.ftr__cols { display: grid; grid-template-columns: repeat(4, 1fr); gap: 28px; }
.ftr__col { display: flex; flex-direction: column; gap: 9px; }
.ftr__col h4 {
  margin: 0 0 3px; font-size: 12.5px; font-weight: 700;
  color: rgba(255, 255, 255, .9); letter-spacing: .02em;
}
.ftr__col span, .ftr__col a {
  font-size: 12px; color: rgba(255, 255, 255, .45);
  text-decoration: none; transition: color .16s;
}
.ftr__col a:hover { color: #fff; }

.ftr__bottom {
  display: flex; align-items: center; gap: 18px;
  margin-top: 36px; padding-top: 18px;
  border-top: 1px solid rgba(255, 255, 255, .08);
  font-size: 11.5px; color: rgba(255, 255, 255, .34);
}
.ftr__note { margin-left: auto; }

/* ---------- 移动端底部导航 ---------- */
.mbnav {
  position: fixed; left: 0; right: 0; bottom: 0;
  display: grid; grid-template-columns: repeat(4, 1fr);
  background: rgba(255, 255, 255, .97);
  border-top: 1px solid var(--pt-line, #e8e5dd);
  backdrop-filter: blur(10px);
  z-index: 95;
  padding-bottom: env(safe-area-inset-bottom);
}
.mbnav__item {
  display: flex; flex-direction: column; align-items: center; gap: 3px;
  padding: 7px 0 6px; font-size: 10.5px;
  color: var(--pt-muted, #9a978f); text-decoration: none;
}
.mbnav__item.active { color: var(--pt-text, #1a1d24); font-weight: 600; }

/* ---------- 移动端抽屉 ---------- */
.mdrawer { padding: 16px; }
.mdrawer__head {
  display: flex; align-items: center; gap: 9px;
  font-size: 15px; margin-bottom: 16px;
}
.mdrawer__search {
  display: flex; gap: 6px; margin-bottom: 20px;
}
.mdrawer__search input {
  flex: 1; height: 38px; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: 10px; padding: 0 12px; font-size: 13.5px; outline: 0;
}
.mdrawer__search button {
  width: 52px; border: 0; border-radius: 10px;
  background: var(--pt-ink, #101319); color: #fff; font-size: 13px;
}
.mdrawer__group { margin-bottom: 22px; }

/* 抽屉账号区 */
.mdrawer__account {
  margin: 0 0 20px; padding: 12px 13px;
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: 12px;
}
.mdrawer__acc { display: flex; align-items: center; gap: 10px; }
.mdrawer__avatar {
  width: 38px; height: 38px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  background: var(--pt-ink, #101319); color: #fff;
  font-size: 15px; font-weight: 700; flex-shrink: 0;
}
.mdrawer__acc-info { display: flex; flex-direction: column; min-width: 0; }
.mdrawer__acc-info b { font-size: 14.5px; color: var(--pt-text, #1a1d24); }
.mdrawer__acc-info em {
  font-style: normal; font-size: 11.5px; color: var(--pt-muted, #9a978f);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.mdrawer__acc-btns { display: flex; gap: 8px; margin-top: 10px; }
.mdrawer__acc-btns .mdrawer__acc-btn:only-child { flex: 1; }
.mdrawer__acc-btn {
  flex: 1; height: 40px; display: flex; align-items: center; justify-content: center;
  border-radius: 10px; font-size: 13.5px; font-weight: 600; text-decoration: none;
  border: 1px solid var(--pt-line-strong, #d5d1c7); background: #fff;
  color: var(--pt-text, #1a1d24); cursor: pointer;
}
.mdrawer__acc-btn.is-primary {
  background: var(--pt-accent, #0f9d75); border-color: var(--pt-accent, #0f9d75); color: #fff;
}
.mdrawer__acc-tip {
  margin: 9px 0 0; font-size: 11.5px; line-height: 1.55; color: var(--pt-muted, #9a978f);
}
.mdrawer__title {
  font-size: 11px; letter-spacing: .1em; text-transform: uppercase;
  color: var(--pt-muted, #9a978f); margin-bottom: 8px;
}
.mdrawer__link {
  display: flex; align-items: center; justify-content: space-between;
  padding: 11px 2px; font-size: 14px; color: var(--pt-text, #1a1d24);
  text-decoration: none; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.mdrawer__link span { font-size: 11px; color: var(--pt-muted, #9a978f); }

/* ---------- 过渡 ---------- */
.fade-enter-active, .fade-leave-active { transition: opacity .16s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; }

@media (max-width: 767px) {
  .hdr__inner { height: 54px; gap: 10px; }
  .brand__text { font-size: 15px; }
  .main { padding-bottom: 58px; }
  .ftr { display: none; }
}
</style>
