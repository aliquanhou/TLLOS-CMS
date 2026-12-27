<template>
  <div class="od">
    <div class="pt-container">
      <nav class="od__crumb">
        <router-link to="/orders">{{ $t('home.myOrders') }}</router-link>
        <span>/</span>
        <span class="current">{{ $t('od.title') }}</span>
      </nav>

      <div v-if="!order" class="od__loading">
        <div class="sk"></div><div class="sk"></div>
      </div>

      <template v-else>
        <!-- 状态 -->
        <section class="st" :class="paid ? 'is-paid' : 'is-wait'">
          <div class="st__icon">
            <el-icon :size="26"><Select v-if="paid" /><Clock v-else /></el-icon>
          </div>
          <div class="st__body">
            <h1>{{ headTitle }}</h1>
            <p>{{ headNote }}</p>
          </div>
          <div class="st__act">
            <router-link v-if="order.status === 0" class="pt-btn pt-btn--primary" :to="`/pay/${order.order_no}`">{{ $t('od.goPay') }}</router-link>
            <button v-else-if="paid" class="pt-btn pt-btn--ink" :disabled="busy" @click="downloadAll">
              {{ busy ? '打包中…' : '下载全部' }}
            </button>
            <router-link v-else class="pt-btn pt-btn--ghost" to="/patterns">{{ $t('od.pickPattern') }}</router-link>
          </div>
        </section>

        <!-- 图案 -->
        <section class="card">
          <div class="card__title">{{ $t('od.files') }} <span>{{ (order.items || []).length }} 款</span></div>
          <div class="item" v-for="it in (order.items || [])" :key="it.id || it.product_id">
            <router-link class="item__thumb" :to="`/pattern/${it.product_id}`">
              <img :src="imgOf(it)" :alt="nameOf(it)" loading="lazy" @error="onImgErr" />
            </router-link>
            <div class="item__info">
              <router-link class="item__name" :to="`/pattern/${it.product_id}`">{{ nameOf(it) }}</router-link>
              <span class="item__spec pt-mono">{{ specOf(it) }}</span>
              <span class="item__tag">{{ $t('od.fileNote') }}</span>
            </div>
            <div class="item__right">
              <span class="pt-price"><i>¥</i>{{ Number(it.price || 0).toFixed(0) }}</span>
              <button
                v-if="paid"
                class="item__dl"
                :disabled="busyItem === it.product_id"
                @click="downloadOne(it)"
              >
                {{ busyItem === it.product_id ? '下载中' : '下载' }}
              </button>
              <span v-else class="item__lock">{{ Number(order.status) === 0 ? '未付款' : '不可下载' }}</span>
            </div>
          </div>

          <div class="sum">
            <div class="sum__row"><span>{{ $t('od.subtotal') }}</span><b class="pt-mono">¥{{ order.total_amount || '0.00' }}</b></div>
            <div class="sum__row"><span>{{ $t('od.delivery') }}</span><b>{{ $t('od.downloadLink') }}</b></div>
            <div class="sum__row"><span>{{ $t('od.delivery') }}</span><b>{{ $t('od.onlineDownload') }}</b></div>
            <div class="sum__total">
              <span>{{ $t('od.paid') }}</span>
              <span class="pt-price"><i>¥</i>{{ order.pay_amount || order.total_amount || '0.00' }}</span>
            </div>
          </div>
        </section>

        <!-- 订单信息 -->
        <section class="card">
          <div class="card__title">{{ $t('od.orderInfo') }}</div>
          <div class="meta">
            <div class="meta__row"><span>{{ $t('profile.orderNo') }}</span><b class="pt-mono">{{ order.order_no }}</b></div>
            <div class="meta__row"><span>{{ $t('order.createTime') }}</span><b>{{ order.created_at || '—' }}</b></div>
            <div class="meta__row"><span>{{ $t('od.paidAt') }}</span><b>{{ order.pay_time || '—' }}</b></div>
            <div class="meta__row"><span>{{ $t('od.payMethod') }}</span><b>{{ payMethodText }}</b></div>
            <div class="meta__row" v-if="order.mobile || order.receiver_mobile">
              <span>{{ $t('od.receiver') }}</span><b class="pt-mono">{{ maskMobile(order.mobile || order.receiver_mobile) }}</b>
            </div>
            <div class="meta__row" v-if="order.remark"><span>{{ $t('od.note') }}</span><b>{{ order.remark }}</b></div>
          </div>
          <p class="license">
            {{ $t('od.licenseText') }}
          </p>
        </section>
      </template>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Select, Clock } from '@element-plus/icons-vue'
import { getOrderDetail, downloadPattern } from '@/api/order'
import { thumbUrl, shortSpec } from '@/utils/pattern'

const route = useRoute()
const { t } = useI18n()
const order = ref(null)
const busy = ref(false)
const busyItem = ref(null)

const paid = computed(() => !!order.value && [1, 2, 3].includes(Number(order.value.status)))

const headTitle = computed(() => {
  const o = order.value
  if (!o) return ''
  const s = Number(o.status)
  const rf = Number(o.refund_status || 0)
  if (s === 0) return '待支付'
  if (rf === 2) return '已退款 · 款项原路退回'
  if (rf === 1) return '退款处理中'
  if (s === 1) return '已付款 · 文件可取'
  if (s === 2) return '已付款 · 文件可取'
  if (s === 3) return '已完成'
  return '订单已关闭'
})

const headNote = computed(() => {
  const o = order.value
  if (!o) return ''
  const s = Number(o.status)
  const rf = Number(o.refund_status || 0)
  if (s === 0) return t('od.payToDownload')
  if (rf === 2) return '这笔订单已退款关闭，文件下载权限随之收回；到账时间以支付宝为准，需要图案可以重新下单。'
  if (rf === 1) return '退款正在处理，到账后下载权限会自动收回。'
  if (s === 1 || s === 2 || s === 3) return '下面每款图案都可以下载 BMP 原文件（发货凭证），请保存到本地。'
  return '订单已关闭。如果钱已经扣了却没收到文件，请联系客服 0532-85501573。'
})

const payMethodText = computed(() => {
  const m = order.value?.pay_method
  const map = { alipay: '支付宝', wechat: '微信支付', balance: '余额支付' }
  return map[m] || (order.value?.pay_time ? '在线支付' : '未支付')
})

const nameOf = (it) => it.product_name || it.name || '图案'
const imgOf = (it) => {
  const src = it.product_image || it.main_image || it.image || ''
  return src ? thumbUrl(src) : '/placeholder.svg'
}
const onImgErr = (e) => { e.target.src = '/placeholder.svg' }
const specOf = (it) => {
  const s = it.specs
  if (typeof s === 'string') { try { return shortSpec(JSON.parse(s)) } catch (e) { return 'BMP 原文件' } }
  return shortSpec(s) || 'BMP 原文件'
}
const maskMobile = (m) => {
  const s = String(m || '')
  return /^\d{11}$/.test(s) ? s.slice(0, 3) + '****' + s.slice(-4) : (s || '—')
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

const downloadOne = async (it) => {
  busyItem.value = it.product_id
  try {
    const res = await downloadPattern(it.product_id, order.value.order_no)
    saveBlob(res.data, res.headers, `${it.product_id}.bmp`)
    ElMessage.success('已开始下载')
  } catch (e) {
    ElMessage.error('下载失败，请确认订单已付款')
  } finally {
    busyItem.value = null
  }
}

const downloadAll = async () => {
  const items = order.value?.items || []
  if (!items.length) return
  busy.value = true
  let ok = 0
  for (const it of items) {
    try {
      const res = await downloadPattern(it.product_id, order.value.order_no)
      saveBlob(res.data, res.headers, `${it.product_id}.bmp`)
      ok++
      await new Promise((r) => setTimeout(r, 350))
    } catch (e) { /* 单个失败继续 */ }
  }
  busy.value = false
  if (ok === items.length) ElMessage.success(`已下载 ${ok} 个文件`)
  else if (ok) ElMessage.warning(`${ok} 个成功，其余失败`)
  else ElMessage.error('下载失败，请确认订单已付款')
}

onMounted(async () => {
  try {
    const res = await getOrderDetail(route.params.id)
    order.value = res.data || res
  } catch (e) {
    ElMessage.error('订单加载失败')
  }
})
</script>

<style scoped>
.od { padding-bottom: 60px; }
.od__crumb {
  display: flex; align-items: center; gap: 8px;
  padding: 18px 0 0; font-size: 12.5px; color: var(--pt-muted, #9a978f);
}
.od__crumb a { color: var(--pt-sub, #5c6068); text-decoration: none; }
.od__crumb .current { color: var(--pt-text, #1a1d24); }
.od__loading { padding-top: 20px; display: flex; flex-direction: column; gap: 12px; }
.sk {
  height: 92px; border-radius: 12px;
  background: linear-gradient(100deg, #eeece6 30%, #f7f6f2 50%, #eeece6 70%);
  background-size: 200% 100%; animation: shimmer 1.3s infinite;
}
@keyframes shimmer { from { background-position: 200% 0 } to { background-position: -200% 0 } }

/* 状态条 */
.st {
  display: flex; align-items: center; gap: 16px;
  margin: 20px 0 14px; padding: 20px 22px;
  border-radius: var(--pt-r-md, 12px);
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
}
.st.is-paid { background: var(--pt-accent-soft, #e6f6f0); border-color: #cbeade; }
.st.is-wait { background: #fff8f0; border-color: #f6e2cd; }
.st__icon {
  width: 46px; height: 46px; border-radius: 14px; flex-shrink: 0;
  display: grid; place-items: center; background: rgba(255, 255, 255, .75);
  color: var(--pt-accent-dark, #0b7a5b);
}
.st.is-wait .st__icon { color: #d4380d; }
.st__body { flex: 1; min-width: 0; }
.st__body h1 { margin: 0 0 5px; font-size: 17px; font-weight: 800; letter-spacing: -.01em; }
.st__body p { margin: 0; font-size: 12.5px; color: var(--pt-sub, #5c6068); }
.st__act { flex-shrink: 0; }

/* 卡片 */
.card {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 18px 20px; margin-bottom: 14px;
}
.card__title {
  display: flex; align-items: center; gap: 8px;
  font-size: 13.5px; font-weight: 700; margin-bottom: 6px;
}
.card__title span { font-size: 11.5px; font-weight: 400; color: var(--pt-muted, #9a978f); }

.item {
  display: flex; align-items: center; gap: 14px;
  padding: 13px 0; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.item:first-of-type { padding-top: 8px; }
.item__thumb {
  width: 68px; height: 68px; border-radius: 9px; overflow: hidden;
  background: var(--pt-paper, #f7f6f2); flex-shrink: 0;
  display: block;
}
.item__thumb img { width: 100%; height: 100%; object-fit: contain; image-rendering: pixelated; }
.item__info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.item__name {
  font-size: 14px; font-weight: 700; color: var(--pt-text, #1a1d24); text-decoration: none;
}
.item__name:hover { color: var(--pt-accent-dark, #0b7a5b); }
.item__spec { font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.item__tag { font-size: 11px; color: var(--pt-accent-dark, #0b7a5b); }
.item__right { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; flex-shrink: 0; }
.item__right .pt-price { font-size: 17px; }
.item__dl {
  height: 28px; padding: 0 14px; border-radius: 999px;
  border: 0; background: var(--pt-ink, #101319); color: #fff;
  font-size: 12px; font-weight: 600; cursor: pointer;
}
.item__dl:disabled { opacity: .55; cursor: default; }
.item__lock { font-size: 11.5px; color: var(--pt-muted, #9a978f); }

/* 金额 */
.sum { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--pt-line, #e8e5dd); }
.sum__row {
  display: flex; justify-content: space-between;
  padding: 5px 0; font-size: 12.5px; color: var(--pt-sub, #5c6068);
}
.sum__row b { color: var(--pt-text, #1a1d24); font-weight: 600; }
.sum__total {
  display: flex; align-items: baseline; justify-content: space-between;
  margin-top: 10px; padding-top: 12px;
  border-top: 1px dashed var(--pt-line-strong, #d5d1c7);
  font-size: 13px; color: var(--pt-sub, #5c6068);
}
.sum__total .pt-price { font-size: 26px; }

/* meta */
.meta { display: flex; flex-direction: column; }
.meta__row {
  display: flex; justify-content: space-between; gap: 16px;
  padding: 7px 0; font-size: 12.5px; color: var(--pt-sub, #5c6068);
}
.meta__row b {
  color: var(--pt-text, #1a1d24); font-weight: 600;
  max-width: 66%; text-align: right; word-break: break-all;
}
.license {
  margin: 14px 0 0; padding-top: 12px;
  border-top: 1px solid var(--pt-line, #e8e5dd);
  font-size: 11px; line-height: 1.75; color: var(--pt-muted, #9a978f);
}

@media (max-width: 768px) {
  .st { flex-wrap: wrap; padding: 16px; gap: 12px; }
  .st__body h1 { font-size: 15.5px; }
  .st__act { width: 100%; }
  .st__act .pt-btn { width: 100%; }
  .card { padding: 14px 15px; }
  .item__thumb { width: 58px; height: 58px; }
  .sum__total .pt-price { font-size: 22px; }
}
</style>
