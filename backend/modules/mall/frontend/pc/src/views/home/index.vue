<template>
  <div class="pt-page home">
    <!-- ============ 首屏：全幅图墙 ============ -->
    <section class="hero">
      <div class="hero__wall" aria-hidden="true">
        <div class="hero__row">
          <img v-for="(p, i) in wallA" :key="'a' + i" :src="thumbUrl(p)" alt="" loading="eager" decoding="async" />
        </div>
        <div class="hero__row hero__row--rev">
          <img v-for="(p, i) in wallB" :key="'b' + i" :src="thumbUrl(p)" alt="" loading="eager" decoding="async" />
        </div>
        <div class="hero__row hero__row--slow">
          <img v-for="(p, i) in wallC" :key="'c' + i" :src="thumbUrl(p)" alt="" loading="lazy" decoding="async" />
        </div>
      </div>
      <div class="hero__veil"></div>

      <div class="hero__content">
        <div class="hero__eyebrow">TLLOS · 针织提花花型库</div>
        <h1>挑一个花型<br />今天就能上机</h1>
        <p class="hero__desc">
          {{ stats.total || '—' }} 款提花 BMP 原文件，统一 ¥{{ priceText(stats.min_price || 0) || '—' }}。
          付款立刻下载，可直接导入 CAD 分解、生成机器文件。
        </p>

        <div class="hero__search">
          <el-icon :size="17"><Search /></el-icon>
          <input
            v-model="kw"
            type="text"
            placeholder="输入花型编号或关键词，如 J007 / 几何"
            @keyup.enter="doSearch"
          />
          <button @click="doSearch">查找花型</button>
        </div>

        <div class="hero__meta">
          <span><b class="pt-mono">{{ stats.total || '—' }}</b> 款在库</span>
          <i></i>
          <span><b class="pt-mono">{{ fmtNum(stats.downloads) }}</b> 次下载</span>
          <i></i>
          <span><b class="pt-mono">{{ fmtNum(stats.comments) }}</b> 条评价</span>
          <i></i>
          <span><b>下单即开通</b> 账号密码自己设</span>
        </div>
      </div>
    </section>

    <div class="pt-container">
      <!-- ============ 按风格挑 ============ -->
      <section class="styles" v-if="categories.length">
        <div class="pt-sec-head">
          <div>
            <h2>按风格挑</h2>
            <div class="pt-sec-sub">先定风格，再看款；也可以直接搜编号</div>
          </div>
          <router-link to="/patterns" class="pt-sec-more">
            全部 {{ stats.total || '' }} 款 <el-icon :size="13"><ArrowRight /></el-icon>
          </router-link>
        </div>
        <div class="styles__grid">
          <router-link
            v-for="c in categories.slice(0, 8)"
            :key="c.id"
            :to="'/patterns?category_id=' + c.id"
            class="stylecard"
          >
            <div class="stylecard__top">
              <span class="stylecard__name">{{ c.name }}</span>
              <el-icon :size="13" class="stylecard__arrow"><ArrowRight /></el-icon>
            </div>
            <div class="stylecard__count pt-mono">{{ c.count }} 款</div>
          </router-link>
        </div>
      </section>

      <!-- ============ 最新入库 ============ -->
      <div class="pt-sec-head">
        <div>
          <h2>最新入库</h2>
          <div class="pt-sec-sub">编号越大越新 · 双击可看循环平铺效果</div>
        </div>
        <router-link to="/patterns?sort=new" class="pt-sec-more">
          查看全部 <el-icon :size="13"><ArrowRight /></el-icon>
        </router-link>
      </div>

      <div class="pt-masonry" v-if="latest.length">
        <PatternCard v-for="p in latest" :key="p.id" :product="p" />
      </div>
      <div class="pt-empty" v-else>
        <el-icon :size="36"><Picture /></el-icon>
        <h3>花型正在入库</h3>
        <p>稍后刷新即可看到最新图案</p>
      </div>

      <div class="more-line" v-if="latest.length">
        <router-link to="/patterns" class="pt-btn pt-btn--ghost">
          进入花型库，看全部 {{ stats.total || '' }} 款
        </router-link>
      </div>
    </div>

    <!-- ============ 怎么用 ============ -->
    <section class="flow">
      <div class="pt-container">
        <div class="pt-sec-head">
          <div>
            <h2>从挑款到上机，三步</h2>
            <div class="pt-sec-sub">全程线上，没有发货，没有等待</div>
          </div>
        </div>
        <div class="flow__grid">
          <div class="flow__item">
            <span class="flow__num pt-mono">01</span>
            <h3>按图挑款</h3>
            <p>预览按花型真实画幅展示，可切换循环平铺看四方连续效果。每款标注花宽 × 花高（针/转）与色数。</p>
          </div>
          <div class="flow__item">
            <span class="flow__num pt-mono">02</span>
            <h3>填账号密码下单</h3>
            <p>结算页填手机号或邮箱 + 自设密码，支付完成即开通会员，以后随时登录取回文件。</p>
          </div>
          <div class="flow__item">
            <span class="flow__num pt-mono">03</span>
            <h3>下载 BMP 上机</h3>
            <p>付款后当即下载 BMP 原件，请及时保存。原件无损，导入 CAD 即可分解出花板。</p>
          </div>
        </div>
      </div>
    </section>

    <!-- ============ 承诺 ============ -->
    <div class="pt-container">
      <div class="promise">
        <div class="promise__item">
          <el-icon :size="18"><Document /></el-icon>
          <div><b>原始 BMP</b><span>像素级原文件，不压缩不缩放</span></div>
        </div>
        <div class="promise__item">
          <el-icon :size="18"><RefreshRight /></el-icon>
          <div><b>在线交付</b><span>付款后立即下载 BMP 原件</span></div>
        </div>
        <div class="promise__item">
          <el-icon :size="18"><Unlock /></el-icon>
          <div><b>账单留存</b><span>买过的记录长期存在账号里</span></div>
        </div>
        <div class="promise__item">
          <el-icon :size="18"><Service /></el-icon>
          <div><b>上机支持</b><span>导入或分解遇到问题可找我们</span></div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import {
  Search, ArrowRight, Picture, Document, RefreshRight, Unlock, Service,
} from '@element-plus/icons-vue'
import PatternCard from '@/components/PatternCard.vue'
import { getProductList } from '@/api/product'
import { getPatternCategories, getPatternStats } from '@/api/pattern'
import { thumbUrl, priceText } from '@/utils/pattern'

const router = useRouter()
const kw = ref('')
const stats = ref({ total: 0, min_price: 1, downloads: 0, comments: 0, members: 0 })

const fmtNum = (n) => {
  const v = Number(n) || 0
  if (v >= 10000) return (v / 10000).toFixed(1).replace(/\.0$/, '') + '万'
  return v.toLocaleString('en-US')
}
const categories = ref([])
const pool = ref([])

const pick = (res) => res?.data?.list || res?.data || []

// 图墙三条：各取一段，互不重复
const wallA = computed(() => pool.value.slice(0, 8))
const wallB = computed(() => pool.value.slice(8, 16))
const wallC = computed(() => pool.value.slice(16, 24))
const latest = computed(() => pool.value.slice(0, 24))

const doSearch = () => {
  const q = kw.value.trim()
  router.push(q ? { path: '/patterns', query: { keyword: q } } : '/patterns')
}

const load = async () => {
  try {
    const [statRes, catRes, listRes] = await Promise.all([
      getPatternStats().catch(() => null),
      getPatternCategories().catch(() => null),
      getProductList({ is_virtual: 1, sort: 'new', limit: 28 }).catch(() => null),
    ])
    if (statRes?.data) stats.value = { ...stats.value, ...statRes.data }
    if (catRes?.data) categories.value = catRes.data.filter((c) => Number(c.count) > 0)
    pool.value = pick(listRes)
  } catch (e) {
    console.error('首页数据加载失败', e)
  }
}

onMounted(load)
</script>

<style scoped>
/* ============ 首屏 ============ */
.hero {
  position: relative;
  height: min(74vh, 680px);
  min-height: 440px;
  background: var(--pt-ink, #101319);
  overflow: hidden;
  display: flex;
  align-items: center;
}

.hero__wall {
  position: absolute;
  inset: -12% -6%;
  display: flex;
  flex-direction: column;
  justify-content: center;
  gap: 12px;
  transform: rotate(-4deg) scale(1.08);
  opacity: .55;
}
.hero__row {
  display: flex;
  gap: 12px;
  width: max-content;
  animation: slideX 78s linear infinite;
}
.hero__row--rev { animation-direction: reverse; animation-duration: 96s; }
.hero__row--slow { animation-duration: 130s; }
.hero__row img {
  height: 176px;
  width: 236px;
  object-fit: cover;
  border-radius: 10px;
  flex-shrink: 0;
  image-rendering: pixelated;
}
@keyframes slideX {
  from { transform: translateX(0); }
  to { transform: translateX(-50%); }
}
@media (prefers-reduced-motion: reduce) {
  .hero__row { animation: none; }
}

.hero__veil {
  position: absolute;
  inset: 0;
  background:
    radial-gradient(circle at 50% 45%, rgba(16, 19, 25, .58), rgba(16, 19, 25, .9) 72%),
    linear-gradient(180deg, rgba(16, 19, 25, .5), rgba(16, 19, 25, .82));
}

.hero__content {
  position: relative;
  width: 100%;
  max-width: 720px;
  margin: 0 auto;
  padding: 0 20px;
  text-align: center;
  color: #fff;
}
.hero__eyebrow {
  display: inline-block; font-size: 11.5px; letter-spacing: .2em;
  text-transform: uppercase; color: rgba(255, 255, 255, .5);
  margin-bottom: 20px;
}
.hero__content h1 {
  margin: 0 0 16px;
  font-size: clamp(30px, 4.4vw, 54px);
  line-height: 1.1;
  font-weight: 800;
  letter-spacing: -.035em;
}
.hero__desc {
  margin: 0 auto 28px;
  max-width: 520px;
  font-size: 14.5px;
  line-height: 1.75;
  color: rgba(255, 255, 255, .68);
}

.hero__search {
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: 520px;
  margin: 0 auto;
  background: rgba(255, 255, 255, .1);
  border: 1px solid rgba(255, 255, 255, .2);
  border-radius: 999px;
  padding: 7px 7px 7px 18px;
  color: rgba(255, 255, 255, .6);
  backdrop-filter: blur(6px);
}
.hero__search input {
  flex: 1; min-width: 0; background: transparent; border: 0; outline: 0;
  color: #fff; font-size: 14px;
}
.hero__search input::placeholder { color: rgba(255, 255, 255, .45); }
.hero__search button {
  height: 38px; padding: 0 22px; border: 0; border-radius: 999px;
  background: var(--pt-accent, #0f9d75); color: #fff;
  font-size: 13.5px; font-weight: 600; cursor: pointer; white-space: nowrap;
}
.hero__search button:hover { background: var(--pt-accent-dark, #0b7a5b); }

.hero__meta {
  display: flex; align-items: center; justify-content: center;
  gap: 14px; margin-top: 22px; font-size: 12px;
  color: rgba(255, 255, 255, .5);
}
.hero__meta b { color: #fff; font-weight: 700; }
.hero__meta i {
  width: 3px; height: 3px; border-radius: 50%;
  background: rgba(255, 255, 255, .3);
}

/* ============ 按风格挑 ============ */
.styles { padding-top: 8px; }
.styles__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(148px, 1fr));
  gap: 10px;
}
.stylecard {
  display: flex; flex-direction: column; gap: 10px;
  padding: 16px 14px;
  background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px);
  text-decoration: none;
  transition: .18s;
}
.stylecard:hover {
  border-color: var(--pt-line-strong, #d5d1c7);
  transform: translateY(-2px);
  box-shadow: var(--pt-shadow, 0 6px 18px rgba(16, 20, 26, .07));
}
.stylecard__top { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
.stylecard__name { font-size: 14px; font-weight: 700; color: var(--pt-text, #1a1d24); }
.stylecard__arrow { color: var(--pt-muted, #9a978f); }
.stylecard__count { font-size: 11.5px; color: var(--pt-muted, #9a978f); }

.more-line { display: flex; justify-content: center; padding: 34px 0 6px; }
.more-line .pt-btn { text-decoration: none; }

/* ============ 流程 ============ */
.flow {
  background: #fff;
  border-top: 1px solid var(--pt-line, #e8e5dd);
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
  margin-top: 48px;
}
.flow__grid {
  display: grid; grid-template-columns: repeat(3, 1fr);
  gap: 18px; padding-bottom: 44px;
}
.flow__item {
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px);
  padding: 22px 20px;
  background: var(--pt-paper, #f7f6f2);
}
.flow__num {
  display: inline-block; font-size: 12px;
  color: var(--pt-accent-dark, #0b7a5b);
  background: var(--pt-accent-soft, #e6f6f0);
  border-radius: 6px; padding: 2px 8px; margin-bottom: 12px;
}
.flow__item h3 { margin: 0 0 8px; font-size: 16px; font-weight: 700; }
.flow__item p { margin: 0; font-size: 13px; line-height: 1.7; color: var(--pt-sub, #5c6068); }

/* ============ 承诺 ============ */
.promise {
  display: grid; grid-template-columns: repeat(4, 1fr);
  gap: 16px; margin: 44px 0 10px; padding: 22px;
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-lg, 16px);
}
.promise__item { display: flex; gap: 12px; align-items: flex-start; color: var(--pt-accent-dark, #0b7a5b); }
.promise__item b { display: block; font-size: 13.5px; color: var(--pt-text, #1a1d24); margin-bottom: 3px; }
.promise__item span { font-size: 12px; color: var(--pt-sub, #5c6068); line-height: 1.5; }

@media (max-width: 900px) {
  .hero { height: auto; min-height: 0; padding: 54px 0 46px; }
  .hero__wall { opacity: .42; inset: -8% -20%; }
  .hero__row img { height: 100px; width: 134px; }
  .hero__content h1 { font-size: 27px; }
  .hero__desc { font-size: 13px; margin-bottom: 22px; }
  .hero__meta { gap: 8px; font-size: 11px; }
  .styles__grid { grid-template-columns: repeat(2, 1fr); }
  .flow__grid { grid-template-columns: 1fr; padding-bottom: 30px; }
  .promise { grid-template-columns: 1fr 1fr; padding: 16px; gap: 14px; margin: 28px 0 6px; }
}
</style>
