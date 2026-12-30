<template>
  <div class="pt-page">
    <section class="mine-head">
      <div class="pt-container mine-head__inner">
        <div>
          <h1>{{ locale === 'en' ? 'My patterns' : '我的图案' }}</h1>
          <p>{{ locale === 'en' ? 'Your purchased BMP pattern originals — please save them after download' : '已购买的 BMP 花型原文件，下载后请自行保存' }}</p>
        </div>
        <div class="mine-head__stat" v-if="list.length">
          <b class="pt-mono">{{ list.length }}</b>
          <span>{{ locale === 'en' ? 'purchased patterns' : '款已购图案' }}</span>
        </div>
      </div>
    </section>

    <div class="pt-container">
      <div v-if="loading" class="mine-grid" v-masonry>
        <div v-for="n in 6" :key="n" class="mine-skeleton"></div>
      </div>

      <div v-else-if="!loggedIn" class="pt-empty mine-empty">
        <el-icon :size="40"><User /></el-icon>
        <h3>{{ locale === 'en' ? 'Log in to see your patterns' : '登录后查看已购图案' }}</h3>
        <p>{{ locale === 'en' ? 'Purchased patterns (delivery records); receipts stay in your account' : '购买过的花型（发货记录），账单长期保留在账号里' }}</p>
        <button class="pt-btn pt-btn--ink pt-btn--sm" @click="$router.push('/login')">{{ locale === 'en' ? 'Log in' : '去登录' }}</button>
      </div>

      <div v-else-if="!list.length" class="pt-empty mine-empty">
        <el-icon :size="40"><Picture /></el-icon>
        <h3>{{ locale === 'en' ? 'No patterns yet' : '还没有购买过图案' }}</h3>
        <p>花型库共 {{ stats.total || (locale === 'en' ? 'hundreds of' : '数百') }}{{ locale === 'en' ? ' patterns' : ' 款' }}，统一 {{ stats.min_price ? money(stats.min_price) : '—' }}，付款即可下载 BMP 原文件</p>
        <button class="pt-btn pt-btn--primary pt-btn--sm" @click="$router.push('/patterns')">{{ locale === 'en' ? 'Browse patterns' : '去挑花型' }}</button>
      </div>

      <div v-else class="mine-grid" v-masonry>
        <article v-for="p in list" :key="p.product_id" class="mine-card" :style="{ '--ar': cardRatio(p) }">
          <router-link :to="'/pattern/' + p.product_id" class="mine-card__thumb pt-checker">
            <img :src="imageUrl(p)" :alt="p.name" loading="lazy" @error="onImgError" />
            <span class="mine-card__no pt-mono">{{ patternNo(p.name) }}</span>
          </router-link>
          <div class="mine-card__body">
            <div class="mine-card__name">{{ p.name }}</div>
            <div class="mine-card__spec pt-mono">{{ specText(p.specs) || (locale === 'en' ? 'BMP original' : 'BMP 原文件') }}</div>
            <div class="mine-card__order pt-mono">{{ locale === 'en' ? 'Order ' : '订单 ' }}{{ p.order_no }}</div>
            <div class="mine-card__foot">
              <span class="mine-card__date">{{ formatDate(p.pay_time || p.order_created_at) }}</span>
              <button class="pt-btn pt-btn--primary pt-btn--sm" :disabled="downloadingId === p.product_id" @click="download(p)">
                <el-icon :size="14"><Download /></el-icon>
                {{ downloadingId === p.product_id ? (locale === 'en' ? 'Downloading' : '下载中') : (locale === 'en' ? 'Download' : '下载') }}
              </button>
            </div>
          </div>
        </article>
      </div>

      <div class="mine-tip" v-if="list.length">
        <el-icon :size="14"><InfoFilled /></el-icon>
        {{ locale === 'en' ? 'Files are BMP raw pixels, ready for CAD separation or machine files. Download right after payment and save it yourself; we keep the purchase record but do not guarantee repeat downloads.' : '文件为 BMP 原始像素，可直接导入 CAD 分解或生成机器文件；付款后可当场下载，请自行保存；本站保留购买账单，不承诺重复下载。' }}
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { User, Picture, Download, InfoFilled } from '@element-plus/icons-vue'
import { getMyPatterns, getPatternStats } from '@/api/pattern'
import { downloadPattern } from '@/api/order'
import { imageUrl, patternNo, specText, formatDate, money, onImgError } from '@/utils/pattern'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const loading = ref(true)
const loggedIn = ref(!!localStorage.getItem('tllos_pc_token'))
const list = ref([])
const stats = ref({ total: 0 })
const downloadingId = ref(null)

// 瀑布流：花型是四方连续图案，裁哪块都能接上，所以比例只做“窗口友好”的错落区间（3:4 ~ 4:3），
// 图片 cover 铺满卡片，不留白、也不出现长条空卡。
const cardRatio = (p) => {
  const w = Number(p?.specs?.width) || 0
  const h = Number(p?.specs?.height) || 0
  if (w > 0 && h > 0) return Math.min(Math.max(w / h, 0.75), 1.34).toFixed(4)
  return '1'
}

const load = async () => {
  loading.value = true
  try {
    const res = await getMyPatterns()
    list.value = res?.data?.list || []
    loggedIn.value = true
  } catch (e) {
    loggedIn.value = false
    list.value = []
  } finally {
    loading.value = false
  }
  getPatternStats().then((r) => { stats.value = r?.data || { total: 0 } }).catch(() => {})
}

const download = async (p) => {
  downloadingId.value = p.product_id
  try {
    const res = await downloadPattern(p.product_id, p.order_no)
    const blob = res.data
    const cd = res.headers?.['content-disposition'] || ''
    let filename = p.download_file || `${patternNo(p.name) || p.product_id}.bmp`
    const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd)
    if (m && m[1]) {
      try { filename = decodeURIComponent(m[1]) } catch (e) { filename = m[1] }
    }
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = filename
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    setTimeout(() => URL.revokeObjectURL(url), 3000)
    ElMessage.success((locale.value === 'en' ? 'Download started: ' : '已开始下载 ') + filename)
  } catch (e) {
    const status = e?.response?.status
    if (status === 403) ElMessage.error(locale.value === 'en' ? 'No paid order found for this pattern' : '未找到该图案的已支付订单')
    else if (status === 410) ElMessage.error(locale.value === 'en' ? 'Source file missing, please contact support' : '源文件缺失，请联系客服')
    else ElMessage.error(locale.value === 'en' ? 'Download failed, please retry' : '下载失败，请稍后重试')
  } finally {
    downloadingId.value = null
  }
}

onMounted(load)
</script>

<style scoped>
.mine-head { background: var(--pt-ink); color: #fff; padding: 30px 0 26px; }
.mine-head__inner { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; }
.mine-head h1 { margin: 0 0 6px; font-size: 26px; font-weight: 800; letter-spacing: -.02em; }
.mine-head p { margin: 0; font-size: 13px; color: rgba(255, 255, 255, .6); }
.mine-head__stat { display: flex; align-items: baseline; gap: 6px; }
.mine-head__stat b { font-size: 26px; }
.mine-head__stat span { font-size: 12px; color: rgba(255, 255, 255, .55); }

.mine-grid {
  /* 真瀑布流：与花型库同一套 grid + span 机制，见 directives/masonry.js */
  padding-top: 24px;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  grid-auto-rows: 8px;
  column-gap: 16px;
  row-gap: 0;
  align-items: start;
}
.mine-grid > * {
  min-width: 0;
  margin: 0;
}
@media (max-width: 1100px) { .mine-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 760px) { .mine-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 12px; } }
.mine-card {
  background: #fff;
  border: 1px solid var(--pt-line);
  border-radius: var(--pt-r-md);
  overflow: hidden;
  display: flex;
  flex-direction: column;
}
.mine-card__thumb {
  position: relative;
  aspect-ratio: var(--ar, 1);
  overflow: hidden;
  border-bottom: 1px solid var(--pt-line);
  background: var(--pt-paper);
}
.mine-card__thumb img {
  display: block; width: 100%; height: 100%;
  object-fit: cover;             
  image-rendering: pixelated;
}
.mine-card__no {
  position: absolute; top: 8px; left: 8px;
  font-size: 11px; font-weight: 700;
  background: rgba(255, 255, 255, .92);
  border: 1px solid var(--pt-line);
  border-radius: 6px; padding: 2px 7px;
}
.mine-card__body { padding: 10px 12px 12px; display: flex; flex-direction: column; gap: 5px; }
.mine-card__name {
  font-size: 13.5px; font-weight: 600; line-height: 1.35;
  display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.mine-card__spec { font-size: 11px; color: var(--pt-muted); }
.mine-card__order { font-size: 10.5px; color: var(--pt-muted); }
.mine-card__foot {
  margin-top: 8px;
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
}
.mine-card__date { font-size: 11px; color: var(--pt-sub); }

.mine-skeleton {
  aspect-ratio: 1 / 1.2;
  border-radius: var(--pt-r-md);
  background: linear-gradient(100deg, #eeece6 30%, #f7f6f2 50%, #eeece6 70%);
  background-size: 200% 100%;
  animation: shimmer 1.3s infinite;
}
@keyframes shimmer { from { background-position: 200% 0 } to { background-position: -200% 0 } }

.mine-empty { margin-top: 28px; }
.mine-tip {
  display: flex; align-items: center; gap: 8px;
  margin: 26px 0 8px; padding: 12px 16px;
  background: #fff; border: 1px solid var(--pt-line);
  border-radius: var(--pt-r-md);
  font-size: 12.5px; color: var(--pt-sub);
}
.mine-tip :deep(.el-icon) { color: var(--pt-accent); }

@media (max-width: 768px) {
  .mine-head { padding: 20px 0 18px; }
  .mine-head h1 { font-size: 21px; }
  .mine-grid { padding-top: 14px; }
}
</style>
