<template>
  <div class="login-page">
    <div class="login-box">
      <div class="login-left">
        <h1>{{ t('login.title') }}</h1>
        <p>{{ t('login.subtitle') }}</p>
        <div class="features">
          <div class="feature-item"><el-icon><Check /></el-icon><span>Laravel 11 + Vue3 全新架构</span></div>
          <div class="feature-item"><el-icon><Check /></el-icon><span>17大模块 · 多商户商城</span></div>
          <div class="feature-item"><el-icon><Check /></el-icon><span>H5 + 小程序 + Flutter APK</span></div>
        </div>
      </div>
      <div class="login-right">
        <h2>{{ t('login.submit') }}</h2>
        <el-form ref="formRef" :model="form" :rules="rules" @keyup.enter="handleLogin">
          <el-form-item prop="username">
            <el-input v-model="form.username" :placeholder="t('login.usernamePlaceholder')" size="large" :prefix-icon="User" />
          </el-form-item>
          <el-form-item prop="password">
            <el-input v-model="form.password" type="password" :placeholder="t('login.passwordPlaceholder')" size="large" :prefix-icon="Lock" show-password />
          </el-form-item>
          <el-form-item>
            <el-checkbox v-model="form.remember">{{ t('login.remember') }}</el-checkbox>
            <el-dropdown @command="switchLang" style="float:right">
              <span style="cursor:pointer;color:#409eff">{{ currentNative }}</span>
              <template #dropdown>
                <el-dropdown-menu>
                  <el-dropdown-item v-for="l in langList" :key="l.code" :command="l.code">{{ l.native }}</el-dropdown-item>
                </el-dropdown-menu>
              </template>
            </el-dropdown>
          </el-form-item>
          <el-button type="primary" size="large" class="login-btn" :loading="loading" @click="handleLogin">{{ t('login.submit') }}</el-button>
        </el-form>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ElMessage } from 'element-plus'
import { User, Lock } from '@element-plus/icons-vue'
import { useUserStore } from '@/stores/user'
import { useAppStore } from '@/stores/app'

const router = useRouter()
const { t, locale } = useI18n()
const userStore = useUserStore()
const appStore = useAppStore()
const formRef = ref()
const loading = ref(false)
const form = reactive({ username: '', password: '', remember: false })

// 登录页也要能切到所有已启用语言：列表来自站点语言设置，不写死中英两种
const langList = ref([
  { code: 'zh', native: '简体中文' },
  { code: 'en', native: 'English' }
])
const currentNative = computed(() => {
  const hit = langList.value.find((l) => l.code === (appStore.locale || 'zh'))
  return hit ? hit.native : appStore.locale
})
onMounted(async () => {
  try {
    // 登录页未登录，走公开的站点语言接口，只列已启用的语言
    const res = await fetch('/api/v1/site/i18n', { headers: { Accept: 'application/json' }, cache: 'no-cache' })
    const json = await res.json()
    const list = (json?.data?.supported || []).filter((l) => l && l.enabled)
    if (list.length) {
      langList.value = list.map((l) => ({
        code: String(l.code || ''),
        native: String(l.native || l.name || l.code || '')
      })).filter((l) => l.code)
    }
  } catch (e) {}
})
const rules = {
  username: [{ required: true, message: '请输入管理员账号', trigger: 'blur' }],
  password: [{ required: true, message: '请输入密码', trigger: 'blur' }]
}

async function handleLogin() {
  await formRef.value.validate()
  loading.value = true
  try {
    await userStore.login(form)
    ElMessage.success(t('login.loginSuccess'))
    router.push('/')
  } catch (e) {} finally { loading.value = false }
}

function switchLang(cmd) {
  if (!cmd || cmd === appStore.locale) return
  appStore.setLocale(cmd)
  locale.value = cmd
  // Element Plus 的组件语言在启动时注入，切换后重载一次，整页才会彻底换过来
  setTimeout(() => location.reload(), 120)
}
</script>

<style scoped>
.login-page { height: 100vh; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
.login-box { width: 860px; height: 520px; background: #fff; border-radius: 12px; box-shadow: 0 20px 60px rgba(0,0,0,.3); display: flex; overflow: hidden; }
.login-left { flex: 1; background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%); color: #fff; padding: 50px 40px; display: flex; flex-direction: column; justify-content: center; }
.login-left h1 { font-size: 32px; margin-bottom: 12px; }
.login-left p { color: #a0aec0; margin-bottom: 40px; }
.features { display: flex; flex-direction: column; gap: 16px; }
.feature-item { display: flex; align-items: center; gap: 10px; color: #cbd5e0; font-size: 14px; }
.feature-item .el-icon { color: #48bb78; }
.login-right { flex: 1; padding: 50px 40px; display: flex; flex-direction: column; justify-content: center; }
.login-right h2 { font-size: 24px; margin-bottom: 30px; color: #1a202c; }
.login-btn { width: 100%; margin-top: 10px; }
</style>
