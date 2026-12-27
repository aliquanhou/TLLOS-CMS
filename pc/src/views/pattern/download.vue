<template>
  <div class="dl">
    <div class="pt-container">
      <nav class="dl__crumb">
        <router-link to="/patterns">{{ locale === 'en' ? 'Pattern Library' : '花型库' }}</router-link>
        <span>/</span>
        <span class="current">{{ locale === 'en' ? 'Order download' : '订单下载' }}</span>
      </nav>

      <div class="dl__head">
        <h1>{{ mode === 'mine' ? (locale === 'en' ? 'My patterns' : '我的图案') : (locale === 'en' ? 'Download by order no.' : '凭订单号下载') }}</h1>
        <p v-if="mode === 'mine'">{{ locale === 'en' ? 'These are the patterns you paid for. The downloaded file is your delivery proof — please save it to your computer or cloud drive. We keep the purchase record but do not guarantee repeat downloads.' : '下面是你已付款的图案。下载到的文件就是发货凭证，请保存到自己的电脑或网盘；本站保留购买账单，但不承诺重复下载。' }}</p>
        <p v-else>{{ locale === 'en' ? 'No account needed. Enter the phone number and order no. used at checkout to download your BMP originals.' : '不用注册。填下单时的手机号和订单号，即可下载已购买的 BMP 原文件作为发货凭证。' }}</p>
      </div>

      
      <template v-if="mode === 'mine'">
        <div class="mine-tools">
          <span class="mine-tools__count">{{ $t('product.total') }} <b>{{ totalItems }}</b>{{ locale === 'en' ? ' patterns' : ' 款图案' }}</span>
          <button class="mine-tools__switch" @click="mode = 'form'">{{ locale === 'en' ? 'Look up another order by no. →' : '凭订单号查其他订单 →' }}</button>
        </div>

        <div class="mine-list">
          <div class="mine-order" v-for="o in myOrders" :key="o.id || o.order_no">
            <div class="mine-order__head">
              <div>
                <span class="pt-mono mine-order__no">{{ o.order_no }}</span>
                <span class="mine-order__time">{{ (o.created_at || '').slice(0, 10) }}</span>
              </div>
              <span class="mine-order__badge">{{ locale === 'en' ? 'Paid' : '已付款' }}</span>
            </div>
            <div class="mine-item" v-for="it in (o.items || [])" :key="it.id || it.product_id">
              <div class="mine-item__thumb">
                <img :src="imgOf(it)" :alt="nameOf(it)" loading="lazy" @error="onImgErr" />
              </div>
              <div class="mine-item__info">
                <router-link class="mine-item__name" :to="`/pattern/${it.product_id}`">{{ nameOf(it) }}</router-link>
                <span class="mine-item__spec pt-mono">{{ locale === 'en' ? 'BMP original · delivery proof' : 'BMP 原文件 · 发货凭证' }}</span>
              </div>
              <button
                class="pt-btn pt-btn--primary pt-btn--sm"
                :disabled="busy === (o.order_no + '-' + it.product_id)"
                @click="downloadMine(o, it)"
              >
                {{ busy === (o.order_no + '-' + it.product_id) ? (locale === 'en' ? 'Downloading' : '下载中') : (locale === 'en' ? 'Download' : '下载') }}
              </button>
            </div>
          </div>
        </div>
      </template>

      
      <template v-else>
        <div class="form">
          <div class="field">
            <label>{{ $t('profile.orderNo') }}</label>
            <input v-model="orderNo" placeholder="例如 TLL202612211821248791" spellcheck="false" />
          </div>
          <div class="field">
            <label>{{ locale === 'en' ? 'Order account' : '下单账号' }}</label>
            <input
              v-model="account"
              type="text"
              maxlength="64"
              :placeholder="locale === 'en' ? 'Email or phone' : '手机号或邮箱'"
              spellcheck="false"
            />
          </div>
          <button class="pt-btn pt-btn--ink form__btn" :disabled="loading" @click="query">
            {{ loading ? (locale === 'en' ? 'Searching…' : '查询中…') : (locale === 'en' ? 'Find my order' : '查询我的订单') }}
          </button>
          <p class="form__hint">
            {{ locale === 'en' ? 'Your order no. is shown on the payment success page, or in the paid Alipay bill.' : '订单号在支付成功页可见；也可在付款成功的支付宝账单里找到。' }}<br />
            {{ locale === 'en' ? 'Forgot the order no.? Log in with the account used at checkout (email or phone) and open "My patterns" to see every purchase.' : '忘记订单号？用下单时的账号（手机号或邮箱）登录后，可在「我的图案」里看到全部已购图案。' }}
          </p>
        </div>

        
        <div v-if="order" class="res">
          <div class="res__head">
            <div>
              <div class="res__no pt-mono">{{ order.order_no }}</div>
              <div class="res__meta">
                {{ locale === 'en' ? 'Placed ' : '下单 ' }}{{ (order.created_at || '').slice(0, 10) }}
                <span class="res__badge" :class="paid ? 'ok' : 'wait'">{{ paid ? (locale === 'en' ? 'Paid' : '已付款') : (locale === 'en' ? 'Unpaid' : '待支付') }}</span>
              </div>
            </div>
            <div class="res__amount"><i>¥</i>{{ order.pay_amount }}</div>
          </div>

          <div class="res__items">
            <div class="res__item" v-for="it in (order.items || [])" :key="it.product_id">
              <div class="res__thumb">
                <img :src="imgOf(it)" :alt="nameOf(it)" loading="lazy" @error="onImgErr" />
              </div>
              <div class="res__info">
                <b>{{ nameOf(it) }}</b>
                <span class="pt-mono">{{ locale === 'en' ? 'BMP original' : 'BMP 原文件' }}</span>
              </div>
              <button
                v-if="it.downloadable || paid"
                class="pt-btn pt-btn--primary pt-btn--sm"
                :disabled="busy === it.product_id"
                @click="downloadGuest(it)"
              >
                {{ busy === it.product_id ? (locale === 'en' ? 'Downloading' : '下载中') : (locale === 'en' ? 'Download BMP' : '下载 BMP') }}
              </button>
              <span v-else class="res__lock">{{ locale === 'en' ? 'Unpaid' : '未支付' }}</span>
            </div>
          </div>

          <div v-if="!paid" class="res__paytip">
            {{ locale === 'en' ? 'This order is not paid yet —' : '该订单还未付款 ——' }}
            <router-link :to="`/pay/${order.order_no}`">{{ locale === 'en' ? 'Pay now' : '去支付' }}</router-link>
            {{ locale === 'en' ? 'The BMP original unlocks after payment.' : '付款后即可下载 BMP 原件。' }}
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import request from '@/utils/request'
import { getOrderList } from '@/api/order'
import { imageUrl, thumbUrl } from '@/utils/pattern'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const route = useRoute()
const orderNo = ref(route.query.order_no || '')
const account = ref(route.query.account || route.query.mobile || sessionStorage.getItem('guest_account') || sessionStorage.getItem('guest_mobile') || '')
const accountOk = computed(() => {
  const v = (account.value || '').trim()
  return /^1[3-9]\d{9}$/.test(v) || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)
})
const loading = ref(false)
const busy = ref(null)
const order = ref(null)
const myOrders = ref([])
const mode = ref('form')

const paid = computed(() => order.value && Number(order.value.status) !== 0)
const totalItems = computed(() =>
  myOrders.value.reduce((s, o) => s + (o.items?.length || 0), 0)
)

const imgOf = (it) => {
  const src = it.main_image || it.image || it.product_image
    || (Array.isArray(it.images) ? it.images[0] : '') || it.cover_image || ''
  return src ? thumbUrl(src) : '/placeholder.svg'
}
const nameOf = (it) => it.product_name || it.name || (locale.value === 'en' ? 'Knit pattern' : '针织图案')
const onImgErr = (e) => { e.target.src = '/placeholder.svg' }


const loadMine = async () => {
  if (!localStorage.getItem('tllos_pc_token')) return
  try {
    const res = await getOrderList({ page: 1, limit: 50 })
    const list = res.data?.list || res.data || []
    const paidList = list.filter((o) => [1, 2, 3].includes(Number(o.status)) && Number(o.refund_status || 0) !== 2 && (o.items || []).length)
    if (paidList.length) {
      myOrders.value = paidList
      mode.value = 'mine'
    }
  } catch (e) {  }
}

const query = async () => {
  if (!orderNo.value.trim()) { ElMessage.warning(locale.value === 'en' ? 'Enter your order no.' : '请填写订单号'); return }
  if (!accountOk.value) { ElMessage.warning(locale.value === 'en' ? 'Enter the email or phone used for the order' : '请填写下单时的手机号或邮箱'); return }
  loading.value = true
  order.value = null
  try {
    const res = await request({
      url: `/guest/orders/${encodeURIComponent(orderNo.value.trim())}`,
      method: 'get',
      params: { account: account.value.trim() },
    })
    order.value = res.data
    sessionStorage.setItem('guest_account', account.value.trim())
  } catch (e) {
    const status = e?.response?.status
    if (status === 403) ElMessage.error(locale.value === 'en' ? 'Account does not match this order — check the email or phone used' : '账号与订单不匹配，请核对下单用的手机号或邮箱')
    else if (status === 404) ElMessage.error(locale.value === 'en' ? 'Order not found' : '没有找到该订单号')
    else ElMessage.error(locale.value === 'en' ? 'Search failed, please retry' : '查询失败，请稍后重试')
  } finally {
    loading.value = false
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
  ElMessage.success((locale.value === 'en' ? 'Download started: ' : '已开始下载 ') + filename)
}

const downloadGuest = async (it) => {
  busy.value = it.product_id
  try {
    const res = await request({
      url: `/guest/patterns/${it.product_id}/download`,
      method: 'get',
      params: { order_no: order.value.order_no, account: account.value.trim() },
      responseType: 'blob',
    })
    saveBlob(res.data, res.headers, `${it.product_id}.bmp`)
  } catch (e) {
    ElMessage.error(locale.value === 'en' ? 'Download failed — make sure the order is paid' : '下载失败：请确认该订单已付款')
  } finally {
    busy.value = null
  }
}

const downloadMine = async (o, it) => {
  const key = o.order_no + '-' + it.product_id
  busy.value = key
  try {
    const res = await request({
      url: `/patterns/${it.product_id}/download`,
      method: 'get',
      params: { order_no: o.order_no },
      responseType: 'blob',
    })
    saveBlob(res.data, res.headers, `${it.product_id}.bmp`)
  } catch (e) {
    ElMessage.error(locale.value === 'en' ? 'Download failed — make sure the order is paid' : '下载失败：请确认该订单已付款')
  } finally {
    busy.value = null
  }
}

onMounted(async () => {
  if (orderNo.value && accountOk.value) {
    await query()
    return
  }
  await loadMine()
})
</script>

<style scoped>
.dl { padding-bottom: 60px; }
.dl__crumb {
  display: flex; align-items: center; gap: 8px;
  padding: 18px 0 0; font-size: 12.5px; color: var(--pt-muted, #9a978f);
}
.dl__crumb a { color: var(--pt-sub, #5c6068); text-decoration: none; }
.dl__crumb .current { color: var(--pt-text, #1a1d24); }

.dl__head { padding: 22px 0 20px; }
.dl__head h1 { margin: 0 0 8px; font-size: 25px; font-weight: 800; letter-spacing: -.02em; }
.dl__head p { margin: 0; font-size: 13px; line-height: 1.7; color: var(--pt-sub, #5c6068); max-width: 640px; }


.form {
  max-width: 460px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 22px;
}
.field { margin-bottom: 16px; }
.field label {
  display: block; font-size: 12.5px; font-weight: 600;
  color: var(--pt-text, #1a1d24); margin-bottom: 8px;
}
.field input {
  width: 100%; height: 46px; box-sizing: border-box;
  padding: 0 14px; border-radius: 10px;
  border: 1px solid var(--pt-line-strong, #d5d1c7);
  background: var(--pt-paper, #f7f6f2);
  font-size: 14px; color: var(--pt-text, #1a1d24); outline: 0;
  transition: .15s;
}
.field input:focus { border-color: var(--pt-accent, #0f9d75); background: #fff; }
.form__btn { width: 100%; height: 48px; }
.form__hint { margin: 14px 0 0; font-size: 11.5px; line-height: 1.9; color: var(--pt-muted, #9a978f); }


.res {
  margin-top: 20px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); overflow: hidden;
}
.res__head {
  display: flex; align-items: flex-start; justify-content: space-between; gap: 16px;
  padding: 18px 20px; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.res__no { font-size: 13.5px; font-weight: 700; color: var(--pt-text, #1a1d24); }
.res__meta {
  margin-top: 8px; font-size: 12px; color: var(--pt-muted, #9a978f);
  display: flex; align-items: center; gap: 8px;
}
.res__badge { padding: 2px 9px; border-radius: 999px; font-size: 11px; }
.res__badge.ok { background: var(--pt-accent-soft, #e6f6f0); color: var(--pt-accent-dark, #0b7a5b); }
.res__badge.wait { background: #fff2e8; color: #d4380d; }
.res__amount {
  font-size: 24px; font-weight: 800; color: var(--pt-text, #1a1d24);
  display: flex; align-items: baseline; gap: 2px;
}
.res__amount i { font-style: normal; font-size: 13px; }

.res__items { padding: 4px 20px; }
.res__item {
  display: flex; align-items: center; gap: 14px;
  padding: 14px 0; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.res__item:last-child { border-bottom: 0; }
.res__thumb {
  width: 60px; height: 60px; border-radius: 9px; overflow: hidden;
  background: var(--pt-paper, #f7f6f2); flex-shrink: 0;
}
.res__thumb img { width: 100%; height: 100%; object-fit: cover; image-rendering: pixelated; }
.res__info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.res__info b { font-size: 13.5px; font-weight: 600; color: var(--pt-text, #1a1d24); }
.res__info span { font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.res__lock { font-size: 12px; color: var(--pt-muted, #9a978f); }
.res__paytip {
  padding: 12px 20px 18px; font-size: 12px; color: var(--pt-price, #e0463a);
}
.res__paytip a { color: var(--pt-price, #e0463a); font-weight: 600; }


.mine-tools {
  display: flex; align-items: center; justify-content: space-between;
  gap: 12px; margin-bottom: 14px; font-size: 12.5px; color: var(--pt-sub, #5c6068);
}
.mine-tools__count b { color: var(--pt-text, #1a1d24); font-weight: 700; }
.mine-tools__switch {
  border: 0; background: none; cursor: pointer;
  font-size: 12.5px; color: var(--pt-accent-dark, #0b7a5b); padding: 0;
}
.mine-tools__switch:hover { text-decoration: underline; }

.mine-list { display: flex; flex-direction: column; gap: 14px; }
.mine-order {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); overflow: hidden;
}
.mine-order__head {
  display: flex; align-items: center; justify-content: space-between;
  padding: 12px 18px; background: var(--pt-paper, #f7f6f2);
  border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.mine-order__no { font-size: 12.5px; font-weight: 600; color: var(--pt-text, #1a1d24); }
.mine-order__time { margin-left: 10px; font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.mine-order__badge {
  font-size: 11px; padding: 2px 9px; border-radius: 999px;
  background: var(--pt-accent-soft, #e6f6f0); color: var(--pt-accent-dark, #0b7a5b);
}

.mine-item {
  display: flex; align-items: center; gap: 14px;
  padding: 12px 18px; border-bottom: 1px solid var(--pt-line, #e8e5dd);
}
.mine-item:last-child { border-bottom: 0; }
.mine-item__thumb {
  width: 56px; height: 56px; border-radius: 9px; overflow: hidden;
  background: var(--pt-paper, #f7f6f2); flex-shrink: 0;
}
.mine-item__thumb img { width: 100%; height: 100%; object-fit: cover; image-rendering: pixelated; }
.mine-item__info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.mine-item__name {
  font-size: 13.5px; font-weight: 600; color: var(--pt-text, #1a1d24);
  text-decoration: none;
}
.mine-item__name:hover { color: var(--pt-accent-dark, #0b7a5b); }
.mine-item__spec { font-size: 11.5px; color: var(--pt-muted, #9a978f); }

@media (max-width: 768px) {
  .dl__head { padding: 16px 0 14px; }
  .dl__head h1 { font-size: 21px; }
  .dl__head p { font-size: 12px; }
  .form { padding: 16px; max-width: none; }
  .res__head { padding: 14px 16px; }
  .res__items { padding: 2px 16px; }
  .res__amount { font-size: 20px; }
  .res__thumb, .mine-item__thumb { width: 52px; height: 52px; }
  .mine-item { padding: 10px 14px; }
  .mine-order__head { padding: 10px 14px; }
}
</style>
