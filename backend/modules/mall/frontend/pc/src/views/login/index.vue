<template>
  <div class="login">
    <nav class="login__top">
      <router-link to="/home" class="login__brand">
        <span class="login__mark">T</span>
        TLLOS 花型库
      </router-link>
      <router-link to="/patterns" class="login__back">进入花型库 →</router-link>
    </nav>

    <div class="login__box">
      <el-dialog v-model="resetVisible" title="忘记密码 · 自助重置" width="460px" append-to-body>
        <el-tabs v-model="resetMode" class="reset__tabs">
          <el-tab-pane label="订单号重置" name="order">
            <p class="reset__tip">
              用<strong>下单时的账号</strong> + <strong>任意一笔订单号</strong>就能自己重设密码，
              不用等客服。订单号在支付成功页或支付宝账单里能找到。
            </p>
            <el-form ref="resetFormRef" :model="resetForm" :rules="resetRules" label-position="top" @submit.prevent>
              <el-form-item label="账号（手机号或邮箱）" prop="account">
                <el-input v-model="resetForm.account" size="large" placeholder="下单时填的手机号或邮箱" />
              </el-form-item>
              <el-form-item label="任意一笔订单号" prop="order_no">
                <el-input v-model="resetForm.order_no" size="large" placeholder="如 TLL2026122115301234" />
              </el-form-item>
              <el-form-item label="设置新密码" prop="new_password">
                <el-input v-model="resetForm.new_password" type="password" size="large" show-password placeholder="6-64 位" />
              </el-form-item>
            </el-form>
          </el-tab-pane>

          <el-tab-pane label="邮箱验证码" name="email">
            <p class="reset__tip">
              给<strong>账号绑定的邮箱</strong>发 6 位验证码，收到就能改密码。
              邮箱没绑过？登录后在「会员中心 → 资料」里绑一下，以后找回更方便。
            </p>
            <el-form ref="emailFormRef" :model="emailForm" :rules="emailRules" label-position="top" @submit.prevent>
              <el-form-item label="绑定邮箱" prop="email">
                <el-input v-model="emailForm.email" size="large" placeholder="you@example.com" />
              </el-form-item>
              <el-form-item label="验证码" prop="code">
                <el-input v-model="emailForm.code" size="large" maxlength="6" placeholder="6 位数字">
                  <template #append>
                    <el-button :disabled="countdown > 0 || codeSending" @click="sendCode">
                      {{ countdown > 0 ? countdown + 's 后重发' : (codeSending ? '发送中…' : '获取验证码') }}
                    </el-button>
                  </template>
                </el-input>
              </el-form-item>
              <el-form-item label="设置新密码" prop="new_password">
                <el-input v-model="emailForm.new_password" type="password" size="large" show-password placeholder="6-64 位" />
              </el-form-item>
            </el-form>
          </el-tab-pane>

          <el-tab-pane label="手机验证码" name="sms">
            <p class="reset__tip">
              给<strong>会员手机号</strong>发 6 位验证码，收到就能改密码，不用等客服。
            </p>
            <el-form ref="smsFormRef" :model="smsForm" :rules="smsRules" label-position="top" @submit.prevent>
              <el-form-item label="手机号" prop="mobile">
                <el-input v-model="smsForm.mobile" size="large" maxlength="11" placeholder="登录用的 11 位手机号" />
              </el-form-item>
              <el-form-item label="验证码" prop="code">
                <el-input v-model="smsForm.code" size="large" maxlength="6" placeholder="6 位数字">
                  <template #append>
                    <el-button :disabled="smsCountdown > 0 || smsSending" @click="sendSms">
                      {{ smsCountdown > 0 ? smsCountdown + 's 后重发' : (smsSending ? '发送中…' : '获取验证码') }}
                    </el-button>
                  </template>
                </el-input>
              </el-form-item>
              <el-form-item label="设置新密码" prop="new_password">
                <el-input v-model="smsForm.new_password" type="password" size="large" show-password placeholder="6-64 位" />
              </el-form-item>
            </el-form>
            <p v-if="!smsEnabled" class="reset__tip reset__tip--muted">
              短信通道暂未开通，请用「订单号重置」或「邮箱验证码」。
            </p>
          </el-tab-pane>
        </el-tabs>

        <p class="reset__alt">
          都走不通？<a href="javascript:;" @click="contactService">联系客服 0532-85501573</a> 人工核验。
        </p>
        <template #footer>
          <button class="pt-btn" @click="resetVisible = false">取消</button>
          <button v-if="resetMode === 'order'" class="pt-btn pt-btn--primary" :disabled="resetLoading" @click="handleReset">
            {{ resetLoading ? '提交中…' : '重设密码' }}
          </button>
          <button v-else-if="resetMode === 'sms'" class="pt-btn pt-btn--primary" :disabled="smsLoading" @click="handleSmsReset">
            {{ smsLoading ? '提交中…' : '重设密码' }}
          </button>
          <button v-else class="pt-btn pt-btn--primary" :disabled="emailLoading" @click="handleEmailReset">
            {{ emailLoading ? '提交中…' : '重设密码' }}
          </button>
        </template>
      </el-dialog>

      <!-- 左：说明 -->
      <section class="intro">
        <h1>登录即会员，<br />买过的花型都在这里</h1>
        <p class="intro__sub">
          输入<strong>手机号或邮箱</strong>、设一个密码就够了 —— 第一次登录自动开通会员，
          不用单独注册。会员中心里能看到全部已购图案和订单记录。</p>
        <ul class="intro__list">
          <li>
            <span class="dot"></span>
            <b>BMP 原始像素</b>
            <em>1 像素 = 1 针，导入 CAD 直接分解</em>
          </li>
          <li>
            <span class="dot"></span>
            <b>已购图案集中管理</b>
            <em>换电脑、换手机都不用重新买</em>
          </li>
          <li>
            <span class="dot"></span>
            <b>不看就不买</b>
            <em>每款都有清晰预览，认准了再下单</em>
          </li>
        </ul>
      </section>

      <!-- 右：表单 -->
      <section class="card">
        <div class="card__tabs">
          <button :class="{ 'is-on': tab === 'pwd' }" @click="tab = 'pwd'">手机 / 邮箱登录</button>
          <button :class="{ 'is-on': tab === 'order' }" @click="tab = 'order'">凭订单号登录</button>
        </div>

        <!-- 主路径：免注册用户靠「手机号 + 订单号」自证 -->
        <template v-if="tab === 'order'">
          <p class="card__tip">
            没设过密码也能进：用下单时的手机号 + 任意一笔订单号，<strong>两样一起填</strong>，
            就能登进来看到全部已购图案和订单记录。
          </p>
          <el-form
            ref="orderFormRef"
            :model="orderForm"
            :rules="orderRules"
            label-position="top"
            @submit.prevent
          >
            <el-form-item label="下单手机号" prop="mobile">
              <el-input
                v-model="orderForm.mobile"
                size="large"
                maxlength="11"
                placeholder="11 位手机号"
                prefix-icon="Iphone"
              />
            </el-form-item>
            <el-form-item label="任意一笔订单号" prop="order_no">
              <el-input
                v-model="orderForm.order_no"
                size="large"
                placeholder="如 TLL2026122115301234"
                prefix-icon="Tickets"
                @keyup.enter="handleOrderLogin"
              />
            </el-form-item>
          </el-form>

          <button class="pt-btn pt-btn--primary card__submit" :disabled="loading" @click="handleOrderLogin">
            {{ loading ? '校验中…' : '登录看我的图案' }}
          </button>

          <div class="card__alt">
            <span>还不确定买哪个？</span>
            <router-link to="/patterns">先逛花型库，不用登录 →</router-link>
          </div>

          <p class="card__legal">
            忘了订单号：用下单手机号联系客服即可查到；已付款订单也可直接在
            <router-link to="/download">下载页</router-link>凭单号取文件。
          </p>
        </template>

        <!-- 主路径：手机 / 邮箱 + 密码，登录即注册 -->
        <template v-else>
          <p class="card__tip">
            没有账号？不用单独注册 —— 填<strong>手机号或邮箱</strong>、设个密码，
            首次提交即自动开通会员。
          </p>
          <el-form
            ref="loginFormRef"
            :model="loginForm"
            :rules="loginRules"
            label-position="top"
            @submit.prevent
          >
            <el-form-item label="手机号 / 邮箱" prop="account">
              <el-input
                v-model="loginForm.account"
                size="large"
                placeholder="手机号或邮箱"
                prefix-icon="User"
                clearable
              />
            </el-form-item>
            <el-form-item label="密码" prop="password">
              <el-input
                v-model="loginForm.password"
                type="password"
                size="large"
                placeholder="请输入密码"
                prefix-icon="Lock"
                show-password
                @keyup.enter="handleLogin"
              />
            </el-form-item>
          </el-form>

          <div class="card__row">
            <el-checkbox v-model="loginForm.remember">记住我</el-checkbox>
            <a class="card__forgot" href="javascript:;" @click="forgot">忘记密码？</a>
          </div>

          <button class="pt-btn pt-btn--primary card__submit" :disabled="loading" @click="handleLogin">
            {{ loading ? '处理中…' : '登录 / 自动开通会员' }}
          </button>

          <div class="card__alt">
            <span>还没买过？</span>
            <router-link to="/patterns">先逛花型库 →</router-link>
          </div>

          <p class="card__legal">
            建议用<strong>邮箱</strong>注册，忘记密码时找回更快；登录后到「资料」绑定手机号，核对身份更省事。
          </p>
        </template>
      </section>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { useUserStore } from '@/stores/user'
import { resetPasswordByOrder, sendEmailCode, resetPasswordByEmail, sendSmsCode, resetPasswordBySms, getSmsStatus } from '@/api/auth'

const router = useRouter()
const userStore = useUserStore()

const resetVisible = ref(false)
const resetLoading = ref(false)
const resetMode = ref('order')
const resetFormRef = ref(null)
const resetForm = reactive({ account: '', order_no: '', new_password: '' })
const resetRules = {
  account: [{ required: true, message: '请输入下单时的手机号或邮箱', trigger: 'blur' }],
  order_no: [{ required: true, message: '请输入任意一笔订单号', trigger: 'blur' }],
  new_password: [
    { required: true, message: '请设置新密码', trigger: 'blur' },
    { min: 6, max: 64, message: '密码 6-64 位', trigger: 'blur' },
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
    { required: true, message: '请输入账号绑定的邮箱', trigger: 'blur' },
    { type: 'email', message: '邮箱格式不正确', trigger: 'blur' },
  ],
  code: [
    { required: true, message: '请输入验证码', trigger: 'blur' },
    { len: 6, message: '验证码是 6 位数字', trigger: 'blur' },
  ],
  new_password: [
    { required: true, message: '请设置新密码', trigger: 'blur' },
    { min: 6, max: 64, message: '密码 6-64 位', trigger: 'blur' },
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
    { required: true, message: '请输入会员手机号', trigger: 'blur' },
    { pattern: /^1[3-9]\d{9}$/, message: '手机号应为 11 位数字', trigger: 'blur' },
  ],
  code: [
    { required: true, message: '请输入验证码', trigger: 'blur' },
    { len: 6, message: '验证码是 6 位数字', trigger: 'blur' },
  ],
  new_password: [
    { required: true, message: '请设置新密码', trigger: 'blur' },
    { min: 6, max: 64, message: '密码 6-64 位', trigger: 'blur' },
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
    ElMessage.warning('先填对手机号再点获取验证码')
    return
  }
  smsSending.value = true
  try {
    const res = await sendSmsCode({ mobile })
    ElMessage.success(res?.message || '验证码已发出，请查收短信')
    startSmsCountdown()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || '发送失败')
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
      ElMessage.success('密码已重置，请用新密码登录')
      loginForm.account = String(smsForm.mobile).replace(/\D/g, '')
      loginForm.password = ''
      resetVisible.value = false
      smsForm.code = ''
      smsForm.new_password = ''
      tab.value = 'pwd'
    } catch (e) {
      ElMessage.error(e?.response?.data?.message || e.message || '重置失败，请核对手机号和验证码')
    } finally {
      smsLoading.value = false
    }
  })
}

const sendCode = async () => {
  const email = String(emailForm.email || '').trim()
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    ElMessage.warning('先填对邮箱再点获取验证码')
    return
  }
  codeSending.value = true
  try {
    const res = await sendEmailCode({ email })
    ElMessage.success(res?.message || '验证码已发出，请查收')
    startCountdown()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || '发送失败')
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
      ElMessage.success('密码已重置，请用新密码登录')
      loginForm.account = String(emailForm.email).trim()
      loginForm.password = ''
      resetVisible.value = false
      emailForm.code = ''
      emailForm.new_password = ''
      tab.value = 'pwd'
    } catch (e) {
      ElMessage.error(e?.response?.data?.message || e.message || '重置失败，请核对邮箱和验证码')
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
    { required: true, message: '请输入下单时填的手机号', trigger: 'blur' },
    { pattern: /^1\d{10}$/, message: '手机号应为 11 位数字', trigger: 'blur' },
  ],
  order_no: [{ required: true, message: '请输入任意一笔订单号', trigger: 'blur' }],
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
      ElMessage.success('登录成功，已为你归拢历史订单')
      router.push('/orders')
    } catch (e) {
      ElMessage.error(e.message || '订单号与手机号不匹配')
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
    { required: true, message: '请输入手机号或邮箱', trigger: 'blur' },
    {
      validator: (rule, value, cb) => {
        const v = String(value || '').trim()
        const isMobile = /^1[3-9]\d{9}$/.test(v)
        const isEmail = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)
        cb(isMobile || isEmail ? undefined : new Error('请输入正确的手机号或邮箱'))
      },
      trigger: 'blur',
    },
  ],
  password: [
    { required: true, message: '请设置或输入密码', trigger: 'blur' },
    { min: 6, max: 64, message: '密码 6-64 位', trigger: 'blur' },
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
      '① 报<strong>下单账号（手机号或邮箱）</strong> + <strong>任意一笔订单号</strong>，客服核对后当场重置。<br/>' +
      '② 客服电话 <strong>0532-85501573</strong>，工作时间 9:00-18:00。<br/>' +
      '③ 建议以后用<strong>邮箱</strong>下单，忘记密码时更容易找回；登录后到「会员中心」绑定邮箱/手机号。' +
      '</div>',
    '找客服重置密码',
    { dangerouslyUseHTMLString: true, confirmButtonText: '知道了' }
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
      ElMessage.success('密码已重置，请用新密码登录')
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
        ElMessage.success('欢迎加入，已为你自动开通会员')
      } else {
        ElMessage.success('登录成功')
      }
      router.push('/user')
    } catch (e) {
      ElMessage.error(e.message || '登录失败')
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
