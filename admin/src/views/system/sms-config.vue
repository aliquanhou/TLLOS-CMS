<template>
  <div class="sms-page">
    <el-card shadow="never" class="mb">
      <div class="state">
        <div class="state__main">
          <span class="dot" :class="state.enabled ? 'dot--on' : 'dot--off'"></span>
          <strong>{{ state.enabled ? '短信通道已开通' : '短信通道未开通' }}</strong>
          <span class="state__msg">{{ state.message }}</span>
        </div>
        <div v-if="state.enabled" class="state__meta">
          当前通道：{{ state.gateway_name }} · 签名 {{ state.sign_name || '—' }} · 模板 {{ state.template || '—' }}
        </div>
      </div>
      <el-alert
        v-if="!state.enabled"
        class="tip"
        type="info"
        :closable="false"
        show-icon
        title="未开通时前台不会报错：忘记密码仍可用「订单号 + 新密码」，手机验证码入口会提示联系客服。填好下面配置保存即生效，不用改服务器、不用重启。"
      />
    </el-card>

    <el-card shadow="never" class="mb">
      <template #header>
        <div class="card-head">
          <span>通道配置</span>
          <div>
            <el-button size="small" @click="loadStatus">刷新状态</el-button>
            <el-button size="small" type="primary" :loading="saving" @click="save">保存并生效</el-button>
          </div>
        </div>
      </template>

      <el-form :model="form" label-width="150px" class="form">
        <el-form-item label="短信服务商">
          <el-select v-model="form.gateway" style="width: 240px" @change="onGatewayChange">
            <el-option v-for="(label, key) in gateways" :key="key" :label="label" :value="key" />
          </el-select>
        </el-form-item>

        <el-form-item :label="labels.name">
          <el-input v-model="form.name" :placeholder="placeholders.name" style="width: 420px" />
        </el-form-item>

        <el-form-item :label="labels.accessKey">
          <el-input v-model="form.access_key" :placeholder="placeholders.accessKey" style="width: 420px" />
        </el-form-item>

        <el-form-item :label="labels.secretKey">
          <el-input
            v-model="form.secret_key"
            type="password"
            show-password
            :placeholder="placeholders.secretKey"
            style="width: 420px"
          />
          <div class="field-hint">留空表示不修改已保存的密钥。</div>
        </el-form-item>

        <el-form-item label="短信签名">
          <el-input v-model="form.sign_name" placeholder="短信后台审核通过的签名，如：福多多针织" style="width: 420px" />
        </el-form-item>

        <el-form-item label="模板 ID">
          <el-input v-model="form.template_code" placeholder="验证码模板 ID，如 SMS_123456789" style="width: 420px" />
        </el-form-item>

        <el-form-item label="模板变量名">
          <el-input v-model="extra.var" placeholder="code" style="width: 180px" />
          <div class="field-hint">模板里验证码变量叫什么就填什么，默认 <code>code</code>（即 ${code}）。</div>
        </el-form-item>

        <el-form-item v-if="form.gateway === 'tencent'" label="区域 Region">
          <el-input v-model="extra.region" placeholder="ap-guangzhou" style="width: 180px" />
        </el-form-item>

        <el-form-item label="启用">
          <el-switch v-model="form.status" :active-value="1" :inactive-value="0" />
          <span class="field-hint" style="margin-left: 10px">同一时间只生效一条启用配置</span>
        </el-form-item>
      </el-form>
    </el-card>

    <el-card shadow="never" class="mb">
      <template #header><span>发一条测试短信</span></template>
      <div class="test">
        <el-input v-model="testMobile" placeholder="接收测试的 11 位手机号" style="width: 220px" />
        <el-button type="primary" :loading="testing" @click="sendTest">发送测试</el-button>
        <span class="field-hint">发出的是真实短信，按你的短信服务商资费计费。</span>
      </div>
    </el-card>

    <el-card shadow="never">
      <template #header>
        <div class="card-head">
          <span>发送记录</span>
          <div class="stats">
            累计 {{ stats.total }} · 今日 {{ stats.today }} · 今日失败 {{ stats.today_fail }}
            <el-button size="small" style="margin-left: 10px" @click="loadLogs">刷新</el-button>
          </div>
        </div>
      </template>

      <div class="filters">
        <el-select v-model="logQuery.status" placeholder="全部状态" clearable style="width: 130px">
          <el-option label="成功" value="success" />
          <el-option label="失败" value="fail" />
        </el-select>
        <el-input v-model="logQuery.keyword" placeholder="手机号 / 场景 / 原因" clearable style="width: 220px" />
        <el-button @click="searchLogs">查询</el-button>
      </div>

      <el-table :data="logs" border size="small">
        <el-table-column prop="created_at" label="时间" width="170" />
        <el-table-column prop="mobile" label="手机号" width="130" />
        <el-table-column prop="scene" label="场景" width="90" />
        <el-table-column prop="gateway" label="通道" width="100" />
        <el-table-column label="结果" width="90">
          <template #default="{ row }">
            <el-tag :type="row.status === 'success' ? 'success' : 'danger'" size="small">
              {{ row.status === 'success' ? '成功' : '失败' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="message" label="说明" min-width="220" show-overflow-tooltip />
      </el-table>

      <div class="pager">
        <el-pagination
          layout="total, prev, pager, next"
          :total="logTotal"
          :page-size="logQuery.limit"
          :current-page="logQuery.page"
          @current-change="onPage"
        />
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getSmsConfig, saveSmsConfig, getSmsStatus, testSms, getSmsLogs } from '@/api/systemExtra'

const gateways = ref({ aliyun: '阿里云短信', tencent: '腾讯云短信', yunpian: '云片网', custom: '自定义 HTTP 网关' })
const state = reactive({ enabled: false, message: '', gateway_name: '', sign_name: '', template: '' })

const form = reactive({
  id: null,
  gateway: 'aliyun',
  name: '',
  access_key: '',
  secret_key: '',
  sign_name: '',
  template_code: '',
  status: 1
})
const extra = reactive({ var: 'code', region: 'ap-guangzhou' })

const saving = ref(false)
const testing = ref(false)
const testMobile = ref('')

const logs = ref([])
const logTotal = ref(0)
const stats = reactive({ total: 0, today: 0, today_fail: 0 })
const logQuery = reactive({ page: 1, limit: 15, status: '', keyword: '' })

const labels = computed(() => {
  switch (form.gateway) {
    case 'tencent':
      return { name: 'SmsSdkAppId', accessKey: 'SecretId', secretKey: 'SecretKey' }
    case 'yunpian':
      return { name: '备注名称', accessKey: 'APIKEY', secretKey: '（云片不需要）' }
    case 'custom':
      return { name: '备注名称', accessKey: '接口地址 URL', secretKey: 'Bearer Token（可选）' }
    default:
      return { name: '备注名称', accessKey: 'AccessKeyId', secretKey: 'AccessKeySecret' }
  }
})

const placeholders = computed(() => {
  switch (form.gateway) {
    case 'tencent':
      return { name: '1400xxxxxx（纯数字）', accessKey: 'AKID 开头', secretKey: '腾讯云 SecretKey' }
    case 'yunpian':
      return { name: '备注，可留空', accessKey: '云片 apikey', secretKey: '' }
    case 'custom':
      return { name: '备注，可留空', accessKey: 'https://your-sms-gateway/send', secretKey: 'Bearer Token' }
    default:
      return { name: '备注，可留空', accessKey: 'LTAI...', secretKey: 'AccessKeySecret' }
  }
})

const loadStatus = async () => {
  const res = await getSmsStatus()
  Object.assign(state, res.data || {})
  if (res.data?.gateways) gateways.value = res.data.gateways
}

const loadConfig = async () => {
  const res = await getSmsConfig()
  const data = res.data || {}
  const keys = Object.keys(data)
  if (!keys.length) return
  const first = data[keys[0]]
  Object.assign(form, {
    id: first.id,
    gateway: first.gateway || 'aliyun',
    name: first.name || '',
    access_key: first.access_key || '',
    secret_key: first.secret_key || '',
    sign_name: first.sign_name || '',
    template_code: first.template_code || '',
    status: first.status ?? 1
  })
  if (first.extra && typeof first.extra === 'object') {
    extra.var = first.extra.var || 'code'
    extra.region = first.extra.region || 'ap-guangzhou'
  }
}

const onGatewayChange = () => {
  // 切换服务商时清掉上一家的凭据，避免把 A 家的 key 发给 B 家
  form.access_key = ''
  form.secret_key = ''
  form.template_code = ''
}

const save = async () => {
  if (!form.gateway) return ElMessage.warning('请选择短信服务商')
  saving.value = true
  try {
    await saveSmsConfig({
      id: form.id,
      gateway: form.gateway,
      name: form.name,
      access_key: form.access_key,
      secret_key: form.secret_key,
      sign_name: form.sign_name,
      template_code: form.template_code,
      status: form.status,
      extra: { var: extra.var || 'code', region: extra.region || 'ap-guangzhou' }
    })
    ElMessage.success('已保存，立即生效')
    await loadStatus()
    await loadConfig()
  } finally {
    saving.value = false
  }
}

const sendTest = async () => {
  const mobile = (testMobile.value || '').replace(/\D/g, '')
  if (!/^1[3-9]\d{9}$/.test(mobile)) return ElMessage.warning('请输入正确的 11 位手机号')
  testing.value = true
  try {
    const res = await testSms({ mobile })
    ElMessage.success(res.message || '测试短信已提交')
    await loadLogs()
    await loadStatus()
  } finally {
    testing.value = false
  }
}

const loadLogs = async () => {
  const res = await getSmsLogs({ ...logQuery })
  const data = res.data || {}
  logs.value = data.list || []
  logTotal.value = data.total || 0
  Object.assign(stats, data.stats || {})
}

const searchLogs = () => {
  logQuery.page = 1
  loadLogs()
}

const onPage = (p) => {
  logQuery.page = p
  loadLogs()
}

onMounted(async () => {
  await loadStatus()
  await loadConfig()
  await loadLogs()
})
</script>

<style scoped>
.sms-page { padding: 4px; }
.mb { margin-bottom: 14px; }
.state__main { display: flex; align-items: center; gap: 10px; font-size: 15px; }
.state__msg { color: #606266; font-size: 13px; }
.state__meta { margin-top: 8px; color: #909399; font-size: 12px; }
.dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
.dot--on { background: #67c23a; box-shadow: 0 0 0 3px rgba(103, 194, 58, 0.15); }
.dot--off { background: #c0c4cc; box-shadow: 0 0 0 3px rgba(192, 196, 204, 0.2); }
.tip { margin-top: 12px; }
.card-head { display: flex; justify-content: space-between; align-items: center; }
.field-hint { color: #909399; font-size: 12px; margin-left: 10px; }
.test { display: flex; align-items: center; gap: 12px; }
.filters { display: flex; gap: 10px; margin-bottom: 12px; }
.stats { color: #606266; font-size: 12px; }
.pager { margin-top: 12px; display: flex; justify-content: flex-end; }
.form { max-width: 720px; }
</style>
