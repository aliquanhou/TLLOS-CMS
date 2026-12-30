<template>
  <div class="pd pt-page">
    <div class="pt-container">
      <!-- 面包屑 -->
      <nav class="pd__crumb">
        <router-link to="/home">{{ $t('common.home') }}</router-link>
        <span>/</span>
        <router-link to="/patterns">{{ $t('pd.breadcrumb') }}</router-link>
        <span>/</span>
        <span class="current">{{ no || $t('pd.crumbDetail') }}</span>
      </nav>

      <div class="pd__grid">
        <!-- ============ 左：预览 ============ -->
        <div class="pd__media">
          <div class="pd__modes">
            <button :class="{ 'is-on': mode === 'tile' }" :disabled="!tileReady" @click="mode = 'tile'">{{ $t('pd.tile') }}</button>
            <button :class="{ 'is-on': mode === 'single' }" @click="mode = 'single'">{{ $t('pd.single') }}</button>
            <span class="pd__modes-hint">{{ mode === 'tile' ? $t('pd.tileHint2') : $t('pd.singleHint') }}</span>
          </div>

          <div class="pd__stage" :class="{ 'is-tile': mode === 'tile' }" @click="zoom = true">
            <img v-if="mode === 'single'" :src="img" :alt="product.name" @error="onImgError" />
            <div v-else class="pd__tilewall" :style="tileStyle"></div>

            <button class="pd__zoomtip" type="button" @click.stop="zoom = true">
              <el-icon :size="14"><ZoomIn /></el-icon> {{ $t('pd.zoom') }}
            </button>
          </div>

          <div class="pd__mediafoot">
            <span><el-icon :size="12"><InfoFilled /></el-icon> {{ $t('pd.previewNote') }}</span>
            <span class="pt-mono" v-if="w">{{ w }} × {{ h }} px</span>
          </div>
        </div>

        <!-- ============ 右：信息 ============ -->
        <div class="pd__info">
          <div class="pd__eyebrow">
            <span class="pd__no pt-mono" v-if="no">{{ no }}</span>
            <span class="pd__cat">{{ categoryName }}</span>
            <span class="pd__stock">{{ $t('pd.inStock') }}</span>
          </div>

          <h1 class="pd__name">{{ product.name }}</h1>
          <p class="pd__sub">{{ $t('pd.subline') }}</p>

          <div class="pd__pricerow">
            <span class="pt-price pd__price"><i>{{ sym }}</i>{{ priceText(product.price) }}</span>
            <span class="pd__pricenote">{{ $t('pd.licenseLine') }}</span>
            <span class="pd__sold" v-if="Number(product.sales) > 0">{{ $t('product.downloadedTimes', { n: product.sales }) }}</span>
          </div>

          <div class="pd__social" v-if="social.length">
            <span v-for="s in social" :key="s">{{ s }}</span>
          </div>

          <!-- 工艺参数（买家真正关心的） -->
          <div class="pd__specs">
            <div class="pd__spec pd__spec--wide">
              <label>{{ $t('pd.whLabel') }}</label>
              <b class="pt-mono">{{ w && h ? $t('pd.whValue', { w, h }) : '—' }}</b>
              <em>{{ $t('pd.whNote') }}</em>
            </div>
            <div class="pd__spec">
              <label>{{ $t('pd.colors') }}</label>
              <b class="pt-mono">{{ colors ? $t('pd.colorValue', { n: colors }) : '—' }}</b>
            </div>
            <div class="pd__spec">
              <label>{{ $t('pd.bits') }}</label>
              <b class="pt-mono">{{ bits ? bits + ' bit' : '—' }}</b>
            </div>
            <div class="pd__spec">
              <label>{{ $t('pd.format') }}</label>
              <b class="pt-mono">{{ (specs && specs.format) || 'BMP' }}</b>
            </div>
            <div class="pd__spec">
              <label>{{ $t('pd.fileSize') }}</label>
              <b class="pt-mono">{{ formatBytes(specs && specs.bytes) }}</b>
            </div>
            <div class="pd__spec">
              <label>{{ $t('pd.repeat') }}</label>
              <b>{{ $t('pd.seamless') }}</b>
            </div>
          </div>

          <div class="pd__actions">
            <button class="pt-btn pt-btn--primary pd__buy" @click="buyNow">
              <el-icon :size="17"><Lightning /></el-icon>
              {{ $t('common.buyNow') }} {{ sym }}{{ priceText(product.price) }}
            </button>
            <router-link to="/download" class="pt-btn pt-btn--ghost pd__relookup">
              {{ $t('pd.haveOrder') }}
            </router-link>
            <a v-if="cadUrl" class="pt-btn pt-btn--ghost pd__cad"
               :href="cadUrl" target="_blank" rel="noopener" @click="openCad">
              {{ $t('pd.cadOpen') }}
            </a>
            <button class="pt-btn pt-btn--ghost pd__share" type="button" @click="shareOpen = true">
              <el-icon :size="15"><Share /></el-icon>
              {{ $t('share.btn') }}
            </button>
          </div>

          <!-- 买后得到什么 -->
          <div class="pd__deliver">
            <div class="pd__deliver-head">{{ $t('pd.youGet') }}</div>
            <div class="pd__file">
              <div class="pd__file-ico pt-mono">BMP</div>
              <div class="pd__file-body">
                <b class="pt-mono">{{ fileName }}</b>
                <span>{{ w && h ? w + '×' + h : '—' }} px · {{ colors ? $t('pd.colorValue', { n: colors }) : '—' }} · {{ formatBytes(specs && specs.bytes) }}</span>
              </div>
              <span class="pd__file-tag">{{ $t('pd.rawPixels') }}</span>
            </div>
            <ul>
              <li><el-icon :size="13"><CircleCheck /></el-icon> {{ $t('pd.orderKept') }}</li>
              <li><el-icon :size="13"><RefreshRight /></el-icon> {{ $t('pd.saveYourself') }}</li>
              <li><el-icon :size="13"><Lock /></el-icon> {{ $t('pd.accountFlow') }}</li>
            </ul>
          </div>

          <p class="pd__license">
            {{ $t('pd.licenseText') }}
          </p>
        </div>
      </div>

      <!-- 图案说明 -->
      <section class="pd__about" v-if="aboutDesc || aboutDetail">
        <h2 class="pd__about-title">{{ $t('pd.about') }}</h2>
        <p class="pd__about-lead" v-if="aboutDesc">{{ aboutDesc }}</p>
        <div class="pd__about-body" v-if="aboutDetail" v-html="aboutDetail"></div>
      </section>

      <!-- 买家评价 -->
      <section class="pd__reviews">
        <div class="pd__rev-head">
          <h2>{{ $t('pd.reviews') }}<span class="pd__rev-count" v-if="revTotal">（{{ revTotal }}）</span></h2>
          <div class="pd__rev-score" v-if="revTotal">
            <b>{{ commentStats.avg_rating || '5.0' }}</b>
            <el-rate :model-value="Number(commentStats.avg_rating) || 5" disabled allow-half size="small" />
            <span>{{ $t('pd.goodRate', { n: goodRate }) }}</span>
          </div>
        </div>

        <div class="pd__rev-body" v-if="revTotal">
          <div class="pd__rev-bar">
            <div v-for="r in [5, 4, 3, 2, 1]" :key="r" class="pd__rev-row">
              <span class="pd__rev-label">{{ $t('pd.starLabel', { n: r }) }}</span>
              <span class="pd__rev-track"><i :style="{ width: pct(r) + '%' }"></i></span>
              <span class="pd__rev-num">{{ commentStats['rating_' + r] || 0 }}</span>
            </div>
          </div>

          <ul class="pd__rev-list">
            <li v-for="c in comments" :key="c.id" class="pd__rev-item">
              <span class="pd__rev-avatar">{{ (c.nickname || $t('pd.anonShort')).slice(0, 1) }}</span>
              <div class="pd__rev-main">
                <div class="pd__rev-top">
                  <b>{{ c.nickname || $t('pd.anon') }}</b>
                  <el-rate :model-value="Number(c.rating) || 5" disabled size="small" />
                  <span class="pd__rev-time">{{ fmtDate(c.created_at) }}</span>
                </div>
                <p class="pd__rev-text">{{ c.content }}</p>
                <div class="pd__rev-reply" v-if="c.reply">
                  <b>{{ $t('pd.reply') }}</b><span>{{ c.reply }}</span>
                </div>
              </div>
            </li>
          </ul>

          <div class="pd__rev-more" v-if="comments.length < revTotal">
            <button class="pt-btn pt-btn--ghost" @click="loadMore">{{ $t('pd.moreReviews') }}</button>
          </div>
        </div>
        <div class="pd__rev-empty" v-else>
          {{ $t('pd.noReviews') }}
        </div>
      </section>

      <!-- 相关花型 -->
      <template v-if="related.length">
        <div class="pt-sec-head">
          <div>
            <h2>{{ $t('pd.sameStyle') }}</h2>
            <div class="pt-sec-sub">{{ categoryName }} · {{ $t('pd.pickMore') }}</div>
          </div>
          <router-link :to="'/patterns' + (categoryId ? '?category_id=' + categoryId : '')" class="pt-sec-more">
            {{ $t('pd.viewAllCat') }} <el-icon :size="13"><ArrowRight /></el-icon>
          </router-link>
        </div>
        <div class="pt-masonry" v-masonry>
          <PatternCard v-for="p in related" :key="p.id" :product="p" />
        </div>
      </template>
    </div>

    <!-- 移动端底部购买条 -->
    <div class="pd__mobilebar">
      <div class="pd__mobilebar-price">
        <span class="pt-price"><i>{{ sym }}</i>{{ priceText(product.price) }}</span>
        <span class="pt-mono">{{ w && h ? w + '×' + h + ' ' + $t('pd.needleUnit') : $t('pd.bmpFile') }}</span>
      </div>
      <a v-if="cadUrl" class="pt-btn pt-btn--ghost pd__mobilecad" :href="cadUrl" @click="openCad">
        {{ $t('pd.cadShort') }}
      </a>
      <button class="pt-btn pt-btn--ghost pd__mobileshare" type="button" :aria-label="$t('share.btn')" @click="shareOpen = true">
        <el-icon :size="17"><Share /></el-icon>
      </button>
      <button class="pt-btn pt-btn--primary pt-btn--sm pd__mobilebuy" @click="buyNow">{{ $t('common.buyNow') }}</button>
    </div>

    <ShareSheet v-model="shareOpen" :product="product" />

    <!-- 自绘轻提示（不依赖弹层组件，移动端不会错位） -->
    <transition name="pdtoast">
      <div v-if="cadToast" class="pd__toast">{{ cadToast }}</div>
    </transition>

    <!-- 放大 -->
    <el-dialog v-model="zoom" width="92%" class="pd__dialog" align-center>
      <div v-if="mode === 'tile'" class="pd__zoomtile" :style="zoomTileStyle"></div>
      <img v-else :src="img" :alt="product.name" class="pd__zoomimg" @error="onImgError" />
      <div class="pd__dialogfoot">
        <span class="pt-mono">{{ no }}{{ w ? ' · ' + w + '×' + h + ' px' : '' }}</span>
        <span>{{ mode === 'tile' ? $t('pd.tileHint') : $t('pd.rawHint') }}</span>
      </div>
    </el-dialog>
  </div>
</template>

<script setup>
import { computed, ref, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import {
  ZoomIn, Lightning, ArrowRight, CircleCheck, RefreshRight, Lock, InfoFilled, Share,
} from '@element-plus/icons-vue'
import PatternCard from '@/components/PatternCard.vue'
import ShareSheet from '@/components/ShareSheet.vue'
import { getProductList } from '@/api/product'
import { getProductComments } from '@/api/comment'
import { imageUrl, tileUrl, patternNo, priceText, currencySymbol, formatBytes, onImgError } from '@/utils/pattern'
import { langForBmp } from '@/locales'

const props = defineProps({
  product: { type: Object, required: true },
})

const router = useRouter()
const { t, locale } = useI18n()
const zoom = ref(false)
const mode = ref('single')
const related = ref([])
const shareOpen = ref(false)

const img = computed(() => imageUrl(props.product))
/** 货币符号：中文界面 ¥，其它语言按美元显示 */
const sym = computed(() => currencySymbol())
const tileImg = computed(() => tileUrl(props.product))
const specs = computed(() => props.product?.specs || null)
const w = computed(() => Number(specs.value?.width) || 0)
const h = computed(() => Number(specs.value?.height) || 0)
const colors = computed(() => Number(specs.value?.colors) || 0)
const bits = computed(() => Number(specs.value?.bits) || 0)
const no = computed(() => patternNo(props.product?.name))
/* ---------- 直达 CAD 预览 ----------
   商品详情 → CAD：CAD 用 ?shop={商品号} 自己取 preview.bmp 落画布，
   用户先看真图再决定买不买，不经过下载、不消耗订单。 */
/* 手机判定：CAD 两个版本差别很实在，入口要按设备分流 */
const isPhone = computed(() => {
  if (typeof window === 'undefined' || !window.matchMedia) return false
  return window.matchMedia('(max-width: 760px)').matches
})

/* vue-i18n 的 locale 可能是 en-US 这种带地区的写法，收敛成站内短码 */
function normalizeLocaleCode(v) {
  const s = String(v || '').toLowerCase()
  if (s.startsWith('zh-tw') || s.startsWith('zh-hk')) return 'zh-tw'
  if (s.startsWith('zh')) return 'zh'
  return s.split('-')[0] || 'zh'
}

/* ---------- 直达 CAD 预览 ----------
   商品详情 → CAD：CAD 用 ?shop={商品号} 自己取 preview.bmp 落画布，
   用户先看真图再决定买不买，不经过下载、不消耗订单。

   · 手机 → h5.html：九种语言齐全（?lang= 生效），触摸界面，同样能接 ?shop= 载入花型
   · 桌面 → 桌面版：完整制版能力（导出/分解/滤镜），但它只有中文界面，?lang= 不生效
   两个都带上 lang：能识别的一端跟随语言，识别不了的一端也不会因此出错。 */
const cadUrl = computed(() => {
  if (typeof location === 'undefined' || location.hostname !== 'shop.tllos.com') return ''
  const id = props.product?.id
  if (!id) return ''
  const lang = langForBmp(normalizeLocaleCode(locale.value))
  const base = isPhone.value ? 'https://bmp.tllos.com/h5.html' : 'https://bmp.tllos.com/'
  return base + '?shop=' + id + '&lang=' + encodeURIComponent(lang)
})


/* 自绘轻提示：Element Plus 的 MessageBox 在移动端浏览器里会错位成散字，
   这里不用任何弹层组件，保证点了一定能打开、也有交代 */
const cadToast = ref('')
let toastTimer = null
function showCadToast(msg) {
  cadToast.value = msg
  if (toastTimer) clearTimeout(toastTimer)
  toastTimer = setTimeout(() => { cadToast.value = '' }, 4600)
}

function openCad(e) {
  const url = cadUrl.value
  if (!url) return
  e.preventDefault()
  const en = String(locale.value || '').toLowerCase().startsWith('en')
  /* 手机端直接进手机版 CAD（多语言、能载入花型），只补一句交代 */
  if (isPhone.value) {
    showCadToast(
      en
        ? 'Opening mobile CAD — preview the real file here; export on desktop'
        : '正在打开手机版 CAD · 可查看真图，导出请用电脑版'
    )
  }
  let win = null
  try { win = window.open(url, '_blank') } catch (_) { win = null }
  if (win && !win.closed) { try { win.opener = null } catch (_) {} ; return }
  location.href = url
}

const categoryName = computed(() => props.product?.category?.name || '')
const categoryId = computed(() => props.product?.category_id || props.product?.category?.id || '')
const fileName = computed(() => props.product?.download_file || specs.value?.file || (no.value ? no.value + '.bmp' : 'pattern.bmp'))

/* ---------- 图案说明 ---------- */
const aboutDesc = computed(() => (props.product?.description || '').trim())
const aboutDetail = computed(() => (props.product?.detail || '').trim())

/* ---------- 人气指标 ---------- */
const social = computed(() => {
  const p = props.product || {}
  const out = []
  if (Number(p.sales) > 0) out.push(t('product.downloadedTimes', { n: p.sales }))
  if (Number(p.views) > 0) out.push(t('pd.viewsCount', { n: p.views }))
  if (Number(p.favorites) > 0) out.push(t('pd.favCount', { n: p.favorites }))
  if (Number(p.comment_count) > 0) {
    out.push(t('pd.reviewCount', { n: p.comment_count }) + (p.rating_avg ? ' · ' + t('pd.scoreUnit', { n: p.rating_avg }) : ''))
  }
  return out
})

/* ---------- 买家评价 ---------- */
const COMMENT_PAGE = 5
const comments = ref([])
const commentStats = ref({})
const revTotal = ref(0)
const revPage = ref(1)

const goodRate = computed(() => {
  const t = revTotal.value || 0
  if (!t) return 0
  const good = (Number(commentStats.value.rating_5) || 0) + (Number(commentStats.value.rating_4) || 0)
  return Math.round((good / t) * 100)
})

const pct = (r) => {
  const t = revTotal.value || 0
  return t ? Math.round(((Number(commentStats.value['rating_' + r]) || 0) / t) * 100) : 0
}

const fmtDate = (s) => {
  if (!s) return ''
  const d = new Date(String(s).replace(/-/g, '/'))
  if (isNaN(d.getTime())) return String(s).slice(0, 10)
  const diff = (Date.now() - d.getTime()) / 86400000
  if (diff < 1) return t('pd.today')
  if (diff < 2) return t('pd.yesterday')
  if (diff < 31) return t('pd.daysAgo', { n: Math.floor(diff) })
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const loadComments = async (reset = true) => {
  const page = reset ? 1 : revPage.value + 1
  try {
    const res = await getProductComments(props.product.id, { page, limit: COMMENT_PAGE })
    const d = res?.data || {}
    const rows = d.list || []
    comments.value = reset ? rows : comments.value.concat(rows)
    revPage.value = page
    revTotal.value = Number(d.total) || 0
    commentStats.value = { ...(d.stats || {}) }
  } catch (e) {
    if (reset) {
      comments.value = []
      revTotal.value = 0
      commentStats.value = {}
    }
  }
}

const loadMore = () => loadComments(false)

// 循环平铺：用严格周期的 tile 图铺满整个预览区（不裁切、不留白）
// 格子大小按「长边占容器的 52%」定，横图竖图在屏上都是约 2×2 个循环，观感统一
const tileReady = ref(false)
const tileSize = ref('auto 52%')

const tileStyle = computed(() => ({
  backgroundImage: `url(${tileImg.value})`,
  backgroundSize: tileSize.value,
  backgroundRepeat: 'repeat',
}))

const zoomTileStyle = computed(() => ({
  backgroundImage: `url(${tileImg.value})`,
  backgroundSize: tileSize.value,
  backgroundRepeat: 'repeat',
}))

/** 探测 tile 图是否存在（旧图可能还没生成），存在才允许多格平铺 */
const probeTile = () => {
  tileReady.value = false
  const url = tileImg.value
  if (!url || url === '/placeholder.svg') { mode.value = 'single'; return }
  const probe = new Image()
  probe.onload = () => {
    const ratio = probe.naturalWidth / probe.naturalHeight
    // 长边固定占对应边的 52%：横图按宽算，竖图按高算
    tileSize.value = ratio >= 1 ? '52% auto' : 'auto 52%'
    tileReady.value = true
    mode.value = 'tile'
  }
  probe.onerror = () => {
    tileReady.value = false
    mode.value = 'single'
  }
  probe.src = url
}

const buyNow = () => {
  sessionStorage.setItem('buy_now_item', JSON.stringify({
    product_id: props.product.id,
    name: props.product.name,
    price: props.product.price,
    main_image: props.product.main_image,
    quantity: 1,
    is_virtual: 1,
  }))
  router.push('/checkout')
}

const loadRelated = async () => {
  if (!categoryId.value) return
  try {
    const res = await getProductList({ category_id: categoryId.value, is_virtual: 1, limit: 9, sort: 'new' })
    const rows = res?.data?.list || res?.data || []
    related.value = rows.filter((p) => p.id !== props.product.id).slice(0, 8)
  } catch (e) {
    related.value = []
  }
}

onMounted(() => {
  loadRelated()
  loadComments(true)
})
watch(() => props.product?.id, probeTile, { immediate: true })
watch(() => props.product?.id, () => loadComments(true))
</script>

<style scoped>
.pd { padding-bottom: 60px; }
.pd__crumb {
  display: flex; align-items: center; gap: 8px;
  font-size: 12.5px; color: var(--pt-muted, #9a978f);
  padding: 18px 0;
}
.pd__crumb a { color: var(--pt-sub, #5c6068); text-decoration: none; }
.pd__crumb a:hover { color: var(--pt-accent-dark, #0b7a5b); }
.pd__crumb .current { color: var(--pt-text, #1a1d24); }

.pd__grid {
  display: grid;
  grid-template-columns: minmax(0, 1.08fr) minmax(0, .92fr);
  gap: 40px;
  align-items: start;
}

/* ---------- 预览 ---------- */
.pd__media { position: sticky; top: 84px; }
.pd__modes {
  display: flex; align-items: center; gap: 6px; margin-bottom: 10px;
}
.pd__modes button {
  height: 30px; padding: 0 14px; border-radius: 999px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  font-size: 12.5px; color: var(--pt-sub, #5c6068); cursor: pointer;
  transition: .15s;
}
.pd__modes button.is-on {
  background: var(--pt-ink, #101319); border-color: var(--pt-ink, #101319);
  color: #fff; font-weight: 600;
}
.pd__modes-hint { font-size: 11.5px; color: var(--pt-muted, #9a978f); margin-left: 4px; }

.pd__stage {
  position: relative;
  display: flex; align-items: center; justify-content: center;
  height: clamp(360px, 66vh, 700px);
  padding: 18px;
  background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-lg, 16px);
  overflow: hidden;
  cursor: zoom-in;
}
.pd__stage img {
  max-width: 100%; max-height: 100%;
  width: auto; height: auto;
  object-fit: contain;
  image-rendering: pixelated;
}
.pd__stage.is-tile { padding: 0; background: #fff; }
.pd__tilewall {
  width: 100%; height: 100%;
  background-position: center top;
  background-color: #fff;
}

.pd__zoomtip {
  position: absolute; right: 12px; bottom: 12px;
  display: inline-flex; align-items: center; gap: 4px;
  height: 30px; padding: 0 12px; border-radius: 999px;
  border: 1px solid var(--pt-line-strong, #d5d1c7);
  background: rgba(255, 255, 255, .94);
  color: var(--pt-text, #1a1d24); font-size: 12px; cursor: pointer;
}
.pd__mediafoot {
  display: flex; justify-content: space-between; gap: 10px;
  margin-top: 10px; font-size: 11.5px; color: var(--pt-muted, #9a978f);
}
.pd__mediafoot span { display: inline-flex; align-items: center; gap: 4px; }

/* ---------- 信息 ---------- */
.pd__info { padding-top: 2px; }
.pd__eyebrow { display: flex; align-items: center; gap: 8px; margin-bottom: 14px; flex-wrap: wrap; }
.pd__no {
  font-size: 12px; font-weight: 700; color: var(--pt-text, #1a1d24);
  border: 1px solid var(--pt-line-strong, #d5d1c7); border-radius: 6px;
  padding: 3px 9px; background: #fff;
}
.pd__cat {
  font-size: 12px; color: var(--pt-accent-dark, #0b7a5b);
  background: var(--pt-accent-soft, #e6f6f0); border-radius: 999px; padding: 3px 10px;
}
.pd__stock { font-size: 11.5px; color: var(--pt-muted, #9a978f); }

.pd__name {
  margin: 0 0 10px; font-size: 26px; line-height: 1.3;
  font-weight: 800; letter-spacing: -.02em; color: var(--pt-text, #1a1d24);
}
.pd__sub { margin: 0 0 18px; font-size: 13.5px; color: var(--pt-sub, #5c6068); line-height: 1.6; }

.pd__pricerow {
  display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap;
  padding: 16px 18px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: var(--pt-r-md, 12px);
}
.pd__price { font-size: 34px; }
.pd__pricenote { font-size: 12.5px; color: var(--pt-muted, #9a978f); }
.pd__sold {
  margin-left: auto; font-size: 11.5px; color: var(--pt-accent-dark, #0b7a5b);
  background: var(--pt-accent-soft, #e6f6f0); border-radius: 999px; padding: 3px 9px;
}

/* 参数卡 */
.pd__specs {
  display: grid; grid-template-columns: repeat(3, 1fr);
  gap: 1px; background: var(--pt-line, #e8e5dd);
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); overflow: hidden;
  margin: 16px 0 18px;
}
.pd__spec {
  background: #fff; padding: 12px 14px;
  display: flex; flex-direction: column; gap: 3px;
}
.pd__spec--wide { grid-column: span 3; }
.pd__spec label { font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.pd__spec b { font-size: 14px; font-weight: 700; color: var(--pt-text, #1a1d24); }
.pd__spec--wide b { font-size: 18px; letter-spacing: -.01em; }
.pd__spec em { font-style: normal; font-size: 10.5px; color: var(--pt-muted, #9a978f); }

/* 按钮 */
.pd__actions { display: flex; flex-direction: column; gap: 10px; }
.pd__buy {
  height: 52px; font-size: 16px; font-weight: 700;
  display: inline-flex; align-items: center; justify-content: center; gap: 8px;
}
.pd__relookup {
  height: 42px; font-size: 13px;
  display: inline-flex; align-items: center; justify-content: center;
  text-decoration: none;
}
/* 在 CAD 里打开：让买家先看真图再决定买不买 */
.pd__cad {
  height: 42px; font-size: 13px;
  display: inline-flex; align-items: center; justify-content: center;
  text-decoration: none;
}
/* 分享：和 CAD 同一排，等宽次级按钮 */
.pd__share {
  height: 42px; font-size: 13px;
  display: inline-flex; align-items: center; justify-content: center; gap: 6px;
}

/* 交付清单 */
.pd__deliver {
  margin-top: 18px; padding: 16px 18px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: var(--pt-r-md, 12px);
}
.pd__deliver-head {
  font-size: 11.5px; letter-spacing: .08em; text-transform: uppercase;
  color: var(--pt-muted, #9a978f); margin-bottom: 12px;
}
.pd__file {
  display: flex; align-items: center; gap: 12px;
  padding: 11px 12px; background: var(--pt-paper, #f7f6f2);
  border-radius: 10px; margin-bottom: 12px;
}
.pd__file-ico {
  width: 40px; height: 40px; border-radius: 9px;
  background: var(--pt-ink, #101319); color: #fff;
  font-size: 11px; font-weight: 800; letter-spacing: .02em;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.pd__file-body { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.pd__file-body b { font-size: 13px; color: var(--pt-text, #1a1d24); }
.pd__file-body span { font-size: 11px; color: var(--pt-muted, #9a978f); }
.pd__file-tag {
  margin-left: auto; font-size: 10.5px; color: var(--pt-accent-dark, #0b7a5b);
  border: 1px solid var(--pt-accent, #0f9d75); border-radius: 999px;
  padding: 2px 8px; white-space: nowrap;
}
.pd__deliver ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.pd__deliver li {
  display: flex; align-items: flex-start; gap: 7px;
  font-size: 12.5px; line-height: 1.6; color: var(--pt-sub, #5c6068);
}
.pd__deliver li :deep(.el-icon) { color: var(--pt-accent, #0f9d75); margin-top: 3px; flex-shrink: 0; }

.pd__license {
  margin: 14px 0 0; font-size: 11.5px; line-height: 1.7;
  color: var(--pt-muted, #9a978f);
  padding-left: 10px; border-left: 2px solid var(--pt-line, #e8e5dd);
}

/* 弹窗 */
.pd__dialog :deep(.el-dialog) { max-width: 860px; background: var(--pt-paper, #f7f6f2); }
.pd__zoomimg {
  width: 100%; max-height: 68vh; object-fit: contain;
  background: #fff; border-radius: 10px; image-rendering: pixelated;
}
.pd__zoomtile {
  height: 68vh; border-radius: 10px; overflow: hidden;
  background-color: #fff; background-position: center top;
}
.pd__dialogfoot {
  display: flex; justify-content: space-between; gap: 12px;
  margin-top: 10px; font-size: 12px; color: var(--pt-sub, #5c6068);
}

/* ---------- 人气指标 ---------- */
.pd__social {
  display: flex; flex-wrap: wrap; align-items: center;
  gap: 0 14px;
  margin-top: 10px;
  font-size: 12px;
  color: var(--pt-muted, #9a978f);
}
.pd__social span { display: inline-flex; align-items: center; gap: 5px; }
.pd__social span + span::before {
  content: '';
  width: 1px; height: 10px;
  background: var(--pt-line, #e8e5dd);
  margin-right: 9px;
}

/* ---------- 图案说明 ---------- */
.pd__about {
  margin-top: 40px;
  padding: 26px 28px;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px);
  background: var(--pt-surface, #fbfaf7);
}
.pd__about-title {
  margin: 0 0 14px;
  font-size: 17px;
  font-weight: 800;
  letter-spacing: -.01em;
  color: var(--pt-text, #1a1d24);
}
.pd__about-lead {
  margin: 0 0 14px;
  font-size: 14.5px;
  line-height: 1.85;
  color: var(--pt-text, #1a1d24);
}
.pd__about-body {
  font-size: 13.5px;
  line-height: 1.9;
  color: var(--pt-sub, #5c6068);
}
.pd__about-body :deep(p) { margin: 0 0 10px; }
.pd__about-body :deep(strong) { color: var(--pt-text, #1a1d24); font-weight: 700; }
.pd__about-body :deep(ul) { margin: 0; padding-left: 18px; }
.pd__about-body :deep(li) { margin: 4px 0; }
.pd__about-body :deep(li)::marker { color: var(--pt-muted, #9a978f); }

/* ---------- 买家评价 ---------- */
.pd__reviews {
  margin-top: 44px;
  padding-top: 28px;
  border-top: 1px solid var(--pt-line, #e8e5dd);
}
.pd__rev-head {
  display: flex; align-items: baseline; justify-content: space-between;
  gap: 16px; flex-wrap: wrap;
  margin-bottom: 20px;
}
.pd__rev-head h2 {
  margin: 0;
  font-size: 17px; font-weight: 700;
  color: var(--pt-text, #1a1d24);
}
.pd__rev-count { font-size: 13px; font-weight: 400; color: var(--pt-muted, #9a978f); }
.pd__rev-score { display: flex; align-items: center; gap: 8px; font-size: 12.5px; color: var(--pt-sub, #5c6068); }
.pd__rev-score b { font-size: 21px; color: var(--pt-accent-dark, #0b7a5b); line-height: 1; }

.pd__rev-body {
  display: grid;
  grid-template-columns: 210px minmax(0, 1fr);
  gap: 34px;
  align-items: start;
}
.pd__rev-bar { display: flex; flex-direction: column; gap: 8px; padding-top: 2px; }
.pd__rev-row { display: grid; grid-template-columns: 34px 1fr 26px; align-items: center; gap: 8px; font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.pd__rev-track { height: 5px; border-radius: 3px; background: #efece5; overflow: hidden; }
.pd__rev-track i { display: block; height: 100%; border-radius: 3px; background: var(--pt-accent, #0d9e73); }
.pd__rev-num { text-align: right; font-variant-numeric: tabular-nums; }

.pd__rev-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; }
.pd__rev-item {
  display: grid; grid-template-columns: 32px minmax(0, 1fr);
  gap: 12px; padding: 16px 0;
  border-top: 1px solid #f1eee7;
}
.pd__rev-item:first-child { border-top: none; padding-top: 2px; }
.pd__rev-avatar {
  width: 32px; height: 32px; border-radius: 50%;
  display: grid; place-items: center;
  background: #eef6f1; color: var(--pt-accent-dark, #0b7a5b);
  font-size: 13px; font-weight: 700;
}
.pd__rev-main { min-width: 0; }
.pd__rev-top { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.pd__rev-top b { font-size: 13px; font-weight: 600; color: var(--pt-text, #1a1d24); }
.pd__rev-time { font-size: 11.5px; color: var(--pt-muted, #9a978f); margin-left: auto; }
.pd__rev-text {
  margin: 7px 0 0;
  font-size: 13.5px; line-height: 1.7;
  color: var(--pt-sub, #5c6068);
  word-break: break-word;
}
.pd__rev-reply {
  margin-top: 9px; padding: 9px 12px;
  background: #f8f7f3; border-radius: 8px;
  font-size: 12.5px; line-height: 1.65;
  color: var(--pt-sub, #5c6068);
}
.pd__rev-reply b { color: var(--pt-accent-dark, #0b7a5b); font-weight: 600; margin-right: 7px; }
.pd__rev-more { margin-top: 14px; }
.pd__rev-more .pt-btn { font-size: 12.5px; }
.pd__rev-empty {
  padding: 30px 0;
  font-size: 13px; color: var(--pt-muted, #9a978f);
  text-align: center;
  background: #faf9f6;
  border-radius: 12px;
}

.pd__mobilebar { display: none; }

/* 轻提示：固定在底部操作条上方，纯自绘，不参与弹层层叠 */
.pd__toast {
  position: fixed;
  left: 50%;
  bottom: calc(116px + env(safe-area-inset-bottom));
  transform: translateX(-50%);
  z-index: 3000;
  max-width: 86vw;
  padding: 10px 16px;
  border-radius: 12px;
  background: rgba(16, 19, 25, .93);
  color: #fff;
  font-size: 12.5px;
  line-height: 1.45;
  text-align: center;
  box-shadow: 0 8px 24px rgba(16, 19, 25, .22);
  pointer-events: none;
}
.pdtoast-enter-active, .pdtoast-leave-active { transition: opacity .2s ease, transform .2s ease; }
.pdtoast-enter-from, .pdtoast-leave-to { opacity: 0; transform: translate(-50%, 8px); }

@media (max-width: 900px) {
  .pd { padding-bottom: 168px; max-width: 100%; overflow-x: clip; }
  .pd__grid, .pd__media, .pd__stage { max-width: 100%; }
  .pd__crumb { padding: 10px 0 8px; font-size: 12px; }
  .pd__grid { grid-template-columns: 1fr; gap: 14px; }
  .pd__media { position: static; }
  /* 预览区：按屏宽定高并居中，平铺墙从中心铺开，避免图案被右边缘切半 */
  .pd__stage {
    height: min(88vw, 56vh);
    min-height: 240px;
    padding: 0;
    border-radius: 14px;
  }
  .pd__stage.is-tile { padding: 0; }
  .pd__tilewall { background-position: center center; background-size: auto; }
  .pd__zoomtip { right: 10px; bottom: 10px; height: 28px; font-size: 11.5px; }
  .pd__modes { gap: 6px; margin-bottom: 8px; flex-wrap: wrap; }
  .pd__modes button { height: 28px; padding: 0 12px; font-size: 12px; }
  .pd__modes-hint { display: none; }
  .pd__mediafoot { margin-top: 8px; font-size: 11px; }
  .pd__name { font-size: 20px; }
  .pd__price { font-size: 26px; }
  .pd__specs { grid-template-columns: repeat(2, 1fr); }
  .pd__spec--wide { grid-column: span 2; }
  .pd__actions { display: none; }
  .pd__reviews { margin-top: 30px; padding-top: 22px; }
  .pd__rev-body { grid-template-columns: 1fr; gap: 20px; }
  .pd__rev-bar { flex-direction: row; flex-wrap: wrap; gap: 6px 14px; }
  .pd__rev-row { grid-template-columns: 34px 60px 26px; }
  .pd__rev-item { padding: 13px 0; }
  .pd__rev-time { margin-left: 0; width: 100%; }
  .pd__mobilebar {
    display: flex; align-items: center; gap: 8px;
    position: fixed; left: 0; right: 0;
    bottom: calc(50px + env(safe-area-inset-bottom));
    padding: 8px 12px;
    background: rgba(255, 255, 255, .97);
    border-top: 1px solid var(--pt-line, #e8e5dd);
    box-shadow: 0 -4px 14px rgba(20, 24, 32, .06);
    backdrop-filter: blur(10px); z-index: 94;
  }
  .pd__mobilebar-price { flex: 1; min-width: 0; display: flex; flex-direction: column; }
  .pd__mobilebar-price .pt-price { font-size: 20px; }
  .pd__mobilebar-price span:last-child { font-size: 10.5px; color: var(--pt-muted, #9a978f); }
  /* 导入 CAD：手机端唯一入口，不能和桌面端一样被藏掉 */
  .pd__mobilecad {
    flex-shrink: 0; height: 40px; padding: 0 12px;
    font-size: 12.5px; border-radius: 999px; text-decoration: none;
    white-space: nowrap;
  }
  .pd__mobilebuy { flex-shrink: 0; height: 40px; padding: 0 18px; font-size: 14px; border-radius: 999px; }
  .pd__mobileshare {
    flex-shrink: 0; width: 40px; height: 40px; padding: 0;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 50%;
  }
}
</style>
