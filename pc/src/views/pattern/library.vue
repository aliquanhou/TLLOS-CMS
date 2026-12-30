<template>
  <div class="lib">
    <!-- 页头 -->
    <section class="lib__head">
      <div class="pt-container lib__head-inner">
        <div class="lib__title">
          <h1>{{ $t('pd.breadcrumb') }}</h1>
          <p>
            <b class="pt-mono">{{ totalAll || '—' }}</b> {{ $t('lib.patternUnit') }}<template v-if="libPrice"> ·
              {{ $t('lib.flatRate') }} <b class="pt-mono">{{ money(libPrice) }}</b></template> ·
            {{ $t('lib.downloadAfterPay') }}
          </p>
        </div>
        <div class="lib__search">
          <el-icon :size="15"><Search /></el-icon>
          <input
            v-model="keyword"
            type="text"
            :placeholder="$t('lib.searchPlaceholder')"
            @keyup.enter="applySearch"
          />
          <button @click="applySearch">{{ $t('common.search') }}</button>
        </div>
      </div>
    </section>

    <div class="pt-container lib__body">
      <!-- 左栏筛选（桌面） -->
      <aside class="filters" v-if="!isMobile">
        <div class="filters__group">
          <div class="filters__title">{{ $t('lib.filterStyle') }}</div>
          <button class="filters__opt" :class="{ on: !cat }" @click="setFilter('cat', '')">
            {{ $t('common.all') }} <span class="pt-mono">{{ totalAll }}</span>
          </button>
          <button
            v-for="c in categories"
            :key="c.id"
            class="filters__opt"
            :class="{ on: String(cat) === String(c.id) }"
            @click="setFilter('cat', c.id)"
          >{{ c.name }} <span class="pt-mono">{{ c.count }}</span></button>
        </div>

        <div class="filters__group">
          <div class="filters__title">{{ $t('lib.filterWidth') }}</div>
          <button
            v-for="s in sizeOpts"
            :key="s.key"
            class="filters__opt"
            :class="{ on: size === s.key }"
            @click="setFilter('size', size === s.key ? '' : s.key)"
          >{{ s.label }} <span class="pt-mono" v-if="countOf('needle', s.key)">{{ countOf('needle', s.key) }}</span></button>
        </div>

        <div class="filters__group">
          <div class="filters__title">{{ $t('lib.filterColors') }}</div>
          <div class="filters__chips">
            <button
              v-for="c in colorOpts"
              :key="c.key"
              class="filters__chip"
              :class="{ on: colors === c.key }"
              @click="setFilter('colors', colors === c.key ? '' : c.key)"
            >{{ c.label }}<i class="n" v-if="countOf('colors', c.key)">{{ countOf('colors', c.key) }}</i></button>
          </div>
        </div>

        <div class="filters__group">
          <div class="filters__title">{{ $t('lib.filterBits') }}</div>
          <div class="filters__chips">
            <button
              v-for="b in bitOpts"
              :key="b.key"
              class="filters__chip"
              :class="{ on: bits === b.key }"
              @click="setFilter('bits', bits === b.key ? '' : b.key)"
            >{{ b.label }}<i class="n" v-if="countOf('bits', b.key)">{{ countOf('bits', b.key) }}</i></button>
          </div>
        </div>

        <button class="filters__reset" v-if="hasFilter" @click="resetAll">{{ $t('lib.resetAll') }}</button>
      </aside>

      <!-- 主区 -->
      <div class="lib__main">
        <div class="lib__bar">
          <div class="lib__bar-left">
            <button class="lib__filterbtn" v-if="isMobile" @click="filterDrawer = true">
              <el-icon :size="15"><Filter /></el-icon> {{ $t('product.filter') }}
              <span v-if="activeCount" class="lib__badge">{{ activeCount }}</span>
            </button>
            <div class="lib__count">
              {{ $t('product.total') }} <b class="pt-mono">{{ total }}</b> {{ $t('lib.itemUnit') }}
              <template v-if="keyword.trim()"> · 关键词「{{ keyword.trim() }}」</template>
            </div>
          </div>

          <div class="lib__bar-right">
            <div class="sorts">
              <button
                v-for="s in sorts"
                :key="s.key"
                :class="{ on: sort === s.key }"
                @click="setSort(s.key)"
              >{{ s.label }}</button>
            </div>
            <div class="dens" v-if="!isMobile">
              <button v-for="d in [3, 4, 5]" :key="d" :class="{ on: density === d }" @click="density = d">
                <span v-for="n in d" :key="n" class="dens__bar"></span>
              </button>
            </div>
          </div>
        </div>

        <!-- 已选条件 -->
        <div class="chips-row" v-if="activeChips.length">
          <button v-for="c in activeChips" :key="c.key" class="chips-row__item" @click="clearChip(c.key)">
            {{ c.label }} <el-icon :size="11"><Close /></el-icon>
          </button>
          <button class="chips-row__clear" @click="resetAll">{{ $t('lib.clearAll') }}</button>
        </div>

        <!-- 列表 -->
        <div v-if="loading && !list.length" class="mason" v-masonry :style="{ '--cols': density }">
          <div
            v-for="n in 12"
            :key="n"
            class="skel"
            :style="{ aspectRatio: skelRatios[n % skelRatios.length] }"
          ></div>
        </div>

        <div v-else-if="list.length" class="mason" v-masonry :style="{ '--cols': density }">
          <PatternCard v-for="p in list" :key="p.id" :product="p" />
        </div>

        <div v-else class="pt-empty">
          <el-icon :size="38"><Picture /></el-icon>
          <h3>{{ $t('lib.emptyTitle') }}</h3>
          <p>{{ $t('lib.emptyDesc') }}</p>
          <button class="pt-btn pt-btn--ink pt-btn--sm" @click="resetAll">{{ $t('home.viewAll') }}</button>
        </div>

        <div class="lib__foot" v-if="list.length">
          <button
            v-if="hasMore"
            class="pt-btn pt-btn--ghost lib__more"
            :disabled="loading"
            @click="loadMore"
          >{{ loading ? $t('lib.loading') : $t('lib.loadMore', { n: total - list.length }) }}</button>
          <el-pagination
            v-if="!isMobile"
            background
            layout="prev, pager, next"
            :current-page="page"
            :page-size="limit"
            :total="total"
            @current-change="onPageChange"
          />
        </div>
      </div>
    </div>

    <!-- 移动端筛选抽屉 -->
    <el-drawer v-model="filterDrawer" direction="btt" size="72%" title="筛选花型">
      <div class="mfilter">
        <div class="filters__group">
          <div class="filters__title">{{ $t('lib.filterStyle') }}</div>
          <div class="filters__chips">
            <button class="filters__chip" :class="{ on: !cat }" @click="setFilter('cat', '')">{{ $t('common.all') }}</button>
            <button
              v-for="c in categories" :key="c.id"
              class="filters__chip"
              :class="{ on: String(cat) === String(c.id) }"
              @click="setFilter('cat', c.id)"
            >{{ c.name }}</button>
          </div>
        </div>
        <div class="filters__group">
          <div class="filters__title">{{ $t('lib.filterWidth') }}</div>
          <div class="filters__chips">
            <button
              v-for="s in sizeOpts" :key="s.key"
              class="filters__chip" :class="{ on: size === s.key }"
              @click="setFilter('size', size === s.key ? '' : s.key)"
            >{{ s.label }}</button>
          </div>
        </div>
        <div class="filters__group">
          <div class="filters__title">{{ $t('lib.filterColors') }}</div>
          <div class="filters__chips">
            <button v-for="c in colorOpts" :key="c.key" class="filters__chip" :class="{ on: colors === c.key }"
              @click="setFilter('colors', colors === c.key ? '' : c.key)">{{ c.label }}<i class="n" v-if="countOf('colors', c.key)">{{ countOf('colors', c.key) }}</i></button>
          </div>
        </div>
        <div class="mfilter__foot">
          <button class="pt-btn pt-btn--ghost" @click="resetAll">{{ $t('product.reset') }}</button>
          <button class="pt-btn pt-btn--primary" @click="filterDrawer = false">查看 {{ total }} 款</button>
        </div>
      </div>
    </el-drawer>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { Search, Picture, Filter, Close } from '@element-plus/icons-vue'
import { ElMessage } from 'element-plus'
import PatternCard from '@/components/PatternCard.vue'
import { getProductList, getProductFacets } from '@/api/product'
import { getPatternCategories, getPatternStats } from '@/api/pattern'
import { money } from '@/utils/pattern'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()

const categories = ref([])
const totalAll = ref(0)
const libPrice = ref(null)
const list = ref([])
const total = ref(0)
const page = ref(1)
const limit = 24
const loading = ref(false)

const keyword = ref('')
const cat = ref('')
const size = ref('')
const colors = ref('')
const bits = ref('')
const sort = ref('new')
const density = ref(4)
const filterDrawer = ref(false)

const sorts = [
  { key: 'new', label: t('lib.sortNew') },
  { key: 'default', label: t('lib.sortCode') },
  { key: 'sales', label: t('lib.sortSales') },
]
const sizeOpts = [
  { key: 's', label: t('lib.sizeS'), min: 0, max: 100 },
  { key: 'm', label: t('lib.sizeM'), min: 101, max: 200 },
  { key: 'l', label: t('lib.sizeL'), min: 201, max: 300 },
  { key: 'xl', label: t('lib.sizeXl'), min: 301, max: 99999 },
]
// 色数 / 位深按「档」筛，不按原值：实际数据里 8 色只有 2 款，
// 按原值给选项会出现“选了几乎没结果”的坑，档位与款数都由后端 facets 给出。
const colorOpts = [
  { key: '256', label: t('lib.color256') },
  { key: 'mid', label: t('lib.colorMid') },
  { key: 'low', label: t('lib.colorLow') },
  { key: 'none', label: t('lib.colorNone') },
]
const bitOpts = [
  { key: '8', label: '8 bit' },
  { key: '24', label: '24 bit' },
  { key: 'low', label: t('lib.bitLow') },
]
const facets = ref({})
const countOf = (dim, key) => {
  const d = facets.value[dim]
  return d && d[key] !== undefined ? d[key] : null
}

const isMobile = ref(window.innerWidth <= 900)
const onResize = () => { isMobile.value = window.innerWidth <= 900 }
const skelRatios = ['1', '0.8', '1.3', '0.67', '1.1', '0.9']

const pick = (res) => res?.data?.list || res?.data || []
const hasMore = computed(() => list.value.length < total.value)

const activeCount = computed(() =>
  [cat.value, size.value, colors.value, bits.value].filter(Boolean).length
)
const hasFilter = computed(() => activeCount.value > 0 || !!keyword.value.trim())

const activeChips = computed(() => {
  const out = []
  if (keyword.value.trim()) out.push({ key: 'keyword', label: `关键词：${keyword.value.trim()}` })
  if (cat.value) {
    const c = categories.value.find((x) => String(x.id) === String(cat.value))
    out.push({ key: 'cat', label: c ? c.name : '风格' })
  }
  if (size.value) out.push({ key: 'size', label: (sizeOpts.find((s) => s.key === size.value) || {}).label || '' })
  if (colors.value) out.push({ key: 'colors', label: (colorOpts.find((c) => c.key === colors.value) || {}).label || `${colors.value} 色` })
  if (bits.value) out.push({ key: 'bits', label: (bitOpts.find((b) => b.key === bits.value) || {}).label || `${bits.value} bit` })
  return out
})

const buildParams = () => {
  const p = { page: page.value, limit, sort: sort.value, is_virtual: 1 }
  if (keyword.value.trim()) p.keyword = keyword.value.trim()
  if (cat.value) p.category_id = cat.value
  const sr = sizeOpts.find((s) => s.key === size.value)
  if (sr) { p.width_min = sr.min; p.width_max = sr.max }
  if (colors.value) p.colors = colors.value
  if (bits.value) p.bits = bits.value
  return p
}

const fetchList = async (append = false) => {
  loading.value = true
  try {
    const res = await getProductList(buildParams())
    const rows = pick(res)
    total.value = Number(res?.data?.total || rows.length)
    list.value = append ? list.value.concat(rows) : rows
  } catch (e) {
    ElMessage.error('花型列表加载失败，请稍后重试')
    if (!append) { list.value = []; total.value = 0 }
  } finally {
    loading.value = false
  }
}

const fetchMeta = async () => {
  try {
    const [c, s, f] = await Promise.all([
      getPatternCategories().catch(() => null),
      getPatternStats().catch(() => null),
      getProductFacets().catch(() => null),
    ])
    categories.value = (c?.data || []).filter((x) => Number(x.count) > 0)
    totalAll.value = Number(s?.data?.total || 0)
    libPrice.value = s?.data?.min_price ?? null

    // 档位真实款数：拿不到就不显示数字，不影响筛选本身
    const map = {}
    ;(f?.data?.dims || []).forEach((d) => {
      map[d.dim] = {}
      ;(d.items || []).forEach((it) => { map[d.dim][it.key] = it.count })
    })
    facets.value = map
  } catch (e) { /* 静默 */ }
}

const syncQuery = () => {
  const q = {}
  if (keyword.value.trim()) q.keyword = keyword.value.trim()
  if (cat.value) q.category_id = cat.value
  if (size.value) q.size = size.value
  if (colors.value) q.colors = colors.value
  if (bits.value) q.bits = bits.value
  if (sort.value !== 'new') q.sort = sort.value
  router.replace({ path: '/patterns', query: q })
}

const reload = () => {
  page.value = 1
  syncQuery()
  fetchList()
}

const setFilter = (k, v) => {
  if (k === 'cat') cat.value = v
  if (k === 'size') size.value = v
  if (k === 'colors') colors.value = v
  if (k === 'bits') bits.value = v
  reload()
}

const clearChip = (k) => {
  if (k === 'keyword') keyword.value = ''
  if (k === 'cat') cat.value = ''
  if (k === 'size') size.value = ''
  if (k === 'colors') colors.value = ''
  if (k === 'bits') bits.value = ''
  reload()
}

const applySearch = () => reload()

const setSort = (k) => {
  if (sort.value === k) return
  sort.value = k
  reload()
}

const onPageChange = (p) => {
  page.value = p
  fetchList()
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

const loadMore = () => {
  page.value += 1
  fetchList(true)
}

const resetAll = () => {
  keyword.value = ''
  cat.value = ''
  size.value = ''
  colors.value = ''
  bits.value = ''
  sort.value = 'new'
  filterDrawer.value = false
  reload()
}

// URL → 状态（支持从首页/详情页带参进入）
// 色数/位深只认新档位键；老的 ?colors=8 这类原值链接直接忽略，避免筛出空结果
const pickKey = (opts, v) => (opts.some((o) => o.key === String(v)) ? String(v) : '')
const syncFromQuery = () => {
  const q = route.query
  keyword.value = String(q.keyword || '')
  cat.value = String(q.category_id || '')
  size.value = String(q.size || '')
  colors.value = pickKey(colorOpts, q.colors)
  bits.value = pickKey(bitOpts, q.bits)
  sort.value = String(q.sort || 'new')
}

watch(() => route.query, (q) => {
  if (route.path !== '/patterns') return
  const sig = [q.keyword, q.category_id, q.size, q.colors, q.bits, q.sort].join('|')
  const cur = [keyword.value, cat.value, size.value, colors.value, bits.value, sort.value].join('|')
  if (sig === cur) return
  syncFromQuery()
  page.value = 1
  fetchList()
})

onMounted(() => {
  window.addEventListener('resize', onResize)
  syncFromQuery()
  fetchMeta()
  fetchList()
})
onBeforeUnmount(() => window.removeEventListener('resize', onResize))
</script>

<style scoped>
/* ========== 页头 ========== */
.lib__head {
  background: var(--pt-ink, #101319);
  color: #fff;
  padding: 26px 0 24px;
}
.lib__head-inner {
  display: flex; align-items: center; justify-content: space-between;
  gap: 24px; flex-wrap: wrap;
}
.lib__title h1 {
  margin: 0 0 5px; font-size: 24px; font-weight: 800; letter-spacing: -.02em;
}
.lib__title p { margin: 0; font-size: 12.5px; color: rgba(255, 255, 255, .58); }
.lib__title b { color: #fff; }

.lib__search {
  display: flex; align-items: center; gap: 8px;
  background: rgba(255, 255, 255, .08);
  border: 1px solid rgba(255, 255, 255, .16);
  border-radius: 999px; padding: 5px 5px 5px 15px;
  min-width: 340px; color: rgba(255, 255, 255, .5);
}
.lib__search input {
  flex: 1; background: transparent; border: 0; outline: 0;
  color: #fff; font-size: 13.5px; min-width: 0;
}
.lib__search input::placeholder { color: rgba(255, 255, 255, .42); }
.lib__search button {
  height: 32px; padding: 0 17px; border-radius: 999px; border: 0;
  background: var(--pt-accent, #0f9d75); color: #fff;
  font-size: 12.5px; font-weight: 600; cursor: pointer;
}

/* ========== 主体两栏 ========== */
.lib__body {
  display: grid;
  grid-template-columns: 176px minmax(0, 1fr);
  gap: 28px;
  padding-top: 22px;
  align-items: start;
}

/* ========== 筛选 ========== */
.filters { position: sticky; top: 84px; }
.filters__group { margin-bottom: 22px; }
.filters__title {
  font-size: 11px; letter-spacing: .1em; text-transform: uppercase;
  color: var(--pt-muted, #9a978f); margin-bottom: 9px;
}
.filters__opt {
  display: flex; align-items: center; justify-content: space-between;
  width: 100%; padding: 7px 10px; margin-bottom: 2px;
  border: 0; background: transparent; border-radius: 8px;
  font-size: 13px; color: var(--pt-sub, #5c6068);
  cursor: pointer; text-align: left; transition: .14s;
}
.filters__opt:hover { background: #fff; color: var(--pt-text, #1a1d24); }
.filters__opt.on { background: #fff; color: var(--pt-text, #1a1d24); font-weight: 700; }
.filters__opt span { font-size: 10.5px; color: var(--pt-muted, #9a978f); font-weight: 400; }

.filters__chips { display: flex; flex-wrap: wrap; gap: 6px; }
.filters__chip {
  padding: 5px 11px; border-radius: 999px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  font-size: 12px; color: var(--pt-sub, #5c6068); cursor: pointer;
  transition: .14s;
}
.filters__chip:hover { border-color: var(--pt-line-strong, #d5d1c7); }
.filters__chip .n { font-style: normal; font-size: 10.5px; margin-left: 3px; color: #9aa0a6; }
.filters__chip.on .n { color: rgba(255, 255, 255, .65); }
.filters__chip.on {
  background: var(--pt-ink, #101319); border-color: var(--pt-ink, #101319);
  color: #fff; font-weight: 600;
}
.filters__reset {
  width: 100%; padding: 9px; border-radius: 8px;
  border: 1px dashed var(--pt-line-strong, #d5d1c7); background: transparent;
  font-size: 12px; color: var(--pt-sub, #5c6068); cursor: pointer;
}
.filters__reset:hover { color: var(--pt-text, #1a1d24); border-style: solid; }

/* ========== 工具条 ========== */
.lib__bar {
  display: flex; align-items: center; justify-content: space-between;
  gap: 14px; padding-bottom: 14px; flex-wrap: wrap;
}
.lib__bar-left { display: flex; align-items: center; gap: 10px; }
.lib__bar-right { display: flex; align-items: center; gap: 10px; }
.lib__count { font-size: 12.5px; color: var(--pt-sub, #5c6068); }
.lib__count b { color: var(--pt-text, #1a1d24); font-weight: 700; }

.lib__filterbtn {
  display: inline-flex; align-items: center; gap: 5px;
  height: 30px; padding: 0 12px; border-radius: 999px;
  border: 1px solid var(--pt-line-strong, #d5d1c7); background: #fff;
  font-size: 12.5px; color: var(--pt-text, #1a1d24); cursor: pointer;
}
.lib__badge {
  min-width: 16px; height: 16px; border-radius: 999px;
  background: var(--pt-accent, #0f9d75); color: #fff;
  font-size: 10px; line-height: 16px; text-align: center; padding: 0 4px;
}

.sorts {
  display: inline-flex; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: 999px; padding: 3px;
}
.sorts button {
  border: 0; background: transparent; height: 26px; padding: 0 12px;
  border-radius: 999px; font-size: 12.5px; color: var(--pt-sub, #5c6068);
  cursor: pointer; transition: .14s; white-space: nowrap;
}
.sorts button.on { background: var(--pt-ink, #101319); color: #fff; font-weight: 600; }

.dens { display: inline-flex; gap: 4px; align-items: center; }
.dens button {
  display: inline-flex; align-items: flex-end; gap: 2px;
  height: 28px; padding: 0 7px; border-radius: 7px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff; cursor: pointer;
}
.dens__bar { width: 3px; border-radius: 1px; background: var(--pt-muted, #9a978f); }
.dens__bar:nth-child(1) { height: 7px; }
.dens__bar:nth-child(2) { height: 10px; }
.dens__bar:nth-child(3) { height: 13px; }
.dens__bar:nth-child(4) { height: 16px; }
.dens__bar:nth-child(5) { height: 19px; }
.dens button.on { border-color: var(--pt-ink, #101319); }
.dens button.on .dens__bar { background: var(--pt-ink, #101319); }

/* 已选条件 */
.chips-row { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 14px; }
.chips-row__item {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 4px 10px; border-radius: 999px;
  background: var(--pt-accent-soft, #e6f6f0); color: var(--pt-accent-dark, #0b7a5b);
  border: 0; font-size: 11.5px; cursor: pointer;
}
.chips-row__clear {
  background: transparent; border: 0; font-size: 11.5px;
  color: var(--pt-muted, #9a978f); cursor: pointer; text-decoration: underline;
}

/* ========== 瀑布流（列数可调） ========== */
.mason {
  /* 真瀑布流：grid 按行铺，卡片按自身高度占 span，由 v-masonry 换算 */
  display: grid;
  grid-template-columns: repeat(var(--cols, 4), minmax(0, 1fr));
  grid-auto-rows: 8px;
  column-gap: 16px;
  row-gap: 0;
  align-items: start;
}
.mason > * {
  min-width: 0;
  margin: 0;
}
.skel {
  border-radius: var(--pt-r-md, 12px);
  background: linear-gradient(100deg, #eeece6 30%, #f7f6f2 50%, #eeece6 70%);
  background-size: 200% 100%;
  animation: shimmer 1.3s infinite;
}
@keyframes shimmer {
  from { background-position: 200% 0; }
  to { background-position: -200% 0; }
}

/* ========== 底部 ========== */
.lib__foot {
  display: flex; flex-direction: column; align-items: center;
  gap: 18px; padding: 32px 0 8px;
}
.lib__more { min-width: 220px; }
.lib__foot :deep(.el-pagination.is-background .el-pager li.is-active) {
  background-color: var(--pt-ink, #101319);
}

/* ========== 移动端 ========== */
.mfilter { padding: 4px 4px 0; }
.mfilter__foot {
  display: flex; gap: 10px; position: sticky; bottom: 0;
  background: #fff; padding: 12px 0 4px; margin-top: 8px;
}
.mfilter__foot .pt-btn { flex: 1; height: 42px; }

@media (max-width: 900px) {
  .lib__head { padding: 18px 0 16px; }
  .lib__title h1 { font-size: 20px; }
  .lib__search { min-width: 0; width: 100%; }
  .lib__body { grid-template-columns: 1fr; gap: 0; padding-top: 14px; }
  .filters { display: none; }
  .lib__bar { padding-bottom: 10px; }
  /* 手机 2 列：这里必须用 grid-template-columns，写 column-count 对 grid 无效，会挤成 4 列 */
  .mason { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 10px; }
  .mason > * { margin: 0; }
}
</style>
