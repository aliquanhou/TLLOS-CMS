<template>
  <div class="co">
    <div class="pt-container">
      <nav class="co__crumb">
        <router-link to="/patterns">{{ locale === 'en' ? 'Pattern Library' : '花型库' }}</router-link>
        <span>/</span>
        <span class="current">{{ locale === 'en' ? 'Confirm order' : '确认订单' }}</span>
      </nav>

      <div class="co__head">
        <h1>{{ locale === 'en' ? 'Confirm order' : '确认订单' }}</h1>
        <p>{{ locale === 'en' ? 'Digital files — no shipping address needed. Set your account and password, pay, download instantly, and your membership opens with the order.' : '图案为数字文件，不需要收货地址 —— 填账号密码、付款、立刻下载，同时开通你的会员。' }}</p>
      </div>

      <div class="co__grid">
        
        <div class="co__main">
          
          <section class="card">
            <div class="card__title">
              {{ locale === 'en' ? 'Pattern files' : '图案文件' }}
              <span class="pt-mono">{{ items.length }} {{ locale === 'en' ? 'items' : '款' }}</span>
            </div>
            <div class="co__item" v-for="it in items" :key="it.product_id">
              <div class="co__thumb">
                <img :src="imgOf(it)" :alt="it.name" @error="onImgErr" />
              </div>
              <div class="co__item-body">
                <b>{{ it.name }}</b>
                <span class="pt-mono" v-if="it.specText">{{ it.specText }}</span>
                <span class="co__item-tag">{{ locale === 'en' ? 'BMP original · instant download after payment' : 'BMP 原文件 · 付款后立即下载' }}</span>
              </div>
              <div class="co__item-price">
                <span class="pt-price"><i>¥</i>{{ Number(it.price).toFixed(0) }}</span>
                <em>×{{ it.quantity || 1 }}</em>
              </div>
            </div>
          </section>

          
          <section class="card">
            <div class="card__title">
              {{ locale === 'en' ? 'Account & password' : '账号与登录密码' }}
              <span class="card__title-note">{{ locale === 'en' ? 'Your membership opens with the first order' : '首次下单即开通会员' }}</span>
            </div>
            <div class="co__mobile">
              <input
                v-model="account"
                type="text"
                maxlength="64"
                autocomplete="username"
                :placeholder="locale === 'en' ? 'Email or phone' : '手机号或邮箱'"
              />
              <span class="co__mobile-check" :class="{ ok: accountOk }">
                {{ accountOk ? (locale === 'en' ? 'Available' : '可用') : (locale === 'en' ? 'Phone / Email' : '手机号 / 邮箱') }}
              </span>
            </div>
            <div class="co__mobile co__mobile--pw">
              <input
                v-model="password"
                :type="showPwd ? 'text' : 'password'"
                maxlength="64"
                autocomplete="new-password"
                :placeholder="locale === 'en' ? 'Set a password (6-64 characters)' : '设置登录密码（6-64 位）'"
              />
              <button type="button" class="co__eye" @click="showPwd = !showPwd">
                {{ showPwd ? (locale === 'en' ? 'Hide' : '隐藏') : (locale === 'en' ? 'Show' : '显示') }}
              </button>
            </div>
            <ul class="co__rules">
              <li :class="{ ok: accountOk }">{{ locale === 'en' ? 'Email or phone for login and recovery' : '手机号或邮箱，用于登录和找回' }}</li>
              <li :class="{ ok: passwordOk }">{{ locale === 'en' ? 'Password 6-64 characters, set it yourself and keep it safe' : '密码 6-64 位，自己设定，请记牢' }}</li>
            </ul>
            <p class="co__hint">
              {{ locale === 'en' ? 'Log in with your account + password after payment to download the BMP original. Please save it yourself.' : '付款后凭账号 + 密码登录，即可下载 BMP 原件，请自行保存。' }}
              {{ locale === 'en' ? 'Registering with an email makes password recovery easier; a linked phone number can also log in.' : '建议用邮箱注册，忘记密码时好找回；绑了手机号也能用手机号登录。' }}
            </p>
          </section>

          
          <section class="card">
            <div class="card__title">{{ locale === 'en' ? 'Payment method' : '支付方式' }}</div>
            <div class="co__pays">
              <button
                v-for="m in payMethods"
                :key="m.value"
                class="co__pay"
                :class="{ on: paymentMethod === m.value }"
                @click="paymentMethod = m.value"
              >
                <el-icon :size="20"><component :is="m.icon" /></el-icon>
                <span>{{ m.label }}</span>
                <i class="co__pay-dot"></i>
              </button>
            </div>
          </section>
        </div>

        
        <aside class="co__side">
          <div class="sum">
            <div class="sum__row"><span>{{ locale === 'en' ? 'Subtotal' : '图案小计' }}</span><b class="pt-mono">¥{{ totalAmount.toFixed(2) }}</b></div>
            <div class="sum__row"><span>{{ locale === 'en' ? 'Delivery method' : '交付方式' }}</span><b>{{ locale === 'en' ? 'Download link' : '下载链接' }}</b></div>
            <div class="sum__row"><span>{{ locale === 'en' ? 'Delivery' : '交付' }}</span><b>{{ locale === 'en' ? 'Online download' : '在线下载' }}</b></div>
            <div class="sum__total">
              <span>{{ locale === 'en' ? 'Total due' : '应付' }}</span>
              <span class="pt-price"><i>¥</i>{{ totalAmount.toFixed(2) }}</span>
            </div>
            <button class="pt-btn pt-btn--primary sum__btn" :disabled="submitting" @click="submit">
              {{ submitting ? (locale === 'en' ? 'Submitting…' : '提交中…') : (locale === 'en' ? 'Pay now' : '立即支付') }}
            </button>
            <p class="sum__tip">{{ locale === 'en' ? 'By paying you agree to the User Agreement. Digital content is non-refundable once delivered.' : '点击支付即表示同意《用户协议》；数字内容交付后不支持退换。' }}</p>
          </div>

          <div class="side-note">
            <div><el-icon :size="13"><Download /></el-icon> {{ locale === 'en' ? 'Download right on the success page' : '付款成功页直接下载' }}</div>
            <div><el-icon :size="13"><RefreshRight /></el-icon> {{ locale === 'en' ? 'Instant download after payment' : '付款后立即下载' }}</div>
            <div><el-icon :size="13"><Lock /></el-icon> {{ locale === 'en' ? 'You set the password; receipts are kept long-term' : '密码自己设，账单长期保留' }}</div>
          </div>
        </aside>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { Wallet, ChatDotRound, Download, RefreshRight, Lock } from '@element-plus/icons-vue'
import request from '@/utils/request'
import { imageUrl, shortSpec, thumbUrl } from '@/utils/pattern'
import { useI18n } from 'vue-i18n'
const { t, locale } = useI18n()

const router = useRouter()

const items = ref([])
const paymentMethod = ref('alipay')
const submitting = ref(false)
const account = ref(sessionStorage.getItem('guest_account') || sessionStorage.getItem('guest_mobile') || '')
const password = ref('')
const showPwd = ref(false)

const payMethods = [
  { value: 'alipay', label: locale.value === 'en' ? 'Alipay' : '支付宝', icon: Wallet },
  { value: 'wechat', label: locale.value === 'en' ? 'WeChat Pay' : '微信支付', icon: ChatDotRound },
]

const accountOk = computed(() => {
  const v = (account.value || '').trim()
  return /^1[3-9]\d{9}$/.test(v) || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)
})
const passwordOk = computed(() => {
  const n = (password.value || '').length
  return n >= 6 && n <= 64
})
const totalAmount = computed(() =>
  items.value.reduce((s, i) => s + Number(i.price || 0) * Number(i.quantity || 1), 0)
)

const imgOf = (it) => (it.main_image ? thumbUrl(it) : '/placeholder.svg')
const onImgErr = (e) => { e.target.src = '/placeholder.svg' }

const loadItems = () => {
  let src = null
  try {
    src = JSON.parse(sessionStorage.getItem('buy_now_item') || 'null')
  } catch (e) { src = null }

  if (src && src.product_id) {
    items.value = [{
      product_id: src.product_id,
      name: src.name,
      price: src.price,
      main_image: src.main_image,
      quantity: src.quantity || 1,
      specText: shortSpec(src.specs),
    }]
    return
  }
  items.value = []
}

const submit = async () => {
  if (!items.value.length) {
    ElMessage.warning(locale.value === 'en' ? 'No patterns to check out' : '没有待结算的图案')
    router.replace('/patterns')
    return
  }
  if (!accountOk.value) {
    ElMessage.warning(locale.value === 'en' ? 'Enter an email or phone as your login account' : '请填写手机号或邮箱作为登录账号')
    return
  }
  if (!passwordOk.value) {
    ElMessage.warning(locale.value === 'en' ? 'Set a 6-64 character password' : '请设置 6-64 位登录密码')
    return
  }
  submitting.value = true
  try {
    const res = await request({
      url: '/guest/orders',
      method: 'post',
      data: {
        account: account.value.trim(),
        password: password.value,
        items: items.value.map((i) => ({ product_id: i.product_id, quantity: i.quantity || 1 })),
        payment_method: paymentMethod.value,
      },
    })
    const d = res?.data || {}
    if (d.token) localStorage.setItem('tllos_pc_token', d.token)
    if (d.user) localStorage.setItem('tllos_pc_user', JSON.stringify(d.user))
    sessionStorage.setItem('guest_account', account.value.trim())
    sessionStorage.removeItem('buy_now_item')

    if (d.order_no) {
      router.push(`/pay/${d.order_no}`)
    } else {
      router.push('/downloads')
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || (locale.value === 'en' ? 'Order failed, please retry' : '下单失败，请稍后重试'))
  } finally {
    submitting.value = false
  }
}

onMounted(loadItems)
</script>

<style scoped>
.co { padding: 0 0 56px; }
.co__crumb {
  display: flex; align-items: center; gap: 8px;
  padding: 18px 0 0; font-size: 12.5px; color: var(--pt-muted, #9a978f);
}
.co__crumb a { color: var(--pt-sub, #5c6068); text-decoration: none; }
.co__crumb .current { color: var(--pt-text, #1a1d24); }

.co__head { padding: 18px 0 20px; }
.co__head h1 { margin: 0 0 6px; font-size: 24px; font-weight: 800; letter-spacing: -.02em; }
.co__head p { margin: 0; font-size: 13px; color: var(--pt-sub, #5c6068); }

.co__grid {
  display: grid; grid-template-columns: minmax(0, 1fr) 320px;
  gap: 24px; align-items: start;
}

.card {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 18px 20px; margin-bottom: 14px;
}
.card__title {
  display: flex; align-items: center; gap: 8px;
  font-size: 13.5px; font-weight: 700; color: var(--pt-text, #1a1d24);
  margin-bottom: 14px;
}
.card__title span {
  font-size: 11.5px; font-weight: 400; color: var(--pt-muted, #9a978f);
}
.card__title-note {
  margin-left: auto; background: var(--pt-accent-soft, #e6f6f0);
  color: var(--pt-accent-dark, #0b7a5b); border-radius: 999px; padding: 2px 9px;
}


.co__item {
  display: flex; align-items: center; gap: 14px;
  padding: 12px 0; border-top: 1px solid var(--pt-line, #e8e5dd);
}
.co__item:first-of-type { border-top: 0; padding-top: 0; }
.co__thumb {
  width: 64px; height: 64px; border-radius: 9px; overflow: hidden;
  background: var(--pt-paper, #f7f6f2); flex-shrink: 0;
}
.co__thumb img { width: 100%; height: 100%; object-fit: cover; image-rendering: pixelated; }
.co__item-body { display: flex; flex-direction: column; gap: 4px; min-width: 0; flex: 1; }
.co__item-body b { font-size: 14px; font-weight: 700; color: var(--pt-text, #1a1d24); }
.co__item-body span { font-size: 11.5px; color: var(--pt-muted, #9a978f); }
.co__item-tag { color: var(--pt-accent-dark, #0b7a5b) !important; }
.co__item-price { display: flex; align-items: baseline; gap: 4px; flex-shrink: 0; }
.co__item-price .pt-price { font-size: 20px; }
.co__item-price em { font-style: normal; font-size: 12px; color: var(--pt-muted, #9a978f); }


.co__mobile {
  display: flex; align-items: center; gap: 10px;
  border: 1px solid var(--pt-line-strong, #d5d1c7);
  border-radius: 10px; padding: 0 14px; height: 48px;
  background: var(--pt-paper, #f7f6f2);
}
.co__mobile:focus-within { border-color: var(--pt-accent, #0f9d75); background: #fff; }
.co__mobile input {
  flex: 1; border: 0; outline: 0; background: transparent;
  font-size: 16px; letter-spacing: .04em; color: var(--pt-text, #1a1d24);
}
.co__mobile-check { font-size: 11.5px; color: var(--pt-muted, #9a978f); white-space: nowrap; }
.co__mobile-check.ok { color: var(--pt-accent-dark, #0b7a5b); }
.co__mobile--pw { margin-top: 10px; }
.co__eye {
  border: 0; background: transparent; cursor: pointer;
  font-size: 11.5px; color: var(--pt-muted, #9a978f); white-space: nowrap; padding: 4px 2px;
}
.co__eye:hover { color: var(--pt-accent-dark, #0b7a5b); }
.co__rules {
  list-style: none; margin: 10px 0 0; padding: 0;
  display: flex; flex-wrap: wrap; gap: 6px 16px;
}
.co__rules li {
  position: relative; padding-left: 15px;
  font-size: 11.5px; color: var(--pt-muted, #9a978f);
}
.co__rules li::before {
  content: '○'; position: absolute; left: 0; top: -1px; color: var(--pt-line-strong, #d5d1c7);
}
.co__rules li.ok { color: var(--pt-accent-dark, #0b7a5b); }
.co__rules li.ok::before { content: '✓'; color: var(--pt-accent, #0f9d75); }
.co__hint { margin: 10px 0 0; font-size: 12px; line-height: 1.6; color: var(--pt-muted, #9a978f); }
.co__hint strong { color: var(--pt-sub, #5c6068); font-weight: 600; }


.co__pays { display: flex; gap: 10px; flex-wrap: wrap; }
.co__pay {
  position: relative; display: inline-flex; align-items: center; gap: 8px;
  padding: 12px 18px; border-radius: 10px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  font-size: 13.5px; color: var(--pt-sub, #5c6068); cursor: pointer;
  transition: .15s;
}
.co__pay:hover { border-color: var(--pt-line-strong, #d5d1c7); }
.co__pay.on { border-color: var(--pt-ink, #101319); color: var(--pt-text, #1a1d24); font-weight: 600; }
.co__pay-dot {
  position: absolute; top: 7px; right: 7px;
  width: 6px; height: 6px; border-radius: 50%;
  background: transparent; border: 1px solid var(--pt-line-strong, #d5d1c7);
}
.co__pay.on .co__pay-dot { background: var(--pt-accent, #0f9d75); border-color: var(--pt-accent, #0f9d75); }


.co__side { position: sticky; top: 84px; }
.sum {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 18px 20px;
}
.sum__row {
  display: flex; justify-content: space-between; align-items: center;
  font-size: 12.5px; color: var(--pt-sub, #5c6068); padding: 6px 0;
}
.sum__row b { color: var(--pt-text, #1a1d24); font-weight: 600; }
.sum__total {
  display: flex; align-items: baseline; justify-content: space-between;
  margin: 12px 0 16px; padding-top: 14px;
  border-top: 1px solid var(--pt-line, #e8e5dd);
  font-size: 13px; color: var(--pt-sub, #5c6068);
}
.sum__total .pt-price { font-size: 30px; }
.sum__btn { width: 100%; height: 48px; font-size: 15.5px; font-weight: 700; }
.sum__tip {
  margin: 12px 0 0; font-size: 11px; line-height: 1.6;
  color: var(--pt-muted, #9a978f); text-align: center;
}

.side-note {
  margin-top: 14px; display: flex; flex-direction: column; gap: 9px;
  padding: 14px 16px; background: #fff;
  border: 1px solid var(--pt-line, #e8e5dd); border-radius: var(--pt-r-md, 12px);
}
.side-note div {
  display: flex; align-items: center; gap: 7px;
  font-size: 12px; color: var(--pt-sub, #5c6068);
}
.side-note :deep(.el-icon) { color: var(--pt-accent, #0f9d75); }

@media (max-width: 900px) {
  .co__grid { grid-template-columns: 1fr; gap: 14px; }
  .co__side { position: static; order: 2; }
  .co__head h1 { font-size: 20px; }
  .sum { position: sticky; bottom: 0; }
  .card { padding: 14px 15px; }
  .co__thumb { width: 56px; height: 56px; }
}
</style>
