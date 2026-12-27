<template>
  <div class="page">
    <el-alert type="info" :closable="false" show-icon class="tip">
      <template #title>三步弄好发件邮箱</template>
      <div class="tip__body">
        1. <b>QQ 邮箱</b>：邮箱网页版「设置 → 账号」里开启 IMAP/SMTP 服务，拿到一串 16 位<b>授权码</b>（不是 QQ 密码）。<br>
        2. <b>tllos.com 企业邮箱</b>：在腾讯企业邮后台给 <code>service@tllos.com</code> 开「客户端专用密码」，用它当授权码。<br>
        3. 下面把服务器、账号、授权码、发件邮箱填好 → 点<b>保存</b> → 点<b>发测试邮件</b>，能收到就算通了。
      </div>
    </el-alert>

    <el-card shadow="never">
      <template #header>
        <div class="hd">
          <span>邮件配置（SMTP）</span>
          <el-tag :type="configured ? 'success' : 'info'" size="small" effect="dark">
            {{ configured ? '已配置，可发信' : '未配置' }}
          </el-tag>
        </div>
      </template>

      <el-form :model="form" label-width="130px" class="form" v-loading="loading">
        <el-form-item label="启用邮件">
          <el-switch v-model="form.enabled" active-value="1" inactive-value="0" />
          <span class="hint">关掉后系统不发任何邮件，忘记密码只能找客服</span>
        </el-form-item>

        <el-form-item label="付款后发图到邮箱">
          <el-switch v-model="form.send_pattern_on_paid" active-value="1" inactive-value="0" />
          <span class="hint">买家付款成功即把 BMP 附件发到其绑定邮箱（没绑邮箱的不发）；图案多或体积大时改发下载链接</span>
        </el-form-item>

        <el-form-item label="快速填充">
          <el-button v-for="p in presets" :key="p.key" size="small" plain @click="applyPreset(p)">{{ p.name }}</el-button>
          <span class="hint">只帮你填服务器和端口，账号和授权码仍要自己填</span>
        </el-form-item>

        <el-divider content-position="left">发信服务器</el-divider>

        <el-form-item label="SMTP 服务器" required>
          <el-input v-model="form.host" placeholder="smtp.qq.com" style="max-width:320px" />
        </el-form-item>

        <el-form-item label="端口 / 加密" required>
          <el-input v-model="form.port" style="width:120px" />
          <el-select v-model="form.encryption" style="width:150px;margin-left:10px">
            <el-option label="SSL（常用 465）" value="ssl" />
            <el-option label="TLS（常用 587）" value="tls" />
            <el-option label="不加密（25）" value="none" />
          </el-select>
          <span class="hint">QQ / 163 / 腾讯企业邮都用 SSL + 465</span>
        </el-form-item>

        <el-divider content-position="left">账号与授权</el-divider>

        <el-form-item label="SMTP 账号" required>
          <el-input v-model="form.username" placeholder="service@tllos.com" style="max-width:320px" />
        </el-form-item>

        <el-form-item label="授权码">
          <el-input
            v-model="form.password"
            type="password"
            show-password
            style="max-width:320px"
            :placeholder="passwordSet ? '已设置，留空表示不修改' : '邮箱后台拿到的授权码 / 客户端专用密码'"
          />
          <span class="hint">{{ passwordSet ? '出于安全不回显，要改就重填一次' : '不是邮箱登录密码' }}</span>
        </el-form-item>

        <el-divider content-position="left">发件身份</el-divider>

        <el-form-item label="发件邮箱" required>
          <el-input v-model="form.from_address" placeholder="service@tllos.com" style="max-width:320px" />
          <el-button link type="primary" class="same" @click="form.from_address = form.username">同 SMTP 账号</el-button>
        </el-form-item>

        <el-form-item label="发件人名称">
          <el-input v-model="form.from_name" placeholder="TLLOS 花型库" style="max-width:320px" />
          <span class="hint">收件人看到的发件人</span>
        </el-form-item>

        <el-form-item>
          <el-button type="primary" :loading="saving" @click="save">保存配置</el-button>
          <el-button :disabled="!configured" @click="testVisible = true">发测试邮件</el-button>
        </el-form-item>
      </el-form>
    </el-card>

    <el-dialog v-model="testVisible" title="发送测试邮件" width="440px">
      <el-form label-width="90px">
        <el-form-item label="收件邮箱">
          <el-input v-model="testTo" placeholder="填你自己的邮箱，收到即通" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="testVisible = false">取消</el-button>
        <el-button type="primary" :loading="testing" @click="sendTest">发送</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import request from '@/utils/request'

const loading = ref(false)
const saving = ref(false)
const testing = ref(false)
const configured = ref(false)
const passwordSet = ref(false)
const presets = ref([])
const testVisible = ref(false)
const testTo = ref('')

const form = reactive({
  enabled: '1',
  host: '',
  port: '465',
  encryption: 'ssl',
  username: '',
  password: '',
  from_address: '',
  send_pattern_on_paid: '1',
  from_name: 'TLLOS 花型库'
})

const load = async () => {
  loading.value = true
  try {
    const res = await request({ url: '/admin/mail-config' })
    const d = res.data || {}
    if (d.config) Object.assign(form, d.config)
    form.password = ''
    passwordSet.value = !!d.password_set
    configured.value = !!d.configured
    presets.value = d.presets || []
  } finally {
    loading.value = false
  }
}

const applyPreset = (p) => {
  form.host = p.host
  form.port = String(p.port)
  form.encryption = p.encryption
}

const save = async () => {
  if (!form.host || !form.username || !form.from_address) {
    ElMessage.warning('SMTP 服务器、SMTP 账号、发件邮箱三项必填')
    return
  }
  saving.value = true
  try {
    const res = await request({ url: '/admin/mail-config', method: 'put', data: { ...form } })
    configured.value = !!(res.data && res.data.configured)
    if (form.password) passwordSet.value = true
    form.password = ''
    ElMessage.success('已保存，立即生效')
  } finally {
    saving.value = false
  }
}

const sendTest = async () => {
  if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(testTo.value)) {
    ElMessage.warning('收件邮箱格式不对')
    return
  }
  testing.value = true
  try {
    const res = await request({ url: '/admin/mail-config/test', method: 'post', data: { to: testTo.value } })
    ElMessage.success(res.message || '已发送，去查收')
    testVisible.value = false
  } finally {
    testing.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.page { padding: 16px; }
.tip { margin-bottom: 14px; }
.tip__body { line-height: 1.9; font-size: 13px; }
.tip__body code { background: #f2f3f5; padding: 1px 5px; border-radius: 3px; }
.hd { display: flex; justify-content: space-between; align-items: center; font-weight: 600; }
.form { max-width: 900px; }
.hint { color: #909399; font-size: 12px; margin-left: 10px; }
.same { margin-left: 10px; }
</style>
