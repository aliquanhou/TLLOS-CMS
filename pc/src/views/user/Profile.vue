<template>
  <div class="pf">
    <div class="pt-container pf__wrap">
      <nav class="pf__crumb">
        <router-link to="/user">{{ $t('common.user') }}</router-link>
        <span>/</span>
        <span class="current">{{ $t('pf.crumb') }}</span>
      </nav>

      <div class="pf__head">
        <h1>{{ $t('pf.title') }}</h1>
        <p>{{ $t('pf.desc') }}</p>
      </div>

      <section class="card">
        <div class="field" v-if="profileForm.phone">
          <label>{{ $t('profile.phone') }}</label>
          <div class="field__row">
            <input :value="maskMobile(profileForm.phone)" disabled />
            <span class="field__tag">{{ $t('pf.bound') }}</span>
          </div>
          <p class="field__hint">{{ $t('pf.mobileHint') }}</p>
        </div>

        <!-- 邮箱注册的会员：用一笔该手机号名下的订单号自证后绑定 -->
        <div class="field" v-else>
          <label>{{ $t('pf.bindMobile') }}</label>
          <div class="field__row">
            <input v-model="bindForm.mobile" :placeholder="$t('pf.mobilePh')" maxlength="11" inputmode="numeric" />
          </div>
          <div class="field__row" style="margin-top:8px">
            <input v-model="bindForm.order_no" :placeholder="$t('pf.orderNoPh')" maxlength="64" />
          </div>
          <p class="field__hint">
            {{ $t('pf.mobileIntro') }}
          </p>
          <button class="pt-btn pt-btn--ghost bind__btn" :disabled="binding" @click="doBindMobile">
            {{ binding ? t('pf.binding') : t('pf.bindMobile') }}
          </button>
        </div>

        <div class="field">
          <label>{{ $t('profile.nickname') }}</label>
          <input v-model="profileForm.nickname" :placeholder="$t('pf.nicknamePh')" maxlength="20" />
        </div>

        <div class="field">
          <label>{{ $t('profile.email') }}</label>
          <div v-if="profileForm.email" class="field__row">
            <input :value="profileForm.email" disabled />
            <span class="field__tag">{{ $t('pf.bound') }}</span>
          </div>
          <template v-else>
            <div class="field__row">
              <input v-model="emailForm.email" :placeholder="$t('pf.emailPh')" maxlength="60" />
            </div>
            <div class="field__row" style="margin-top:8px">
              <input v-model="emailForm.password" type="password" :placeholder="$t('pf.pwdConfirmPh')" maxlength="64" autocomplete="current-password" />
            </div>
            <p class="field__hint">
              {{ $t('pf.emailIntro') }}
            </p>
            <button class="pt-btn pt-btn--ghost bind__btn" :disabled="bindingEmail" @click="doBindEmail">
              {{ bindingEmail ? t('pf.binding') : t('pf.bindEmail') }}
            </button>
          </template>
        </div>

        <div class="field field--row">
          <div>
            <label>{{ $t('profile.gender') }}</label>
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
          {{ saving ? t('pf.saving') : t('pf.save') }}
        </button>
      </section>

      <section class="card card--pwd">
        <h3 class="card__title">{{ $t('profile.changePassword') }}</h3>
        <div class="field">
          <label>{{ $t('pf.oldPwd') }}</label>
          <input v-model="pwdForm.old_password" type="password" :placeholder="$t('pf.oldPwdPh')" maxlength="64" autocomplete="current-password" />
        </div>
        <div class="field">
          <label>{{ $t('pf.newPwd') }}</label>
          <input v-model="pwdForm.new_password" type="password" :placeholder="$t('pf.newPwdPh')" maxlength="64" autocomplete="new-password" />
        </div>
        <div class="field">
          <label>{{ $t('pf.confirmPwd') }}</label>
          <input v-model="pwdForm.confirm" type="password" :placeholder="$t('pf.confirmPh')" maxlength="64" autocomplete="new-password" />
        </div>
        <button class="pt-btn pt-btn--primary card__save" :disabled="pwdSaving" @click="savePassword">
          {{ pwdSaving ? t('pf.submitting') : t('pf.updatePwd') }}
        </button>
      </section>

      <section class="tips">
        <b>{{ $t('pf.dataTitle') }}</b>
        <p>
          {{ $t('pf.dataDesc') }}
          <router-link to="/agreement/privacy">{{ $t('pf.privacy') }}</router-link>
        </p>
      </section>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage } from 'element-plus'
import { getProfile, updateProfile, changePassword, bindMobile, bindEmail } from '@/api/auth'
import { useUserStore } from '@/stores/user'

const userStore = useUserStore()
const { t } = useI18n()
const saving = ref(false)

const genders = [
  { value: 0, label: t('pf.genderNone') },
  { value: 1, label: t('pf.genderM') },
  { value: 2, label: t('pf.genderF') },
]

const profileForm = ref({ nickname: '', phone: '', email: '', gender: 0 })

const maskMobile = (m) => {
  const s = String(m || '')
  return /^\d{11}$/.test(s) ? s.slice(0, 3) + '****' + s.slice(-4) : (s || t('pf.notBound'))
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
    ElMessage.success(t('pf.saved'))
    loadUserInfo()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || t('pf.eSave'))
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
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) { ElMessage.warning(t('pf.wEmail')); return }
  if (!pw) { ElMessage.warning(t('pf.wPwdConfirm')); return }
  bindingEmail.value = true
  try {
    await bindEmail({ email: em, password: pw })
    ElMessage.success(t('pf.sEmailBound'))
    emailForm.value = { email: '', password: '' }
    loadUserInfo()
    userStore.fetchProfile().catch(() => {})
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || t('pf.eBind'))
  } finally {
    bindingEmail.value = false
  }
}

const doBindMobile = async () => {
  const m = String(bindForm.value.mobile || '').trim()
  const on = String(bindForm.value.order_no || '').trim()
  if (!/^1[3-9]\d{9}$/.test(m)) { ElMessage.warning(t('pf.wMobile')); return }
  if (!on) { ElMessage.warning(t('pf.wOrderNeeded')); return }
  binding.value = true
  try {
    await bindMobile({ mobile: m, order_no: on })
    ElMessage.success(t('pf.sMobileBound'))
    bindForm.value = { mobile: '', order_no: '' }
    loadUserInfo()
    userStore.fetchProfile().catch(() => {})
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || t('pf.eBind'))
  } finally {
    binding.value = false
  }
}

/* 修改密码 */
const pwdForm = ref({ old_password: '', new_password: '', confirm: '' })
const pwdSaving = ref(false)

const savePassword = async () => {
  if (!pwdForm.value.old_password) { ElMessage.warning(t('pf.wOldPwd')); return }
  if (String(pwdForm.value.new_password || '').length < 6) { ElMessage.warning(t('pf.wNewLen')); return }
  if (pwdForm.value.new_password !== pwdForm.value.confirm) { ElMessage.warning(t('pf.wMismatch')); return }
  pwdSaving.value = true
  try {
    await changePassword({
      old_password: pwdForm.value.old_password,
      new_password: pwdForm.value.new_password,
    })
    ElMessage.success(t('pf.sPwdUpdated'))
    pwdForm.value = { old_password: '', new_password: '', confirm: '' }
    setTimeout(async () => {
      try { await userStore.logout() } catch (e) {}
      window.location.href = import.meta.env.BASE_URL + 'login'
    }, 900)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || e.message || t('pf.eChange'))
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
