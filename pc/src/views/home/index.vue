<template>
  <div class="pt-page home">
    <!-- ============ 首屏：全幅图墙 ============ -->
    <section class="hero">
      <div class="hero__wall" aria-hidden="true">
        <div class="hero__row">
          <img v-for="(p, i) in wallA" :key="'a' + i" :src="thumbUrl(p)" alt="" loading="eager" decoding="async" @error="onImgError" />
        </div>
        <div class="hero__row hero__row--rev">
          <img v-for="(p, i) in wallB" :key="'b' + i" :src="thumbUrl(p)" alt="" loading="eager" decoding="async" @error="onImgError" />
        </div>
        <div class="hero__row hero__row--slow">
          <img v-for="(p, i) in wallC" :key="'c' + i" :src="thumbUrl(p)" alt="" loading="lazy" decoding="async" @error="onImgError" />
        </div>
      </div>
      <div class="hero__veil"></div>

      <div class="hero__content">
        <div class="hero__eyebrow">{{ $t('home.eyebrow') }}</div>
        <h1>{{ $t('home.heroTitle1') }}<br />{{ $t('home.heroTitle2') }}</h1>
        <p class="hero__desc">
          <template v-if="stats.min_price">{{ $t('home.heroDesc', { total: stats.total || '—', price: priceText(stats.min_price) }) }}</template>
          <template v-else>{{ $t('home.heroDescNoPrice', { total: stats.total || '—' }) }}</template>
        </p>

        <div class="hero__search">
          <el-icon :size="17"><Search /></el-icon>
          <input
            v-model="kw"
            type="text"
            :placeholder="$t('home.searchInputPlaceholder')"
            @keyup.enter="doSearch"
          />
          <button @click="doSearch">{{ $t('home.searchBtn') }}</button>
        </div>

        <div class="hero__meta">
          <span><b class="pt-mono">{{ stats.total || '—' }}</b> {{ $t('home.statInStock') }}</span>
          <i></i>
          <span><b class="pt-mono">{{ fmtNum(stats.downloads) }}</b> {{ $t('home.statDownloads') }}</span>
          <i></i>
          <span><b class="pt-mono">{{ fmtNum(stats.comments) }}</b> {{ $t('home.statReviews') }}</span>
          <i></i>
          <span><b>{{ $t('home.openOnOrder') }}</b> {{ $t('home.setOwnPassword') }}</span>
        </div>
      </div>
    </section>

    <div class="pt-container">
      <!-- ============ 按风格挑 ============ -->
      <section class="styles" v-if="categories.length">
        <div class="pt-sec-head">
          <div>
            <h2>{{ $t('home.byStyle') }}</h2>
            <div class="pt-sec-sub">{{ $t('home.byStyleSub') }}</div>
          </div>
          <router-link to="/patterns" class="pt-sec-more">
            {{ $t('home.allCount', { n: stats.total || '' }) }} <el-icon :size="13"><ArrowRight /></el-icon>
          </router-link>
        </div>
        <div class="styles__grid">
          <router-link
            v-for="c in categories"
            :key="c.id"
            :to="'/patterns?category_id=' + c.id"
            class="stylecard"
            :title="c.name"
          >
            <div class="stylecard__top">
              <span class="stylecard__name">{{ c.name }}</span>
              <el-icon :size="12" class="stylecard__arrow"><ArrowRight /></el-icon>
            </div>
            <div class="stylecard__count pt-mono">{{ $t('home.itemCount', { n: c.count }) }}</div>
          </router-link>
        </div>
      </section>

      <!-- ============ 最新入库 ============ -->
      <div class="pt-sec-head">
        <div>
          <h2>{{ $t('home.latestIn') }}</h2>
          <div class="pt-sec-sub">{{ $t('home.latestSub') }}</div>
        </div>
        <router-link to="/patterns?sort=new" class="pt-sec-more">
          {{ $t('home.viewAll') }} <el-icon :size="13"><ArrowRight /></el-icon>
        </router-link>
      </div>

      <div class="pt-masonry" v-masonry v-if="latest.length">
        <PatternCard v-for="p in latest" :key="p.id" :product="p" />
      </div>
      <div class="pt-empty" v-else>
        <el-icon :size="36"><Picture /></el-icon>
        <h3>{{ $t('home.emptyTitle') }}</h3>
        <p>{{ $t('home.emptyDesc') }}</p>
      </div>

      <div class="more-line" v-if="latest.length">
        <router-link to="/patterns" class="pt-btn pt-btn--ghost">
          {{ $t('home.enterLibrary', { n: stats.total || '' }) }}
        </router-link>
      </div>
    </div>

    <!-- ============ 怎么用 ============ -->
    <section class="flow">
      <div class="pt-container">
        <div class="pt-sec-head">
          <div>
            <h2>{{ $t('home.flowTitle') }}</h2>
            <div class="pt-sec-sub">{{ $t('home.flowSub') }}</div>
          </div>
        </div>
        <div class="flow__grid">
          <div class="flow__item">
            <span class="flow__num pt-mono">01</span>
            <h3>{{ $t('home.flow1Title') }}</h3>
            <p>{{ $t('home.flow1Desc') }}</p>
          </div>
          <div class="flow__item">
            <span class="flow__num pt-mono">02</span>
            <h3>{{ $t('home.flow2Title') }}</h3>
            <p>{{ $t('home.flow2Desc') }}</p>
          </div>
          <div class="flow__item">
            <span class="flow__num pt-mono">03</span>
            <h3>{{ $t('home.flow3Title') }}</h3>
            <p>{{ $t('home.flow3Desc') }}</p>
          </div>
        </div>
      </div>
    </section>

    <!-- ============ 承诺 ============ -->
    <div class="pt-container">
      <div class="promise">
        <div class="promise__item">
          <el-icon :size="18"><Document /></el-icon>
          <div><b>{{ $t('home.p1Title') }}</b><span>{{ $t('home.p1Desc') }}</span></div>
        </div>
        <div class="promise__item">
          <el-icon :size="18"><RefreshRight /></el-icon>
          <div><b>{{ $t('home.p2Title') }}</b><span>{{ $t('home.p2Desc') }}</span></div>
        </div>
        <div class="promise__item">
          <el-icon :size="18"><Unlock /></el-icon>
          <div><b>{{ $t('home.p3Title') }}</b><span>{{ $t('home.p3Desc') }}</span></div>
        </div>
        <div class="promise__item">
          <el-icon :size="18"><Service /></el-icon>
          <div><b>{{ $t('home.p4Title') }}</b><span>{{ $t('home.p4Desc') }}</span></div>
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
import { thumbUrl, priceText, onImgError } from '@/utils/pattern'
import { useI18n } from 'vue-i18n'

const router = useRouter()
const { locale } = useI18n()
const kw = ref('')
const stats = ref({ total: 0, min_price: 1, downloads: 0, comments: 0, members: 0 })

const fmtNum = (n) => {
  const v = Number(n) || 0
  if (v >= 10000) return (v / 10000).toFixed(1).replace(/\.0$/, '') + (locale.value === 'en' ? 'k' : '万')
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
    if (catRes?.data) categories.value = catRes.data
      .filter((c) => Number(c.count) > 0)
      // 按款数降序：大组排前面，客户一眼看到货最多的系列，且各卡款数相加正好等于总数
      .sort((a, b) => Number(b.count) - Number(a.count))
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
  gap: 9px;
}
@media (min-width: 900px) { .styles__grid { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
.stylecard {
  display: flex; flex-direction: column; gap: 5px;
  padding: 12px 12px 11px;
  background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px);
  text-decoration: none;
  transition: .18s;
  min-width: 0;
}
.stylecard:hover {
  border-color: var(--pt-line-strong, #d5d1c7);
  transform: translateY(-2px);
  box-shadow: var(--pt-shadow, 0 6px 18px rgba(16, 20, 26, .07));
}
.stylecard__top { display: flex; align-items: center; justify-content: space-between; gap: 4px; min-width: 0; }
.stylecard__name {
  font-size: 13px; font-weight: 700; color: var(--pt-text, #1a1d24);
  overflow: hidden; white-space: nowrap; text-overflow: ellipsis;
}
.stylecard__arrow { color: var(--pt-muted, #9a978f); flex: 0 0 auto; }
.stylecard__count { font-size: 10.5px; color: var(--pt-muted, #9a978f); }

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
