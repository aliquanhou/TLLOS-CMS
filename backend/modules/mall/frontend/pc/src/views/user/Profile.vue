<template>
  <div class="pf">
    <div class="pt-container pf__wrap">
      <nav class="pf__crumb">
        <router-link to="/user">我的</router-link>
        <span>/</span>
        <span class="current">资料</span>
      </nav>

      <div class="pf__head">
        <h1>账号资料</h1>
        <p>邮箱用于自助找回密码，手机号用于核对身份。两个都填上，以后出问题找回最快。</p>
      </div>

      <section class="card">
        <div class="field" v-if="profileForm.phone">
          <label>手机号</label>
          <div class="field__row">
            <input :value="maskMobile(profileForm.phone)" disabled />
            <span class="field__tag">已绑定</span>
          </div>
          <p class="field__hint">如需更换手机号，请联系客服 0532-85501573 人工核实后处理。</p>
        </div>

        <!-- 邮箱注册的会员：用一笔该手机号名下的订单号自证后绑定 -->
        <div class="field" v-else>
          <label>绑定手机号</label>
          <div class="field__row">
            <input v-model="bindForm.mobile" placeholder="常用手机号" maxlength="11" inputmode="numeric" />
          </div>
          <div class="field__row" style="margin-top:8px">
            <input v-model="bindForm.order_no" placeholder="该手机号下任意一笔订单号" maxlength="64" />
          </div>
          <p class="field__hint">
            没有短信验证，改用订单自证：填一笔<b>用这个手机号下过的订单号</b>即可绑定。绑定后该号码下的历史订单会一起归到你名下。
          </p>
          <button class="pt-btn pt-btn--ghost bind__btn" :disabled="binding" @click="doBindMobile">
            {{ binding ? '绑定中…' : '绑定手机号' }}
          </button>
        </div>

        <div class="field">
          <label>昵称</label>
          <input v-model="profileForm.nickname" placeholder="给自己起个名字（选填）" maxlength="20" />
        </div>

        <div class="field">
          <label>邮箱</label>
          <div v-if="profileForm.email" class="field__row">
            <input :value="profileForm.email" disabled />
            <span class="field__tag">已绑定</span>
          </div>
          <template v-else>
            <div class="field__row">
              <input v-model="emailForm.email" placeholder="常用邮箱，如 name@example.com" maxlength="60" />
            </div>
            <div class="field__row" style="margin-top:8px">
              <input v-model="emailForm.password" type="password" placeholder="当前登录密码（确认身份）" maxlength="64" autocomplete="current-password" />
            </div>
            <p class="field__hint">
              绑定后可以用邮箱登录，忘记密码时也更好找回。手机号注册的账号特别建议绑一个。
            </p>
            <button class="pt-btn pt-btn--ghost bind__btn" :disabled="bindingEmail" @click="doBindEmail">
              {{ bindingEmail ? '绑定中…' : '绑定邮箱' }}
            </button>
          </template>
        </div>

        <div class="field field--row">
          <div>
            <label>性别</label>
            <div class="seg">
              <button
                v-for="g in genders"
                :key="g.value"
                class="seg__item"
                :class="{ on: profileForm.gender === g.value }"
                @click="profileForm.gender = g.value"
              >{{ g.label }}</button>
            </div>
          </div>
        </div>

        <button class="pt-btn pt-btn--primary card__save" :disabled="saving" @click="saveProfile">
          {{ saving ? '保存中…' : '保存资料' }}
        </button>
      </section>

      <section class="card card--pwd">
        <h3 class="card__title">修改密码</h3>
        <div class="field">
          <label>当前密码</label>
          <input v-model="pwdForm.old_password" type="password" placeholder="输入现在的密码" maxlength="64" autocomplete="current-password" />
        </div>
        <div class="field">
          <label>新密码</label>
          <input v-model="pwdForm.new_password" type="password" placeholder="至少 6 位" maxlength="64" autocomplete="new-password" />
        </div>
        <div class="field">
          <label>确认新密码</label>
          <input v-model="pwdForm.confirm" type="password" placeholder="再输入一次" maxlength="64" autocomplete="new-password" />
        </div>
        <button class="pt-btn pt-btn--primary card__save" :disabled="pwdSaving" @click="savePassword">
          {{ pwdSaving ? '提交中…' : '更新密码' }}
        </button>
      </section>

      <section class="tips">
        <b>关于你的数据</b>
        <p>
          本站只保存下单手机号、订单与发货记录，用于关联你买过的图案。
          不收集收货地址（不发货），不做用户画像，不发送营销短信。
          <router-link to="/agreement/privacy">查看隐私政策 →</router-link>
        </p>
      </section>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getProfile, updateProfile, changePassword, bindMobile, bindEmail } from '@/api/auth'
import { useUserStore } from '@/stores/user'

const userStore = useUserStore()
const saving = ref(false)

const genders = [
  { value: 0, label: '不填' },
  { value: 1, label: '男' },
  { value: 2, label: '女' },
]

const profileForm = ref({ nickname: '', phone: '', email: '', gender: 0 })

const maskMobile = (m) => {
  const s = String(m || '')
  return /^\d{11}$/.test(s) ? s.slice(0, 3) + '****' + s.slice(-4) : (s || '未绑定')
}

const loadUserInfo = async () => {
  try {
    if (userStore.userInfo) {
      const u = userStore.userInfo
      profileForm.value = {
        nickname: u.nickname || '',
        phone: u.mobile || u.phone || '',
        email: u.email || '',
        gender: Number(u.gender || 0),
      }
    }
    const res = await getProfile()
    const d = res.data || res
    if (d) {
      profileForm.value = {
        nickname: d.nickname || profileForm.value.nickname,
        phone: d.mobile || d.phone || profileForm.value.phone,
        email: d.email || '',
        gender: Number(d.gender || 0),
      }
    }
  } catch (e) { /* 静默 */ }
}

const saveProfile = async () => {
  saving.value = true
  try {
    await updateProfile({
      nickname: profileForm.value.nickname,
      gender: profileForm.value.gender,
    })
    ElMessage.success('已保存')
    loadUserInfo()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || '保存失败')
  } finally {
    saving.value = false
  }
}

onMounted(loadUserInfo)

/* 绑定手机号（邮箱注册的会员） */
const bindForm = ref({ mobile: '', order_no: '' })
const binding = ref(false)

/* 绑定邮箱（手机注册的会员） */
const emailForm = ref({ email: '', password: '' })
const bindingEmail = ref(false)

const doBindEmail = async () => {
  const em = String(emailForm.value.email || '').trim()
  const pw = String(emailForm.value.password || '')
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) { ElMessage.warning('请输入正确的邮箱'); return }
  if (!pw) { ElMessage.warning('请输入当前登录密码确认身份'); return }
  bindingEmail.value = true
  try {
    await bindEmail({ email: em, password: pw })
    ElMessage.success('邮箱已绑定，以后可用邮箱登录')
    emailForm.value = { email: '', password: '' }
    loadUserInfo()
    userStore.fetchProfile().catch(() => {})
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || '绑定失败')
  } finally {
    bindingEmail.value = false
  }
}

const doBindMobile = async () => {
  const m = String(bindForm.value.mobile || '').trim()
  const on = String(bindForm.value.order_no || '').trim()
  if (!/^1[3-9]\d{9}$/.test(m)) { ElMessage.warning('请输入正确的手机号'); return }
  if (!on) { ElMessage.warning('请填一笔该手机号下过的订单号'); return }
  binding.value = true
  try {
    await bindMobile({ mobile: m, order_no: on })
    ElMessage.success('手机号已绑定')
    bindForm.value = { mobile: '', order_no: '' }
    loadUserInfo()
    userStore.fetchProfile().catch(() => {})
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || '绑定失败')
  } finally {
    binding.value = false
  }
}

/* 修改密码 */
const pwdForm = ref({ old_password: '', new_password: '', confirm: '' })
const pwdSaving = ref(false)

const savePassword = async () => {
  if (!pwdForm.value.old_password) { ElMessage.warning('请输入当前密码'); return }
  if (String(pwdForm.value.new_password || '').length < 6) { ElMessage.warning('新密码至少 6 位'); return }
  if (pwdForm.value.new_password !== pwdForm.value.confirm) { ElMessage.warning('两次输入的新密码不一致'); return }
  pwdSaving.value = true
  try {
    await changePassword({
      old_password: pwdForm.value.old_password,
      new_password: pwdForm.value.new_password,
    })
    ElMessage.success('密码已更新，请重新登录')
    pwdForm.value = { old_password: '', new_password: '', confirm: '' }
    setTimeout(async () => {
      try { await userStore.logout() } catch (e) {}
      window.location.href = import.meta.env.BASE_URL + 'login'
    }, 900)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || '修改失败')
  } finally {
    pwdSaving.value = false
  }
}
</script>

<style scoped>
.pf { padding-bottom: 60px; }
.pf__wrap { max-width: 680px; }
.pf__crumb {
  display: flex; align-items: center; gap: 8px;
  padding: 18px 0 0; font-size: 12.5px; color: var(--pt-muted, #9a978f);
}
.pf__crumb a { color: var(--pt-sub, #5c6068); text-decoration: none; }
.pf__crumb .current { color: var(--pt-text, #1a1d24); }

.pf__head { padding: 18px 0 20px; }
.pf__head h1 { margin: 0 0 6px; font-size: 22px; font-weight: 800; letter-spacing: -.02em; }
.pf__head p { margin: 0; font-size: 12.5px; color: var(--pt-sub, #5c6068); }

.card {
  background: #fff; border: 1px solid var(--pt-line, #e8e5dd);
  border-radius: var(--pt-r-md, 12px); padding: 22px;
}
.field { margin-bottom: 18px; }
.field label {
  display: block; font-size: 12.5px; font-weight: 600;
  color: var(--pt-text, #1a1d24); margin-bottom: 8px;
}
.field input {
  width: 100%; height: 44px; box-sizing: border-box;
  padding: 0 13px; border-radius: 10px;
  border: 1px solid var(--pt-line-strong, #d5d1c7);
  background: var(--pt-paper, #f7f6f2);
  font-size: 14px; color: var(--pt-text, #1a1d24); outline: 0;
  transition: .15s;
}
.field input:focus { border-color: var(--pt-accent, #0f9d75); background: #fff; }
.field input:disabled { color: var(--pt-muted, #9a978f); cursor: not-allowed; }
.field__row { display: flex; align-items: center; gap: 10px; }
.field__row input { flex: 1; }
.field__tag {
  flex-shrink: 0; font-size: 11px; padding: 3px 9px; border-radius: 999px;
  background: var(--pt-paper, #f7f6f2); color: var(--pt-muted, #9a978f);
}
.field__hint { margin: 8px 0 0; font-size: 11.5px; line-height: 1.7; color: var(--pt-muted, #9a978f); }

.seg { display: inline-flex; gap: 6px; }
.seg__item {
  height: 34px; padding: 0 18px; border-radius: 999px;
  border: 1px solid var(--pt-line, #e8e5dd); background: #fff;
  font-size: 12.5px; color: var(--pt-sub, #5c6068); cursor: pointer;
  transition: .15s;
}
.seg__item.on {
  background: var(--pt-ink, #101319); border-color: var(--pt-ink, #101319);
  color: #fff; font-weight: 600;
}

.card__save { width: 100%; height: 48px; font-size: 15px; font-weight: 700; margin-top: 4px; }

.bind__btn { width: 100%; height: 42px; margin-top: 10px; font-size: 13.5px; font-weight: 600; }
.bind__btn:disabled { opacity: .55; cursor: not-allowed; }

.card--pwd { margin-top: 14px; }
.card__title {
  margin: 0 0 16px; font-size: 14.5px; font-weight: 700;
  color: var(--pt-text, #1a1d24); letter-spacing: -.01em;
}

.tips {
  margin-top: 14px; padding: 16px 18px;
  background: var(--pt-paper, #f7f6f2);
  border-radius: var(--pt-r-md, 12px);
}
.tips b { display: block; font-size: 12.5px; font-weight: 700; margin-bottom: 6px; }
.tips p { margin: 0; font-size: 11.5px; line-height: 1.85; color: var(--pt-sub, #5c6068); }
.tips a { color: var(--pt-accent-dark, #0b7a5b); text-decoration: none; }

@media (max-width: 768px) {
  .pf__head h1 { font-size: 19px; }
  .card { padding: 16px; }
}
</style>
