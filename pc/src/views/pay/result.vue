<template>
  <div class="rs">
    <div class="pt-container rs__wrap">
      
      <div v-if="status === 'success'" class="rs__card is-ok">
        <div class="rs__icon"><el-icon :size="30"><Select /></el-icon></div>
        <h1>{{ locale === 'en' ? 'Payment successful' : '支付成功' }}</h1>
        <p class="rs__sub">{{ locale === 'en' ? 'The BMP original is ready — please save it locally.' : 'BMP 原件已可下载，请及时保存到本地。' }}</p>

        <div class="rs__meta" v-if="orderNo">
          <div class="rs__row"><span>{{ locale === 'en' ? 'Order no.' : '订单号' }}</span><b class="pt-mono">{{ orderNo }}</b></div>
          <div class="rs__row" v-if="payAmount !== '0.00'"><span>{{ locale === 'en' ? 'Amount paid' : '支付金额' }}</span><b class="pt-price"><i>¥</i>{{ payAmount }}</b></div>
          <div class="rs__row" v-if="payTime"><span>{{ locale === 'en' ? 'Paid at' : '支付时间' }}</span><b>{{ payTime }}</b></div>
        </div>

        
        <div class="rs__acct">
          <div class="rs__acct-t"><el-icon :size="13"><User /></el-icon> {{ locale === 'en' ? 'Account created' : '账号已开通' }}</div>
          <p>
            {{ locale === 'en' ? 'Log in with ' : '用下单时填的 ' }}<b>{{ maskedAccount || (locale === 'en' ? 'email or phone' : '手机号或邮箱') }}</b>{{ locale === 'en' ? ' and the password you set.' : ' 加上你自己设置的密码即可登录，' }}
            {{ locale === 'en' ? 'Your orders and purchased patterns live in the account.' : '购买记录和已购图案都在账号里。' }}
          </p>
        </div>

        <div class="rs__acts">
          <router-link class="pt-btn pt-btn--primary" to="/downloads">{{ locale === 'en' ? 'Download patterns' : '去下载图案' }}</router-link>
          <router-link class="pt-btn pt-btn--ghost" to="/patterns">{{ locale === 'en' ? 'Keep browsing' : '继续挑花型' }}</router-link>
        </div>
      </div>

      
      <div v-else-if="status === 'error'" class="rs__card is-fail">
        <div class="rs__icon"><el-icon :size="30"><Close /></el-icon></div>
        <h1>{{ locale === 'en' ? 'Payment not completed' : '支付未完成' }}</h1>
        <p class="rs__sub">{{ locale === 'en' ? 'The payment did not go through. If you were charged, the amount is usually refunded within 1-2 minutes — please check again later.' : '款项没有支付成功。如果已经扣款，通常会在 1–2 分钟内退回，请稍后再查。' }}</p>

        <div class="rs__meta" v-if="orderNo">
          <div class="rs__row"><span>{{ locale === 'en' ? 'Order no.' : '订单号' }}</span><b class="pt-mono">{{ orderNo }}</b></div>
        </div>

        <div class="rs__acts">
          <button class="pt-btn pt-btn--primary" @click="retryPay">{{ locale === 'en' ? 'Pay again' : '重新支付' }}</button>
          <router-link class="pt-btn pt-btn--ghost" to="/orders">{{ locale === 'en' ? 'View orders' : '查看订单' }}</router-link>
        </div>
      </div>

      
      <div v-else class="rs__card is-pending">
        <div class="rs__icon"><el-icon :size="28" class="rotating"><Loading /></el-icon></div>
        <h1>{{ locale === 'en' ? 'Confirming payment' : '正在确认支付结果' }}</h1>
        <p class="rs__sub">{{ locale === 'en' ? 'The payment channel can lag by a few seconds. This page refreshes automatically — no action needed.' : '支付渠道返回有延迟，通常几秒内完成。这个页面会自动刷新状态，不用手动操作。' }}</p>

        <div class="rs__meta" v-if="orderNo">
          <div class="rs__row"><span>{{ locale === 'en' ? 'Order no.' : '订单号' }}</span><b class="pt-mono">{{ orderNo }}</b></div>
          <div class="rs__row" v-if="payAmount !== '0.00'"><span>{{ locale === 'en' ? 'Amount due' : '应付金额' }}</span><b class="pt-price"><i>¥</i>{{ payAmount }}</b></div>
        </div>

        <div class="rs__acts">
          <router-link class="pt-btn pt-btn--ghost" to="/downloads">{{ locale === 'en' ? 'Check the download page' : '先去下载页看看' }}</router-link>
        </div>
      </div>

      <p class="rs__tip">
        <el-icon :size="12"><Lock /></el-icon>
        {{ locale === 'en' ? 'Payment is secured by Alipay. We will never ask you to transfer money or share your payment password.' : '本次支付由支付宝提供安全保障，我们不会以任何理由要求你转账或提供支付密码。' }}
      </p>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Select, Close, Loading, Lock, User } from '@element-plus/icons-vue'
import { getPaymentStatus } from '@/api/payment'
import { getOrderDetail, getOrderList } from '@/api/order'
import request from '@/utils/request'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const route = useRoute()
const router = useRouter()

const orderNo = ref(route.params.orderNo || '')
const orderId = ref(null)
const status = ref(route.query.status || 'pending')
const payAmount = ref('0.00')
const payTime = ref('')
const account = ref('')

// 账号打码：手机号留头3尾4，邮箱留首字母与域名
const maskedAccount = computed(() => {
  const a = (account.value || '').trim()
  if (!a) return ''
  if (a.includes('@')) {
    const [name, domain] = a.split('@')
    const head = name.slice(0, 1)
    return `${head}${'*'.repeat(Math.max(1, name.length - 1))}@${domain}`
  }
  if (/^\d{7,}$/.test(a)) return `${a.slice(0, 3)}****${a.slice(-4)}`
  return a
})
let pollTimer = null
let pollCount = 0

const fetchOrderInfo = async () => {
  // 1) 登录 / guest token
  try {
    const res = await getOrderDetail(orderNo.value)
    const order = res.data || res
    if (order && order.id) {
      orderId.value = order.id
      payAmount.value = order.pay_amount || order.total_amount || '0.00'
      payTime.value = order.pay_time || ''
      if (Number(order.status) === 1) status.value = 'success'
      return
    }
  } catch (e) {  }

  // 2) 凭账号（手机号/邮箱）+ 订单号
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
      if (order && (order.id || order.order_no)) {
        orderId.value = order.id || null
        payAmount.value = order.pay_amount || order.total_amount || '0.00'
        payTime.value = order.pay_time || ''
        if (Number(order.status) === 1) status.value = 'success'
        return
      }
    } catch (e) {  }
  }

  // 3) 订单列表兜底
  try {
    const res = await getOrderList({ page: 1, limit: 50 })
    const list = res.data?.list || res.data || []
    const found = list.find((o) => o.order_no === orderNo.value)
    if (found) {
      orderId.value = found.id
      payAmount.value = found.pay_amount || found.total_amount || '0.00'
      payTime.value = found.pay_time || ''
      if (Number(found.status) === 1) status.value = 'success'
    }
  } catch (e) { /* ignore */ }
}

const startPolling = () => {
  if (status.value !== 'pending' || !orderId.value) return
  pollTimer = setInterval(async () => {
    pollCount++
    if (pollCount > 20) {
      clearInterval(pollTimer)
      return
    }
    try {
      const res = await getPaymentStatus(orderId.value)
      if (res.data?.status === 1 || res.data?.status === 'paid') {
        clearInterval(pollTimer)
        status.value = 'success'
        payTime.value = payTime.value || new Date().toLocaleString()
      }
    } catch (e) { /* ignore */ }
  }, 2500)
}

const retryPay = () => {
  router.push(orderId.value ? `/pay/${orderNo.value}` : '/orders')
}

onMounted(() => {
  account.value = sessionStorage.getItem('guest_account') || sessionStorage.getItem('guest_mobile')
    || localStorage.getItem('guest_account') || localStorage.getItem('guest_mobile') || ''
  fetchOrderInfo().then(() => {
    if (status.value === 'pending') startPolling()
  })
})

onUnmounted(() => {
  if (pollTimer) clearInterval(pollTimer)
})
</script>

<style scoped>
.rs { padding: 30px 0 60px; }
.rs__wrap { max-width: 560px; }

.rs__card {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-lg, 18px);
  padding: 36px 32px 30px; text-align: center;
}
.rs__icon {
  width: 62px; height: 62px; margin: 0 auto 18px; border-radius: 50%;
  display: grid; place-items: center;
}
.is-ok .rs__icon { background: var(--pt-accent-soft, #e6f6f0); color: var(--pt-accent-dark, #0b7a5b); }
.is-fail .rs__icon { background: #fdf1f0; color: var(--pt-price, #e0463a); }
.is-pending .rs__icon { background: var(--pt-paper, #f7f6f2); color: var(--pt-sub, #5c6068); }

.rs__card h1 { margin: 0 0 10px; font-size: 22px; font-weight: 800; letter-spacing: -.02em; }
.rs__sub {
  margin: 0 auto 22px; max-width: 380px;
  font-size: 12.5px; line-height: 1.85; color: var(--pt-sub, #5c6068);
}

.rs__meta {
  border-top: 1px solid var(--pt-line, #e8e5dd);
  padding-top: 14px; margin-bottom: 22px; text-align: left;
}
.rs__row {
  display: flex; justify-content: space-between; align-items: baseline; gap: 12px;
  padding: 6px 0; font-size: 12.5px; color: var(--pt-sub, #5c6068);
}
.rs__row b {
  color: var(--pt-text, #1a1d24); font-weight: 600;
  max-width: 68%; text-align: right; word-break: break-all;
}
.rs__row .pt-price { font-size: 18px; display: inline-flex; align-items: baseline; gap: 2px; }
.rs__row .pt-price i { font-style: normal; font-size: 12px; }

.rs__acts { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }

.rs__acct {
  text-align: left; background: var(--pt-paper, #f7f6f2);
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: 12px;
  padding: 12px 14px; margin-bottom: 20px;
}
.rs__acct-t {
  display: flex; align-items: center; gap: 5px;
  font-size: 12px; font-weight: 700; color: var(--pt-accent-dark, #0b7a5b); margin-bottom: 6px;
}
.rs__acct p { margin: 0; font-size: 12px; line-height: 1.8; color: var(--pt-sub, #5c6068); }
.rs__acct p b { color: var(--pt-text, #1a1d24); font-weight: 700; }
.rs__acts .pt-btn { min-width: 148px; }

.rs__tip {
  display: flex; align-items: center; justify-content: center; gap: 6px;
  margin: 18px 0 0; font-size: 11px; line-height: 1.7;
  color: var(--pt-muted, #9a978f); text-align: center;
}

.rotating { animation: spin 1s linear infinite; }
@keyframes spin { to { transform: rotate(360deg); } }

@media (max-width: 768px) {
  .rs { padding: 16px 0 40px; }
  .rs__card { padding: 26px 18px 24px; border-radius: 14px; }
  .rs__card h1 { font-size: 19px; }
  .rs__acts .pt-btn { width: 100%; }
}
</style>
