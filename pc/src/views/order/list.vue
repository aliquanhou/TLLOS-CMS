<template>
  <div class="ol">
    <div class="pt-container">
      <div class="ol__head">
        <h1>{{ $t('home.myOrders') }}</h1>
        <p>{{ $t('ol.sub') }}</p>
      </div>

      <!-- 状态筛选 -->
      <div class="tabs">
        <button
          v-for="t in tabs"
          :key="t.value"
          class="tab"
          :class="{ on: activeTab === t.value }"
          @click="switchTab(t.value)"
        >
          {{ t.label }}
          <span v-if="t.count" class="tab__count">{{ t.count }}</span>
        </button>
      </div>

      <!-- 骨架 -->
      <div v-if="loading" class="list">
        <div v-for="n in 3" :key="n" class="skeleton"></div>
      </div>

      <!-- 空态 -->
      <div v-else-if="!orders.length" class="empty">
        <el-icon :size="34"><Tickets /></el-icon>
        <h3>{{ $t('ol.emptyTitle') }}</h3>
        <p>{{ $t('ol.emptyDesc') }}</p>
        <router-link class="pt-btn pt-btn--primary" to="/patterns">{{ $t('ol.pickPattern') }}</router-link>
      </div>

      <!-- 列表 -->
      <div v-else class="list">
        <article class="oc" v-for="o in orders" :key="o.id || o.order_no">
          <header class="oc__head">
            <span class="oc__no pt-mono">{{ o.order_no }}</span>
            <span class="oc__time">{{ (o.created_at || '').slice(0, 16) }}</span>
            <span class="oc__badge" :class="statusOf(o).key">
              {{ statusOf(o).text }}
            </span>
          </header>

          <div class="oc__items">
            <div class="oc__item" v-for="it in (o.items || [])" :key="it.id || it.product_id">
              <router-link class="oc__thumb" :to="`/pattern/${it.product_id}`">
                <img :src="imgOf(it)" :alt="nameOf(it)" loading="lazy" @error="onImgErr" />
              </router-link>
              <div class="oc__info">
                <router-link class="oc__name" :to="`/pattern/${it.product_id}`">{{ nameOf(it) }}</router-link>
                <span class="oc__spec pt-mono">{{ $t('ol.spec', { s: itemState(o) }) }}</span>
              </div>
              <div class="oc__money">
                <span class="pt-price"><i>¥</i>{{ Number(it.price || 0).toFixed(0) }}</span>
                <em>×{{ it.quantity || 1 }}</em>
              </div>
            </div>
          </div>

          <footer class="oc__foot">
            <div class="oc__sum">
              {{ $t('ol.count', { n: (o.items || []).length }) }}
              <b class="pt-price"><i>¥</i>{{ o.pay_amount || o.total_amount || '0.00' }}</b>
            </div>
            <div class="oc__acts">
              <template v-if="Number(o.status) === 0">
                <button class="act act--ghost" @click="cancel(o)">{{ $t('ol.cancel') }}</button>
                <router-link class="act act--primary" :to="`/pay/${o.order_no}`">{{ $t('ol.pay') }}</router-link>
              </template>
              <template v-else-if="isPaid(o)">
                <button
                  class="act act--ghost"
                  :disabled="busyOrder === o.order_no"
                  @click="downloadAll(o)"
                >
                  {{ busyOrder === o.order_no ? t('ol.packing') : t('ol.downloadAll') }}
                </button>
                <router-link class="act act--primary" :to="`/pattern/${(o.items || [])[0]?.product_id}`">
                  {{ $t('ol.viewPattern') }}
                </router-link>
              </template>
              <template v-else>
                <span class="oc__note">{{ Number(o.refund_status) === 2 ? t('ol.refundedNote') : t('ol.closedNote') }}</span>
                <router-link class="act act--ghost" :to="`/pattern/${(o.items || [])[0]?.product_id}`">
                  {{ $t('ol.viewPattern') }}
                </router-link>
              </template>
            </div>
          </footer>
        </article>
      </div>

      <!-- 分页 -->
      <div class="pager" v-if="total > limit">
        <button class="pager__btn" :disabled="page <= 1" @click="goPage(page - 1)">{{ $t('ol.prev') }}</button>
        <span class="pager__info pt-mono">{{ page }} / {{ Math.ceil(total / limit) }}</span>
        <button class="pager__btn" :disabled="page >= Math.ceil(total / limit)" @click="goPage(page + 1)">{{ $t('ol.next') }}</button>
      </div>

      <p class="ol__tip">
        {{ $t('ol.notice') }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Tickets } from '@element-plus/icons-vue'
import { getOrderList, cancelOrder, downloadPattern } from '@/api/order'
import { thumbUrl } from '@/utils/pattern'

const route = useRoute()
const router = useRouter()

const { t } = useI18n()
const orders = ref([])
const loading = ref(true)
const activeTab = ref('all')
const page = ref(1)
const limit = ref(10)
const total = ref(0)
const busyOrder = ref(null)

const tabs = computed(() => {
  const paid = orders.value.filter(isPaid).length
  const wait = orders.value.filter((o) => Number(o.status) === 0).length
  return [
    { label: t('ol.stAll'), value: 'all', count: orders.value.length },
    { label: t('ol.stWait'), value: 'wait', count: wait },
    { label: t('ol.stPaid'), value: 'paid', count: paid },
  ]
})

/** 钱真的付了、图案真能取：只有 1/2/3 三种状态 */
function isPaid(o) {
  return [1, 2, 3].includes(Number(o.status))
}

/** 界面上要区分：待支付 / 已付款 / 已完成 / 已退款 / 已关闭 */
function statusOf(o) {
  const s = Number(o.status)
  const rf = Number(o.refund_status || 0)
  if (s === 0) return { key: 'wait', text: t('ol.stWait') }
  if (rf === 2) return { key: 'refunded', text: t('ol.stRefunded') }
  if (rf === 1) return { key: 'refunding', text: t('ol.stRefunding') }
  if (s === 1) return { key: 'ok', text: t('ol.stPaid') }
  if (s === 2) return { key: 'ok', text: t('ol.stPaid') }
  if (s === 3) return { key: 'ok', text: t('ol.stDone') }
  return { key: 'closed', text: t('ol.stClosed') }
}

/** 商品行的交付状态说明：没付款不能写“已发货” */
function itemState(o) {
  const k = statusOf(o).key
  if (k === 'ok') return t('ol.okDownload')
  if (k === 'wait') return t('ol.stWait')
  if (k === 'refunding') return t('ol.stRefunding')
  if (k === 'refunded') return t('ol.stRefunded')
  return '订单已关闭'
}

const nameOf = (it) => it.product_name || it.name || t('ol.patternFallback')
const imgOf = (it) => {
  const src = it.product_image || it.main_image || it.image || ''
  return src ? thumbUrl(src) : '/placeholder.svg'
}
const onImgErr = (e) => { e.target.src = '/placeholder.svg' }

const load = async () => {
  loading.value = true
  try {
    const params = { page: page.value, limit: limit.value }
    if (activeTab.value === 'wait') params.status = 0
    if (activeTab.value === 'paid') params.status = 1
    const res = await getOrderList(params)
    const d = res.data || {}
    let list = d.list || (Array.isArray(d) ? d : [])
    if (activeTab.value === 'paid') list = list.filter(isPaid)
    if (activeTab.value === 'wait') list = list.filter((o) => !isPaid(o))
    orders.value = list
    total.value = d.total || list.length
  } catch (e) {
    orders.value = []
  } finally {
    loading.value = false
  }
}

const switchTab = (v) => {
  activeTab.value = v
  page.value = 1
  load()
}

const goPage = (p) => {
  page.value = p
  load()
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

const cancel = async (o) => {
  try {
    await ElMessageBox.confirm(t('ol.cancelMsg'), t('ol.cancel'), {
      confirmButtonText: t('ol.cancelYes'),
      cancelButtonText: t('ol.cancelNo'),
      type: 'warning',
    })
  } catch (e) { return }
  try {
    await cancelOrder(o.id)
    ElMessage.success(t('ol.sCancelled'))
    load()
  } catch (e) {
    ElMessage.error(e.message || t('ol.eCancel'))
  }
}

const saveBlob = (blob, headers, fallback) => {
  const cd = headers?.['content-disposition'] || ''
  let filename = fallback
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
}

const downloadAll = async (o) => {
  const items = o.items || []
  if (!items.length) return
  busyOrder.value = o.order_no
  let ok = 0
  for (const it of items) {
    try {
      const res = await downloadPattern(it.product_id, o.order_no)
      saveBlob(res.data, res.headers, `${it.product_id}.bmp`)
      ok++
      await new Promise((r) => setTimeout(r, 350))
    } catch (e) { /* 单个失败不中断 */ }
  }
  busyOrder.value = null
  if (ok === items.length) ElMessage.success(t('ol.sDownloaded', { n: ok }))
  else if (ok > 0) ElMessage.warning(t('ol.wPartial', { n: ok }))
  else ElMessage.error(t('ol.eDownload'))
}

onMounted(() => {
  const s = route.query.status
  if (s === '0' || s === 'pending') activeTab.value = 'wait'
  else if (s === '1' || s === 'paid') activeTab.value = 'paid'
  load()
})
</script>

<style scoped>
.ol { padding: 20px 0 60px; }
.ol__head { padding-bottom: 16px; }
.ol__head h1 { margin: 0 0 6px; font-size: 24px; font-weight: 800; letter-spacing: -.02em; }
.ol__head p { margin: 0; font-size: 12.5px; color: var(--pt-sub, #5c6068); }

.tabs { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; }
.tab {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 15px; border-radius: 999px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  font-size: 12.5px; color: var(--pt-sub, #5c6068); cursor: pointer;
  transition: .15s;
}
.tab:hover { border-color: var(--pt-line-strong, #d5d1c7); }
.tab.on {
  background: var(--pt-ink, #101319); border-color: var(--pt-ink, #101319);
  color: #fff; font-weight: 600;
}
.tab__count { font-size: 11px; opacity: .7; font-variant-numeric: tabular-nums; }

.list { display: flex; flex-direction: column; gap: 12px; }

.oc {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); overflow: hidden;
}
.oc__head {
  display: flex; align-items: center; gap: 12px;
  padding: 11px 16px; background: var(--pt-paper, #f7f6f2);
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
  font-size: 12px;
}
.oc__no { font-weight: 600; color: var(--pt-text, #1a1d24); }
.oc__time { color: var(--pt-muted, #9a978f); }
.oc__badge {
  margin-left: auto; padding: 2px 9px; border-radius: 999px; font-size: 11px;
}
.oc__badge.ok { background: var(--pt-accent-soft, #e6f6f0); color: var(--pt-accent-dark, #0b7a5b); }
.oc__badge.wait { background: #fff2e8; color: #d4380d; }
.oc__badge.refunded { background: #f2f3f5; color: #6b7280; }
.oc__badge.refunding { background: #fff7e6; color: #ad6800; }
.oc__badge.closed { background: #f2f3f5; color: #8c8c8c; }
.oc__note { font-size: 12px; color: var(--pt-muted, #9a978f); margin-right: 10px; }

.oc__items { padding: 2px 16px; }
.oc__item {
  display: flex; align-items: center; gap: 12px;
  padding: 11px 0; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.oc__item:last-child { border-bottom: 0; }
.oc__thumb {
  width: 52px; height: 52px; border-radius: 8px; overflow: hidden;
  background: var(--pt-paper, #f7f6f2); flex-shrink: 0;
}
.oc__thumb img {
  width: 100%; height: 100%; object-fit: contain;
  image-rendering: pixelated;
}
.oc__info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
.oc__name {
  font-size: 13px; font-weight: 600; color: var(--pt-text, #1a1d24);
  text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.oc__name:hover { color: var(--pt-accent-dark, #0b7a5b); }
.oc__spec { font-size: 11px; color: var(--pt-muted, #9a978f); }
.oc__money { display: flex; align-items: baseline; gap: 3px; flex-shrink: 0; }
.oc__money .pt-price { font-size: 15px; }
.oc__money em { font-style: normal; font-size: 11px; color: var(--pt-muted, #9a978f); }

.oc__foot {
  display: flex; align-items: center; justify-content: space-between;
  gap: 12px; padding: 12px 16px;
  border-top: 1px solid var(--pt-line, #e8e5dd);
  background: #fcfcfb;
}
.oc__sum { font-size: 12px; color: var(--pt-sub, #5c6068); }
.oc__sum b { font-size: 18px; margin-left: 4px; }
.oc__acts { display: flex; gap: 8px; }
.act {
  display: inline-flex; align-items: center; justify-content: center;
  height: 32px; padding: 0 16px; border-radius: 999px;
  font-size: 12.5px; font-weight: 600; cursor: pointer;
  text-decoration: none; border: 1px solid transparent;
  transition: .15s;
}
.act--ghost { background: #fff; border-color: var(--pt-line-strong, #d5d1c7); color: var(--pt-sub, #5c6068); }
.act--ghost:hover { border-color: var(--pt-sub, #5c6068); color: var(--pt-text, #1a1d24); }
.act--ghost:disabled { opacity: .5; cursor: default; }
.act--primary { background: var(--pt-ink, #101319); color: #fff; }
.act--primary:hover { background: #000; }

.empty {
  display: flex; flex-direction: column; align-items: center; gap: 10px;
  padding: 64px 20px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: var(--pt-r-md, 12px);
  text-align: center;
}
.empty :deep(.el-icon) { color: var(--pt-muted, #9a978f); }
.empty h3 { margin: 4px 0 0; font-size: 15px; font-weight: 700; }
.empty p { margin: 0 0 8px; font-size: 12.5px; color: var(--pt-sub, #5c6068); }

.skeleton {
  height: 132px; border-radius: var(--pt-r-md, 12px);
  background: linear-gradient(100deg, #eeece6 30%, #f7f6f2 50%, #eeece6 70%);
  background-size: 200% 100%; animation: shimmer 1.3s infinite;
}
@keyframes shimmer { from { background-position: 200% 0 } to { background-position: -200% 0 } }

.pager { display: flex; align-items: center; justify-content: center; gap: 14px; margin-top: 20px; }
.pager__btn {
  height: 34px; padding: 0 16px; border-radius: 999px;
  border: 1px solid var(--pt-line-strong, #d5d1c7); background: #fff;
  font-size: 12.5px; color: var(--pt-sub, #5c6068); cursor: pointer;
}
.pager__btn:disabled { opacity: .45; cursor: default; }
.pager__info { font-size: 12px; color: var(--pt-muted, #9a978f); }

.ol__tip {
  margin: 22px 0 0; font-size: 11.5px; line-height: 1.8;
  color: var(--pt-muted, #9a978f); text-align: center;
}

@media (max-width: 768px) {
  .ol { padding: 14px 0 40px; }
  .ol__head h1 { font-size: 20px; }
  .oc__head { padding: 9px 12px; flex-wrap: wrap; gap: 8px; }
  .oc__items { padding: 2px 12px; }
  .oc__foot { padding: 10px 12px; flex-direction: column; align-items: stretch; gap: 10px; }
  .oc__acts { justify-content: flex-end; }
  .oc__sum b { font-size: 16px; }
}
</style>
