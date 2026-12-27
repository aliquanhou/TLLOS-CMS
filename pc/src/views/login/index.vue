<template>
  <div class="login">
    <nav class="login__top">
      <router-link to="/home" class="login__brand">
        <span class="login__mark">T</span>
        {{ $t('lg.brand') }}
      </router-link>
      <router-link to="/patterns" class="login__back">{{ $t('lg.backLib') }}</router-link>
    </nav>

    <div class="login__box">
      <el-dialog v-model="resetVisible" :title="$t('lg.resetTitle')" width="460px" append-to-body>
        <el-tabs v-model="resetMode" class="reset__tabs">
          <el-tab-pane :label="$t('lg.tabOrder')" name="order">
            <p class="reset__tip">
              用<strong>下单时的账号</strong> + <strong>{{ $t('lg.orderNo') }}</strong>就能自己重设密码，
              不用等客服。订单号在支付成功页或支付宝账单里能找到。
            </p>
            <el-form ref="resetFormRef" :model="resetForm" :rules="resetRules" label-position="top" @submit.prevent>
              <el-form-item :label="$t('lg.account')" prop="account">
                <el-input v-model="resetForm.account" size="large" :placeholder="$t('lg.accountPh')" />
              </el-form-item>
              <el-form-item :label="$t('lg.orderNo')" prop="order_no">
                <el-input v-model="resetForm.order_no" size="large" :placeholder="$t('lg.orderNoPh')" />
              </el-form-item>
              <el-form-item :label="$t('lg.newPwd')" prop="new_password">
                <el-input v-model="resetForm.new_password" type="password" size="large" show-password :placeholder="$t('lg.pwdLen')" />
              </el-form-item>
            </el-form>
          </el-tab-pane>

          <el-tab-pane :label="$t('lg.tabEmail')" name="email">
            <p class="reset__tip">
              给<strong>账号绑定的邮箱</strong>发 6 位验证码，收到就能改密码。
              邮箱没绑过？登录后在「会员中心 → 资料」里绑一下，以后找回更方便。
            </p>
            <el-form ref="emailFormRef" :model="emailForm" :rules="emailRules" label-position="top" @submit.prevent>
              <el-form-item :label="$t('lg.boundEmail')" prop="email">
                <el-input v-model="emailForm.email" size="large" placeholder="you@example.com" />
              </el-form-item>
              <el-form-item :label="$t('login.smsCode')" prop="code">
                <el-input v-model="emailForm.code" size="large" maxlength="6" :placeholder="$t('lg.codePh')">
                  <template #append>
                    <el-button :disabled="countdown > 0 || codeSending" @click="sendCode">
                      {{ countdown > 0 ? $t('lg.resendIn', { n: countdown }) : (codeSending ? $t('lg.sending') : $t('lg.getCode')) }}
                    </el-button>
                  </template>
                </el-input>
              </el-form-item>
              <el-form-item :label="$t('lg.newPwd')" prop="new_password">
                <el-input v-model="emailForm.new_password" type="password" size="large" show-password :placeholder="$t('lg.pwdLen')" />
              </el-form-item>
            </el-form>
          </el-tab-pane>

          <el-tab-pane :label="$t('lg.tabSms')" name="sms">
            <p class="reset__tip">
              给<strong>会员手机号</strong>发 6 位验证码，收到就能改密码，不用等客服。
            </p>
            <el-form ref="smsFormRef" :model="smsForm" :rules="smsRules" label-position="top" @submit.prevent>
              <el-form-item :label="$t('profile.phone')" prop="mobile">
                <el-input v-model="smsForm.mobile" size="large" maxlength="11" :placeholder="$t('lg.mobilePh')" />
              </el-form-item>
              <el-form-item :label="$t('login.smsCode')" prop="code">
                <el-input v-model="smsForm.code" size="large" maxlength="6" :placeholder="$t('lg.codePh')">
                  <template #append>
                    <el-button :disabled="smsCountdown > 0 || smsSending" @click="sendSms">
                      {{ smsCountdown > 0 ? $t('lg.resendIn', { n: smsCountdown }) : (smsSending ? $t('lg.sending') : $t('lg.getCode')) }}
                    </el-button>
                  </template>
                </el-input>
              </el-form-item>
              <el-form-item :label="$t('lg.newPwd')" prop="new_password">
                <el-input v-model="smsForm.new_password" type="password" size="large" show-password :placeholder="$t('lg.pwdLen')" />
              </el-form-item>
            </el-form>
            <p v-if="!smsEnabled" class="reset__tip reset__tip--muted">
              {{ $t('lg.smsOff') }}
            </p>
          </el-tab-pane>
        </el-tabs>

        <p class="reset__alt">
          <a href="javascript:;" @click="contactService">{{ $t('lg.stuckLink') }}</a>
        </p>
        <template #footer>
          <button class="pt-btn" @click="resetVisible = false">{{ $t('common.cancel') }}</button>
          <button v-if="resetMode === 'order'" class="pt-btn pt-btn--primary" :disabled="resetLoading" @click="handleReset">
            {{ resetLoading ? t('lg.submitting') : t('lg.resetSubmit') }}
          </button>
          <button v-else-if="resetMode === 'sms'" class="pt-btn pt-btn--primary" :disabled="smsLoading" @click="handleSmsReset">
            {{ smsLoading ? t('lg.submitting') : t('lg.resetSubmit') }}
          </button>
          <button v-else class="pt-btn pt-btn--primary" :disabled="emailLoading" @click="handleEmailReset">
            {{ emailLoading ? t('lg.submitting') : t('lg.resetSubmit') }}
          </button>
        </template>
      </el-dialog>

      <!-- 左：说明 -->
      <section class="intro">
        <h1>{{ $t('lg.heroTitle1') }}<br />{{ $t('lg.heroTitle2') }}</h1>
        <p class="intro__sub">
          {{ $t('lg.heroDesc') }}</p>
        <ul class="intro__list">
          <li>
            <span class="dot"></span>
            <b>{{ $t('lg.f1t') }}</b>
            <em>{{ $t('lg.f1d') }}</em>
          </li>
          <li>
            <span class="dot"></span>
            <b>{{ $t('lg.f2t') }}</b>
            <em>{{ $t('lg.f2d') }}</em>
          </li>
          <li>
            <span class="dot"></span>
            <b>{{ $t('lg.f3t') }}</b>
            <em>{{ $t('lg.f3d') }}</em>
          </li>
        </ul>
      </section>

      <!-- 右：表单 -->
      <section class="card">
        <div class="card__tabs">
          <button :class="{ 'is-on': tab === 'pwd' }" @click="tab = 'pwd'">{{ $t('lg.tabPwd') }}</button>
          <button :class="{ 'is-on': tab === 'order' }" @click="tab = 'order'">{{ $t('lg.tabOrderLogin') }}</button>
        </div>

        <!-- 主路径：免注册用户靠「手机号 + 订单号」自证 -->
        <template v-if="tab === 'order'">
          <p class="card__tip">
            {{ $t('lg.orderIntro') }}
          </p>
          <el-form
            ref="orderFormRef"
            :model="orderForm"
            :rules="orderRules"
            label-position="top"
            @submit.prevent
          >
            <el-form-item :label="$t('lg.orderMobile')" prop="mobile">
              <el-input
                v-model="orderForm.mobile"
                size="large"
                maxlength="11"
                :placeholder="$t('lg.mobilePh2')"
                prefix-icon="Iphone"
              />
            </el-form-item>
            <el-form-item :label="$t('lg.orderNo')" prop="order_no">
              <el-input
                v-model="orderForm.order_no"
                size="large"
                :placeholder="$t('lg.orderNoPh')"
                prefix-icon="Tickets"
                @keyup.enter="handleOrderLogin"
              />
            </el-form-item>
          </el-form>

          <button class="pt-btn pt-btn--primary card__submit" :disabled="loading" @click="handleOrderLogin">
            {{ loading ? t('lg.checking') : t('lg.signInSee') }}
          </button>

          <div class="card__alt">
            <span>{{ $t('lg.unsure') }}</span>
            <router-link to="/patterns">{{ $t('lg.browseFirst') }}</router-link>
          </div>

          <p class="card__legal">
            {{ $t('lg.forgotOrder1') }}
            <router-link to="/download">下载页</router-link>{{ $t('lg.forgotOrder2') }}
          </p>
        </template>

        <!-- 主路径：手机 / 邮箱 + 密码，登录即注册 -->
        <template v-else>
          <p class="card__tip">
            {{ $t('lg.noAccount') }}
          </p>
          <el-form
            ref="loginFormRef"
            :model="loginForm"
            :rules="loginRules"
            label-position="top"
            @submit.prevent
          >
            <el-form-item :label="$t('lg.accountLabel')" prop="account">
              <el-input
                v-model="loginForm.account"
                size="large"
                :placeholder="$t('lg.accountPh2')"
                prefix-icon="User"
                clearable
              />
            </el-form-item>
            <el-form-item :label="$t('login.password')" prop="password">
              <el-input
                v-model="loginForm.password"
                type="password"
                size="large"
                :placeholder="$t('lg.pwdPh')"
                prefix-icon="Lock"
                show-password
                @keyup.enter="handleLogin"
              />
            </el-form-item>
          </el-form>

          <div class="card__row">
            <el-checkbox v-model="loginForm.remember">{{ $t('login.remember') }}</el-checkbox>
            <a class="card__forgot" href="javascript:;" @click="forgot">{{ $t('login.forgotPassword') }}</a>
          </div>

          <button class="pt-btn pt-btn--primary card__submit" :disabled="loading" @click="handleLogin">
            {{ loading ? t('lg.working') : t('lg.signInOpen') }}
          </button>

          <div class="card__alt">
            <span>{{ $t('lg.noPurchase') }}</span>
            <router-link to="/patterns">{{ $t('lg.browseLib') }}</router-link>
          </div>

          <p class="card__legal">
            {{ $t('lg.tip') }}
          </p>
        </template>
      </section>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onUnmounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useUserStore } from '@/stores/user'
import { resetPasswordByOrder, sendEmailCode, resetPasswordByEmail, sendSmsCode, resetPasswordBySms, getSmsStatus } from '@/api/auth'

const router = useRouter()
const userStore = useUserStore()

const { t } = useI18n()
const resetVisible = ref(false)
const resetLoading = ref(false)
const resetMode = ref('order')
const resetFormRef = ref(null)
const resetForm = reactive({ account: '', order_no: '', new_password: '' })
const resetRules = {
  account: [{ required: true, message: t('lg.vAccount'), trigger: 'blur' }],
  order_no: [{ required: true, message: t('lg.vOrderNo'), trigger: 'blur' }],
  new_password: [
    { required: true, message: t('lg.vNewPwd'), trigger: 'blur' },
    { min: 6, max: 64, message: t('lg.vPwdLen'), trigger: 'blur' },
  ],
}

// 邮箱验证码重置
const emailFormRef = ref(null)
const emailLoading = ref(false)
const codeSending = ref(false)
const countdown = ref(0)
let codeTimer = null
const emailForm = reactive({ email: '', code: '', new_password: '' })
const emailRules = {
  email: [
    { required: true, message: t('lg.vEmail'), trigger: 'blur' },
    { type: 'email', message: t('lg.vEmailFmt'), trigger: 'blur' },
  ],
  code: [
    { required: true, message: t('lg.vCode'), trigger: 'blur' },
    { len: 6, message: t('lg.vCodeLen'), trigger: 'blur' },
  ],
  new_password: [
    { required: true, message: t('lg.vNewPwd'), trigger: 'blur' },
    { min: 6, max: 64, message: t('lg.vPwdLen'), trigger: 'blur' },
  ],
}

const startCountdown = () => {
  countdown.value = 60
  if (codeTimer) clearInterval(codeTimer)
  codeTimer = setInterval(() => {
    countdown.value -= 1
    if (countdown.value <= 0 && codeTimer) {
      clearInterval(codeTimer)
      codeTimer = null
    }
  }, 1000)
}

onUnmounted(() => {
  if (codeTimer) clearInterval(codeTimer)
  if (smsTimer) clearInterval(smsTimer)
})

// 短信验证码重置
const smsFormRef = ref(null)
const smsLoading = ref(false)
const smsSending = ref(false)
const smsCountdown = ref(0)
const smsEnabled = ref(false)
let smsTimer = null
const smsForm = reactive({ mobile: '', code: '', new_password: '' })
const smsRules = {
  mobile: [
    { required: true, message: t('lg.vMobile'), trigger: 'blur' },
    { pattern: /^1[3-9]\d{9}$/, message: t('lg.vMobileFmt'), trigger: 'blur' },
  ],
  code: [
    { required: true, message: t('lg.vCode'), trigger: 'blur' },
    { len: 6, message: t('lg.vCodeLen'), trigger: 'blur' },
  ],
  new_password: [
    { required: true, message: t('lg.vNewPwd'), trigger: 'blur' },
    { min: 6, max: 64, message: t('lg.vPwdLen'), trigger: 'blur' },
  ],
}

const startSmsCountdown = () => {
  smsCountdown.value = 60
  if (smsTimer) clearInterval(smsTimer)
  smsTimer = setInterval(() => {
    smsCountdown.value -= 1
    if (smsCountdown.value <= 0 && smsTimer) {
      clearInterval(smsTimer)
      smsTimer = null
    }
  }, 1000)
}

const sendSms = async () => {
  const mobile = String(smsForm.mobile || '').replace(/\D/g, '')
  if (!/^1[3-9]\d{9}$/.test(mobile)) {
    ElMessage.warning(t('lg.wMobFirst'))
    return
  }
  smsSending.value = true
  try {
    const res = await sendSmsCode({ mobile })
    ElMessage.success(res?.message || t('lg.sCodeSentSms'))
    startSmsCountdown()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || t('lg.eSend'))
  } finally {
    smsSending.value = false
  }
}

const handleSmsReset = async () => {
  if (!smsFormRef.value) return
  await smsFormRef.value.validate(async (valid) => {
    if (!valid) return
    smsLoading.value = true
    try {
      await resetPasswordBySms({
        mobile: String(smsForm.mobile).replace(/\D/g, ''),
        code: String(smsForm.code).trim(),
        new_password: smsForm.new_password,
      })
      ElMessage.success(t('lg.sPwdReset'))
      loginForm.account = String(smsForm.mobile).replace(/\D/g, '')
      loginForm.password = ''
      resetVisible.value = false
      smsForm.code = ''
      smsForm.new_password = ''
      tab.value = 'pwd'
    } catch (e) {
      ElMessage.error(e?.response?.data?.message || e.message || t('lg.eResetSms'))
    } finally {
      smsLoading.value = false
    }
  })
}

const sendCode = async () => {
  const email = String(emailForm.email || '').trim()
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    ElMessage.warning(t('lg.wEmailFirst'))
    return
  }
  codeSending.value = true
  try {
    const res = await sendEmailCode({ email })
    ElMessage.success(res?.message || t('lg.sCodeSent'))
    startCountdown()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || t('lg.eSend'))
  } finally {
    codeSending.value = false
  }
}

const handleEmailReset = async () => {
  if (!emailFormRef.value) return
  await emailFormRef.value.validate(async (valid) => {
    if (!valid) return
    emailLoading.value = true
    try {
      await resetPasswordByEmail({
        email: String(emailForm.email).trim(),
        code: String(emailForm.code).trim(),
        new_password: emailForm.new_password,
      })
      ElMessage.success(t('lg.sPwdReset'))
      loginForm.account = String(emailForm.email).trim()
      loginForm.password = ''
      resetVisible.value = false
      emailForm.code = ''
      emailForm.new_password = ''
      tab.value = 'pwd'
    } catch (e) {
      ElMessage.error(e?.response?.data?.message || e.message || t('lg.eResetEmail'))
    } finally {
      emailLoading.value = false
    }
  })
}

const loginType = ref('login')
const loading = ref(false)
const tab = ref('pwd')
const loginFormRef = ref(null)
const orderFormRef = ref(null)

const orderForm = reactive({
  mobile: '',
  order_no: '',
})

const orderRules = {
  mobile: [
    { required: true, message: t('lg.vOrderMobile'), trigger: 'blur' },
    { pattern: /^1\d{10}$/, message: t('lg.vMobileFmt'), trigger: 'blur' },
  ],
  order_no: [{ required: true, message: t('lg.vOrderNo'), trigger: 'blur' }],
}

const handleOrderLogin = async () => {
  if (!orderFormRef.value) return
  await orderFormRef.value.validate(async (valid) => {
    if (!valid) return
    loading.value = true
    try {
      await userStore.loginByOrder({
        mobile: String(orderForm.mobile).trim(),
        order_no: String(orderForm.order_no).trim(),
      })
      ElMessage.success(t('lg.sOrderOk'))
      router.push('/orders')
    } catch (e) {
      ElMessage.error(e.message || t('lg.eOrderMismatch'))
    } finally {
      loading.value = false
    }
  })
}

const loginForm = reactive({
  account: '',
  password: '',
  remember: true,
})

const loginRules = {
  account: [
    { required: true, message: t('lg.vAccount2'), trigger: 'blur' },
    {
      validator: (rule, value, cb) => {
        const v = String(value || '').trim()
        const isMobile = /^1[3-9]\d{9}$/.test(v)
        const isEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)
        cb(isMobile || isEmail ? undefined : new Error(t('lg.vAccountFmt')))
      },
      trigger: 'blur',
    },
  ],
  password: [
    { required: true, message: t('lg.vPwd'), trigger: 'blur' },
    { min: 6, max: 64, message: t('lg.vPwdLen'), trigger: 'blur' },
  ],
}

const forgot = async () => {
  resetForm.account = loginForm.account || ''
  smsForm.mobile = /^1\d{10}$/.test(String(loginForm.account || '')) ? String(loginForm.account) : ''
  resetVisible.value = true
  // 短信通道没开通时，这个 tab 只做说明，不隐藏（避免用户以为漏了入口）
  try {
    const res = await getSmsStatus()
    smsEnabled.value = !!(res?.data?.enabled ?? res?.enabled ?? false)
  } catch (e) {
    smsEnabled.value = false
  }
}

const contactService = () => {
  ElMessageBox.alert(
    '<div style="line-height:1.9;font-size:13px">' +
      t('lg.supportTitle') + '<br/>' + t('lg.supportHours') + '<br/>' + t('lg.supportTip') +
      '</div>',
    t('lg.supportBtn'),
    { dangerouslyUseHTMLString: true, confirmButtonText: t('lg.gotIt') }
  )
}

const handleReset = async () => {
  if (!resetFormRef.value) return
  await resetFormRef.value.validate(async (valid) => {
    if (!valid) return
    resetLoading.value = true
    try {
      await resetPasswordByOrder({
        account: String(resetForm.account).trim(),
        order_no: String(resetForm.order_no).trim(),
        new_password: resetForm.new_password,
      })
      ElMessage.success(t('lg.sPwdReset'))
      loginForm.account = String(resetForm.account).trim()
      loginForm.password = ''
      resetVisible.value = false
      resetForm.order_no = ''
      resetForm.new_password = ''
      tab.value = 'pwd'
    } catch (e) {
      ElMessage.error(e?.response?.data?.message || e.message || '重置失败，请核对账号和订单号')
    } finally {
      resetLoading.value = false
    }
  })
}

const handleLogin = async () => {
  if (!loginFormRef.value) return
  await loginFormRef.value.validate(async (valid) => {
    if (!valid) return
    loading.value = true
    try {
      const res = await userStore.login({
        account: String(loginForm.account).trim(),
        password: loginForm.password,
      })
      if (res?.data?.is_new) {
        ElMessage.success(t('lg.sWelcome'))
      } else {
        ElMessage.success(t('lg.sSignIn'))
      }
      router.push('/user')
    } catch (e) {
      ElMessage.error(e.message || t('lg.eSignIn'))
    } finally {
      loading.value = false
    }
  })
}
</script>

<style scoped>
.login {
  min-height: 100vh;
  background: var(--pt-paper, #f7f6f2);
  padding-bottom: 60px;
}

.login__top {
  max-width: 1080px; margin: 0 auto; padding: 20px 24px;
  display: flex; align-items: center; justify-content: space-between;
}
.login__brand {
  display: inline-flex; align-items: center; gap: 9px;
  font-size: 15px; font-weight: 700; color: var(--pt-text, #1a1d24);
  text-decoration: none; letter-spacing: -.01em;
}
.login__mark {
  width: 26px; height: 26px; border-radius: 7px;
  background: var(--pt-ink, #101319); color: #fff;
  display: grid; place-items: center; font-size: 14px; font-weight: 800;
}
.login__back {
  font-size: 12.5px; color: var(--pt-sub, #5c6068); text-decoration: none;
}
.login__back:hover { color: var(--pt-accent-dark, #0b7a5b); }

.login__box {
  max-width: 940px; margin: 24px auto 0; padding: 0 24px;
  display: grid; grid-template-columns: 1.05fr 0.95fr;
  gap: 48px; align-items: center;
}

/* 左 */
.intro h1 {
  margin: 0 0 16px; font-size: 36px; line-height: 1.25;
  font-weight: 800; letter-spacing: -.03em; color: var(--pt-ink, #101319);
}
.intro__sub {
  margin: 0 0 26px; font-size: 13.5px; line-height: 1.85;
  color: var(--pt-sub, #5c6068); max-width: 400px;
}
.intro__sub strong { color: var(--pt-accent-dark, #0b7a5b); font-weight: 600; }
.intro__list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 14px; }
.intro__list li {
  display: grid; grid-template-columns: 8px 1fr; gap: 0 10px;
  align-items: start;
}
.intro__list .dot {
  width: 6px; height: 6px; border-radius: 50%; margin-top: 7px;
  background: var(--pt-accent, #0f9d75);
}
.intro__list b {
  font-size: 13px; font-weight: 600; color: var(--pt-text, #1a1d24);
  grid-column: 2;
}
.intro__list em {
  grid-column: 2; font-style: normal; font-size: 11.5px;
  color: var(--pt-muted, #9a978f); margin-top: 2px;
}

/* 右 */
.card {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-lg, 18px); padding: 26px 26px 22px;
}
.card h2 { margin: 0 0 18px; font-size: 17px; font-weight: 700; }
.card__tabs {
  display: flex; gap: 4px; padding: 4px; margin-bottom: 16px;
  background: #f1efe9; border-radius: 999px;
}
.card__tabs button {
  flex: 1; height: 34px; border: 0; border-radius: 999px;
  background: transparent; color: var(--pt-sub, #5c6068);
  font-size: 12.5px; font-weight: 600; cursor: pointer; transition: .18s;
}
.card__tabs button.is-on {
  background: #fff; color: var(--pt-ink, #101319);
  box-shadow: 0 1px 3px rgba(16, 20, 26, .10);
}
.card__tip {
  margin: 0 0 16px; font-size: 12.5px; line-height: 1.8;
  color: var(--pt-sub, #5c6068);
}
.card__tip strong { color: var(--pt-accent-dark, #0b7a5b); font-weight: 600; }
.card__row {
  display: flex; align-items: center; justify-content: space-between;
  margin: -4px 0 16px;
}
.card__forgot { font-size: 12px; color: var(--pt-muted, #9a978f); text-decoration: none; }
.card__forgot:hover { color: var(--pt-accent-dark, #0b7a5b); }
.reset__tip {
  margin: 0 0 14px; padding: 10px 12px; border-radius: 8px;
  background: var(--pt-paper, #f7f6f2);
  font-size: 12.5px; line-height: 1.65; color: var(--pt-sub, #5c6068);
}
.reset__tip strong { color: var(--pt-text, #1a1d24); }
.reset__alt { margin: 4px 0 0; font-size: 11.5px; line-height: 1.6; color: var(--pt-muted, #9a978f); }
.reset__alt a { color: var(--pt-accent-dark, #0b7a5b); text-decoration: none; }
.card__submit { width: 100%; height: 46px; font-size: 15px; font-weight: 700; }
.card__alt {
  margin-top: 16px; padding-top: 16px;
  border-top: 1px solid var(--pt-line, #e8e5dd);
  display: flex; align-items: center; justify-content: center; gap: 6px;
  font-size: 12.5px; color: var(--pt-muted, #9a978f);
}
.card__alt a { color: var(--pt-accent-dark, #0b7a5b); font-weight: 600; text-decoration: none; }
.card__legal {
  margin: 14px 0 0; font-size: 11px; line-height: 1.7;
  color: var(--pt-muted, #9a978f); text-align: center;
}

:deep(.el-form-item__label) { font-size: 12.5px; color: var(--pt-sub, #5c6068); }

@media (max-width: 860px) {
  .login__box { grid-template-columns: 1fr; gap: 22px; padding: 0 16px; margin-top: 8px; }
  .intro h1 { font-size: 26px; }
  .intro__sub { font-size: 12.5px; margin-bottom: 18px; }
  .card { padding: 20px 18px; border-radius: 14px; }
}
</style>
