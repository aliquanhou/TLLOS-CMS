<template>
  <div class="pay">
    <div class="pt-container">
      
      <nav class="pay__crumb">
        <router-link to="/patterns">{{ locale === 'en' ? 'Pattern Library' : '花型库' }}</router-link>
        <span>/</span>
        <span class="current">{{ locale === 'en' ? 'Pay' : '支付' }}</span>
      </nav>

      
      <div v-if="showSuccess" class="done">
        <div class="done__mark">
          <el-icon :size="34"><Select /></el-icon>
        </div>
        <h1>{{ locale === 'en' ? 'Payment successful' : '支付成功' }}</h1>
        <p class="done__sub">{{ locale === 'en' ? 'File ready to download, order no. ' : '文件已可下载，订单号 ' }}<b class="pt-mono">{{ orderNo }}</b></p>
        <div class="done__actions">
          <router-link class="pt-btn pt-btn--primary" to="/downloads">{{ locale === 'en' ? 'Download patterns' : '去下载图案' }}</router-link>
          <router-link class="pt-btn pt-btn--ghost" to="/patterns">{{ locale === 'en' ? 'Keep browsing' : '继续挑花型' }}</router-link>
        </div>
        <p class="done__tip">{{ locale === 'en' ? 'The BMP original is ready — please save it locally.' : 'BMP 原件已可下载，请及时保存到本地。' }}</p>
      </div>

      
      <template v-else>
        <div class="pay__head">
          <h1>{{ locale === 'en' ? 'Pay your order' : '支付订单' }}</h1>
          <p>{{ locale === 'en' ? 'Digital files open for download right after payment.' : '数字文件商品，付款成功后立即开放下载。' }}</p>
        </div>

        <div class="pay__grid">
          
          <div class="pay__main">
            <section class="amount">
              <div class="amount__label">{{ locale === 'en' ? 'Amount due' : '应付金额' }}</div>
              <div class="amount__value">
                <i>¥</i>{{ payAmount }}
              </div>
              <div class="amount__timer" :class="{ over: countdown <= 0 }">
                <el-icon :size="13"><Clock /></el-icon>
                <span v-if="countdown > 0">{{ locale === 'en' ? 'Complete payment within ' : '请在 ' }}{{ formatCountdown }}{{ locale === 'en' ? '' : ' 内完成支付' }}</span>
                <span v-else>{{ locale === 'en' ? 'Payment timed out, please order again' : '支付已超时，请重新下单' }}</span>
              </div>
            </section>

            <section class="block">
              <div class="block__title">
                {{ locale === 'en' ? 'Payment method' : '支付方式' }}
                <span class="block__secure"><el-icon :size="12"><Lock /></el-icon> {{ locale === 'en' ? 'Secured' : '安全加密' }}</span>
              </div>
              <div class="methods">
                <button
                  v-for="m in methods"
                  :key="m.value"
                  class="method"
                  :class="{ on: payMethod === m.value }"
                  @click="payMethod = m.value"
                >
                  <span class="method__ic" :class="'ic-' + m.value">
                    <el-icon :size="20"><component :is="m.icon" /></el-icon>
                  </span>
                  <span class="method__body">
                    <b>{{ m.label }}</b>
                    <em>{{ m.desc }}</em>
                  </span>
                  <span class="method__dot"></span>
                </button>
              </div>
            </section>

            <button
              class="pt-btn pt-btn--primary pay__btn"
              :disabled="paying || countdown <= 0 || !orderId"
              @click="handlePay"
            >
              {{ paying ? (locale === 'en' ? 'Processing…' : '支付处理中…') : countdown <= 0 ? (locale === 'en' ? 'Payment timed out' : '支付已超时') : (locale === 'en' ? 'Pay ¥' : '确认支付 ¥') + payAmount }}
            </button>
            <p class="pay__legal">{{ locale === 'en' ? 'By paying you agree to the User Agreement. Digital content is non-refundable once delivered.' : '点击支付即表示同意《用户协议》。数字内容交付后不支持退换。' }}</p>
          </div>

          
          <aside class="pay__side">
            <div class="side-card">
              <div class="side-card__title">{{ locale === 'en' ? 'Order info' : '订单信息' }}</div>
              <div class="side-row"><span>{{ locale === 'en' ? 'Order no.' : '订单号' }}</span><b class="pt-mono">{{ orderNo }}</b></div>
              <div class="side-row"><span>{{ locale === 'en' ? 'Placed at' : '下单时间' }}</span><b>{{ orderTime || '—' }}</b></div>
              <div class="side-row"><span>{{ locale === 'en' ? 'Patterns' : '图案数量' }}</span><b>{{ itemCount }} {{ locale === 'en' ? 'items' : '款' }}</b></div>
              <div class="side-row"><span>{{ locale === 'en' ? 'Delivery method' : '交付方式' }}</span><b>{{ locale === 'en' ? 'Download link' : '下载链接' }}</b></div>
              <div class="side-row total"><span>{{ locale === 'en' ? 'Paid' : '实付' }}</span><b class="pt-price"><i>¥</i>{{ payAmount }}</b></div>
            </div>

            <div class="side-card" v-if="orderItems.length">
              <div class="side-card__title">{{ locale === 'en' ? 'Pattern list' : '图案清单' }}</div>
              <div class="side-item" v-for="it in orderItems" :key="it.id || it.product_id">
                <img :src="imgOf(it)" :alt="nameOf(it)" @error="onImgErr" />
                <div class="side-item__body">
                  <b>{{ nameOf(it) }}</b>
                  <em>{{ locale === 'en' ? 'BMP original' : 'BMP 原文件' }}</em>
                </div>
              </div>
            </div>
          </aside>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Clock, Lock, Select, Wallet, CreditCard } from '@element-plus/icons-vue'
import { payOrder, getPaymentStatus } from '@/api/payment'
import { getOrderDetail, getOrderList } from '@/api/order'
import request from '@/utils/request'
import { thumbUrl } from '@/utils/pattern'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const route = useRoute()
const orderNo = ref(route.params.orderNo || '')
const orderId = ref(null)
const payAmount = ref('0.00')
const itemCount = ref(0)
const orderTime = ref('')
const orderItems = ref([])
const payMethod = ref('alipay')
const paying = ref(false)
const showSuccess = ref(false)
const countdown = ref(1800)
let timer = null

const methods = [
  { value: 'alipay', label: locale.value === 'en' ? 'Alipay' : '支付宝', desc: locale.value === 'en' ? 'Recommended — scan or log in to pay' : '推荐，扫码或登录支付', icon: Wallet, pay_type: 2 },
  { value: 'balance', label: locale.value === 'en' ? 'Balance' : '余额支付', desc: locale.value === 'en' ? 'Deducted from your balance' : '账户余额直接抵扣', icon: CreditCard, pay_type: 3 },
]

const formatCountdown = computed(() => {
  const m = Math.floor(countdown.value / 60)
  const s = countdown.value % 60
  return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
})

const getPayType = (m) => methods.find((x) => x.value === m)?.pay_type || 2
const imgOf = (it) => {
  const src = (it && (it.main_image || it.image || it.product_image)) || ''
  return src ? thumbUrl(src) : '/placeholder.svg'
}
const nameOf = (it) => (it && (it.product_name || it.name)) || (locale.value === 'en' ? 'Knit pattern' : '针织图案')
const onImgErr = (e) => { e.target.src = '/placeholder.svg' }

const applyOrder = (order) => {
  orderId.value = order.id
  payAmount.value = order.pay_amount || order.total_amount || '0.00'
  itemCount.value = order.items?.length || order.item_count || 0
  orderItems.value = order.items || []
  orderTime.value = order.created_at || ''
}

const fetchOrderInfo = async () => {
  // 1) 已登录 / 有 guest token：直接查
  try {
    const res = await getOrderDetail(orderNo.value)
    const order = res.data || res
    if (order && order.id) { applyOrder(order); return }
  } catch (e) {  }

  // 2) 凭账号（手机号/邮箱）+ 订单号查
  const acct = sessionStorage.getItem('guest_account') || sessionStorage.getItem('guest_mobile')
    || localStorage.getItem('guest_account') || localStorage.getItem('guest_mobile')
  if (acct) {
    try {
      const res = await request({
        url: `/guest/orders/${orderNo.value}`,
        method: 'get',
        params: { account: acct },
      })
      const order = res.data || res
      if (order && (order.id || order.order_no)) { applyOrder(order); return }
    } catch (e) {  }
  }

  // 3) 兜底：从订单列表里找
  try {
    const res = await getOrderList({ page: 1, limit: 50 })
    const list = res.data?.list || res.data || []
    const found = list.find((o) => o.order_no === orderNo.value)
    if (found) applyOrder(found)
  } catch (e) { /* ignore */ }
}

const startPaymentPolling = () => {
  let pollCount = 0
  const pollTimer = setInterval(async () => {
    pollCount++
    if (pollCount > 30) {
      clearInterval(pollTimer)
      paying.value = false
      ElMessage.warning(locale.value === 'en' ? 'Confirming payment — check the download page shortly' : '支付结果确认中，请稍后到下载页查看')
      return
    }
    try {
      const res = await getPaymentStatus(orderId.value)
      if (res.data?.status === 1 || res.data?.status === 'paid') {
        clearInterval(pollTimer)
        paying.value = false
        showSuccess.value = true
        if (timer) clearInterval(timer)
      }
    } catch (e) { /* ignore */ }
  }, 2000)
}

const handlePay = async () => {
  if (!orderId.value) {
    ElMessage.error(locale.value === 'en' ? 'Order still loading, please retry' : '订单信息加载中，请稍后重试')
    return
  }
  if (countdown.value <= 0) {
    ElMessage.warning(locale.value === 'en' ? 'Payment timed out, please order again' : '支付已超时，请重新下单')
    return
  }
  paying.value = true
  try {
    const res = await payOrder({ order_id: orderId.value, pay_type: getPayType(payMethod.value) })
    const payResult = res.data || res

    if (payMethod.value === 'balance') {
      paying.value = false
      showSuccess.value = true
      if (timer) clearInterval(timer)
      return
    }

    const params = payResult?.pay_params
    // 支付宝网关推荐表单 POST 提交，GET 跳转易被反钓鱼风控拦截（FISHING_RISK）
    if (params?.gateway && params?.post_params) {
      ElMessage.success(locale.value === 'en' ? 'Redirecting to Alipay…' : '正在跳转支付宝…')
      const form = document.createElement('form')
      form.method = 'POST'
      form.action = params.gateway
      form.style.display = 'none'
      Object.keys(params.post_params).forEach((k) => {
        const input = document.createElement('input')
        input.type = 'hidden'
        input.name = k
        input.value = params.post_params[k]
        form.appendChild(input)
      })
      document.body.appendChild(form)
      setTimeout(() => form.submit(), 300)
      return
    }

    const payUrl = params?.pay_url || payResult?.pay_url
    if (payUrl) {
      ElMessage.success(locale.value === 'en' ? 'Redirecting to Alipay…' : '正在跳转支付宝…')
      setTimeout(() => { window.location.href = payUrl }, 600)
      return
    }
    if (payResult?.sandbox || payResult?.message?.includes('成功')) {
      paying.value = false
      showSuccess.value = true
      if (timer) clearInterval(timer)
      return
    }
    ElMessage.warning(locale.value === 'en' ? 'Failed to get the payment link, please retry' : '支付链接获取失败，请稍后重试')
    paying.value = false
  } catch (e) {
    paying.value = false
    ElMessage.error(e.response?.data?.message || e.message || (locale.value === 'en' ? 'Payment failed' : '支付失败'))
  }
}

onMounted(() => {
  fetchOrderInfo()
  timer = setInterval(() => { if (countdown.value > 0) countdown.value-- }, 1000)
})

onUnmounted(() => {
  if (timer) clearInterval(timer)
})
</script>

<style scoped>
.pay { padding-bottom: 60px; }
.pay__crumb {
  display: flex; align-items: center; gap: 8px;
  padding: 18px 0 0; font-size: 12.5px; color: var(--pt-muted, #9a978f);
}
.pay__crumb a { color: var(--pt-sub, #5c6068); text-decoration: none; }
.pay__crumb .current { color: var(--pt-text, #1a1d24); }

.pay__head { padding: 18px 0 20px; }
.pay__head h1 { margin: 0 0 6px; font-size: 24px; font-weight: 800; letter-spacing: -.02em; }
.pay__head p { margin: 0; font-size: 13px; color: var(--pt-sub, #5c6068); }

.pay__grid {
  display: grid; grid-template-columns: minmax(0, 1fr) 320px;
  gap: 24px; align-items: start;
}


.amount {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px);
  padding: 26px 28px; margin-bottom: 14px;
}
.amount__label { font-size: 12.5px; color: var(--pt-sub, #5c6068); }
.amount__value {
  display: flex; align-items: baseline; gap: 4px;
  margin: 8px 0 10px;
  font-size: 46px; font-weight: 800; letter-spacing: -.03em;
  color: var(--pt-ink, #101319); line-height: 1;
  font-variant-numeric: tabular-nums;
}
.amount__value i { font-style: normal; font-size: 22px; font-weight: 600; }
.amount__timer {
  display: inline-flex; align-items: center; gap: 5px;
  font-size: 12px; color: var(--pt-muted, #9a978f);
}
.amount__timer.over { color: var(--pt-price, #e0463a); }


.block {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 18px 20px; margin-bottom: 14px;
}
.block__title {
  display: flex; align-items: center;
  font-size: 13.5px; font-weight: 700; margin-bottom: 14px;
}
.block__secure {
  margin-left: auto; display: inline-flex; align-items: center; gap: 4px;
  font-size: 11px; font-weight: 400; color: var(--pt-muted, #9a978f);
}
.methods { display: flex; flex-direction: column; gap: 9px; }
.method {
  display: flex; align-items: center; gap: 12px;
  padding: 13px 15px; border-radius: 10px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  cursor: pointer; text-align: left; transition: .15s;
}
.method:hover { border-color: var(--pt-line-strong, #d5d1c7); }
.method.on { border-color: var(--pt-ink, #101319); background: #fcfcfb; }
.method__ic {
  width: 34px; height: 34px; border-radius: 9px;
  display: grid; place-items: center; flex-shrink: 0;
}
.ic-alipay { background: #e8f1ff; color: #1677ff; }
.ic-balance { background: #fdf2e2; color: #cf8b1e; }
.method__body { display: flex; flex-direction: column; gap: 2px; flex: 1; }
.method__body b { font-size: 13.5px; font-weight: 600; color: var(--pt-text, #1a1d24); }
.method__body em { font-style: normal; font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.method__dot {
  width: 15px; height: 15px; border-radius: 50%;
  border: 1px solid var(--pt-line-strong, #d5d1c7); flex-shrink: 0;
}
.method.on .method__dot {
  border: 4px solid var(--pt-accent, #0f9d75); background: #fff;
}

.pay__btn { width: 100%; height: 50px; font-size: 16px; font-weight: 700; }
.pay__legal {
  margin: 10px 0 0; font-size: 11px; color: var(--pt-muted, #9a978f); text-align: center;
}


.pay__side { position: sticky; top: 84px; display: flex; flex-direction: column; gap: 14px; }
.side-card {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 16px 18px;
}
.side-card__title { font-size: 12.5px; font-weight: 700; margin-bottom: 10px; }
.side-row {
  display: flex; justify-content: space-between; align-items: center; gap: 12px;
  padding: 6px 0; font-size: 12.5px; color: var(--pt-sub, #5c6068);
}
.side-row b {
  color: var(--pt-text, #1a1d24); font-weight: 600;
  max-width: 62%; text-align: right; word-break: break-all;
}
.side-row.total {
  margin-top: 8px; padding-top: 12px;
  border-top: 1px solid var(--pt-line, #e8e5dd);
}
.side-row.total .pt-price { font-size: 20px; }

.side-item { display: flex; gap: 10px; padding: 9px 0; border-top: 1px solid var(--pt-line, #e8e5dd); }
.side-item:first-of-type { border-top: 0; }
.side-item img {
  width: 44px; height: 44px; border-radius: 8px; object-fit: cover;
  image-rendering: pixelated; background: var(--pt-paper, #f7f6f2); flex-shrink: 0;
}
.side-item__body { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.side-item__body b {
  font-size: 12.5px; font-weight: 600; color: var(--pt-text, #1a1d24);
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.side-item__body em { font-style: normal; font-size: 11px; color: var(--pt-muted, #9a978f); }


.done {
  max-width: 520px; margin: 60px auto 0; text-align: center;
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-lg, 18px); padding: 44px 32px;
}
.done__mark {
  width: 66px; height: 66px; margin: 0 auto 18px; border-radius: 50%;
  display: grid; place-items: center;
  background: var(--pt-accent-soft, #e6f6f0); color: var(--pt-accent-dark, #0b7a5b);
}
.done h1 { margin: 0 0 8px; font-size: 24px; font-weight: 800; }
.done__sub { margin: 0 0 24px; font-size: 13px; color: var(--pt-sub, #5c6068); }
.done__sub b { color: var(--pt-text, #1a1d24); }
.done__actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
.done__actions .pt-btn { min-width: 140px; }
.done__tip { margin: 20px 0 0; font-size: 11.5px; color: var(--pt-muted, #9a978f); }

@media (max-width: 900px) {
  .pay__grid { grid-template-columns: 1fr; gap: 14px; }
  .pay__side { position: static; order: -1; }
  .amount { padding: 20px; }
  .amount__value { font-size: 38px; }
  .pay__head h1 { font-size: 20px; }
  .block { padding: 15px; }
}
</style>
