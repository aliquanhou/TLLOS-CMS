<template>
  <div class="page">
    <el-card>
      <template #header>
        <div class="hd">
          <div>
            <span class="ttl">金流通道配置</span>
            <span class="tip">密钥只写不读：保存后界面只显示尾 4 位；留空 = 不修改。开启通道前必须填全。</span>
          </div>
          <div class="hd-r">
            <el-button @click="load" :loading="loading">重新载入</el-button>
          </div>
        </div>
      </template>

      <el-empty v-if="!loading && !rows.length" description="没有可配置的通道" />

      <el-row :gutter="16">
        <el-col v-for="g in rows" :key="g.code" :xs="24" :md="12" style="margin-bottom: 16px">
          <el-card shadow="never" class="gw">
            <template #header>
              <div class="gw-hd">
                <div class="gw-name">
                  <b>{{ g.name }}</b>
                  <span class="code">{{ g.code }}</span>
                  <el-tag size="small" :type="g.region === 'CN' ? 'warning' : 'info'" effect="plain">{{ g.region }}</el-tag>
                </div>
                <div class="gw-badges">
                  <el-tag size="small" :type="g.status ? 'success' : 'info'">{{ g.status ? '已启用' : '未启用' }}</el-tag>
                  <el-tag size="small" :type="g.configured ? 'success' : 'danger'">{{ g.configured ? '已填全' : '缺 ' + g.missing.length + ' 项' }}</el-tag>
                  <el-tag v-if="!g.adapter_ready" size="small" type="warning">适配器待接入</el-tag>
                </div>
              </div>
            </template>

            <div class="gw-note">{{ g.note }}</div>

            <el-form label-width="130px" size="small" class="gw-form">
              <el-form-item v-for="f in g.fields" :key="f.key" :label="f.label" :required="f.required">
                <!-- 文本 / 密钥 -->
                <el-input
                  v-if="f.type === 'text' || f.type === 'password'"
                  v-model="form[g.code][f.key]"
                  :type="f.type === 'password' ? 'password' : 'text'"
                  :show-password="f.type === 'password'"
                  :placeholder="f.has_value ? (f.preview || '已配置') + '（留空不改）' : f.placeholder"
                  clearable
                />
                <!-- 多行 -->
                <el-input
                  v-else-if="f.type === 'textarea'"
                  v-model="form[g.code][f.key]"
                  type="textarea"
                  :rows="3"
                  :placeholder="f.has_value ? (f.preview || '已配置') + '（留空不改）' : f.placeholder"
                />
                <!-- 下拉 -->
                <el-select v-else-if="f.type === 'select'" v-model="form[g.code][f.key]" style="width: 100%">
                  <el-option v-for="o in f.options" :key="o.value" :label="o.label" :value="o.value" />
                </el-select>
                <!-- 开关 -->
                <el-switch v-else-if="f.type === 'switch'" v-model="form[g.code][f.key]" />
                <el-input v-else v-model="form[g.code][f.key]" />

                <div v-if="f.hint" class="hint">{{ f.hint }}</div>
              </el-form-item>
            </el-form>

            <div class="gw-act">
              <el-button type="primary" size="small" :loading="busy === g.code + ':save'" @click="save(g)">保存</el-button>
              <el-button size="small" :loading="busy === g.code + ':test'" @click="runTest(g)">连通性自检</el-button>
              <el-button
                size="small"
                :type="g.status ? 'danger' : 'success'"
                plain
                :loading="busy === g.code + ':toggle'"
                @click="toggle(g)"
              >{{ g.status ? '停用' : '启用' }}</el-button>
              <a v-if="g.docs" :href="g.docs" target="_blank" rel="noopener" class="doc">密钥在哪拿 ↗</a>
            </div>

            <el-alert
              v-if="g.missing.length"
              type="warning"
              :closable="false"
              show-icon
              :title="'还缺：' + g.missing.join('、')"
              style="margin-top: 10px"
            />

            <div v-if="results[g.code]" class="res" :class="results[g.code].level">
              <div class="res-hd">
                <b>{{ results[g.code].level === 'ok' ? '自检通过' : results[g.code].level === 'warn' ? '自检有提醒' : '自检未通过' }}</b>
                <span>{{ results[g.code].message }}</span>
              </div>
              <ul v-if="results[g.code].checks && results[g.code].checks.length">
                <li v-for="(c, i) in results[g.code].checks" :key="i" :class="c.ok ? 'ok' : 'bad'">
                  {{ c.ok ? '✓' : '✗' }} {{ c.name }}<span v-if="c.detail" class="d"> — {{ c.detail }}</span>
                </li>
              </ul>
            </div>
          </el-card>
        </el-col>
      </el-row>
    </el-card>

    <el-card style="margin-top: 16px">
      <template #header><span>几条硬规矩</span></template>
      <ul class="rules">
        <li><b>密钥只写不读</b>：任何页面都不会把私钥/Secret 回显成明文，客服、财务角色也一样。</li>
        <li><b>留空 = 不修改</b>：只想改金额或币种时，密钥框留空保存即可，不会把已填的密钥清掉。</li>
        <li><b>开启前置条件</b>：必填项没填全，「启用」会被拒绝——不能把钱路敞开却收不到钱。</li>
        <li><b>自检不建单</b>：自检只验证凭据能否通过网关鉴权，不产生订单、不扣款、不改配置。</li>
        <li><b>适配器待接入</b>：标了这个标签的通道，配置能存、能自检，但真正下单还需要适配器，别当作已能收款。</li>
      </ul>
    </el-card>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import request from '@/utils/request'

const rows = ref([])
const form = reactive({})
const results = reactive({})
const loading = ref(false)
const busy = ref('')

const base = '/admin/payment-gateways'

const load = async () => {
  loading.value = true
  try {
    const res = await request({ url: base })
    rows.value = res.data?.list || []
    rows.value.forEach((g) => {
      const f = {}
      g.fields.forEach((fd) => {
        if (fd.secret) {
          f[fd.key] = '' // 密钥永不回填，留空 = 不修改
          return
        }
        if (fd.type === 'switch') {
          f[fd.key] = fd.value === true
          return
        }
        if (fd.type === 'select') {
          f[fd.key] = fd.value || fd.options?.[0]?.value || ''
          return
        }
        f[fd.key] = fd.value ?? ''
      })
      form[g.code] = f
    })
  } finally {
    loading.value = false
  }
}

const payloadOf = (g) => {
  const out = {}
  g.fields.forEach((fd) => {
    const v = form[g.code][fd.key]
    if (fd.secret) {
      if (v !== '' && v !== null && v !== undefined) out[fd.key] = v
    } else {
      out[fd.key] = v
    }
  })
  return out
}

const save = async (g) => {
  busy.value = g.code + ':save'
  try {
    const res = await request({ url: `${base}/${g.code}`, method: 'put', data: payloadOf(g) })
    ElMessage.success(res.message || '已保存')
    await load()
  } finally {
    busy.value = ''
  }
}

const toggle = async (g) => {
  const next = g.status ? 0 : 1
  if (next) {
    await ElMessageBox.confirm(
      `启用后，客户在收银台就能看到「${g.name}」。确认启用？`,
      '启用通道',
      { type: 'warning' }
    )
  }
  busy.value = g.code + ':toggle'
  try {
    const res = await request({ url: `${base}/${g.code}/toggle`, method: 'post', data: { status: next } })
    ElMessage.success(res.message || '已更新')
    await load()
  } finally {
    busy.value = ''
  }
}

const runTest = async (g) => {
  busy.value = g.code + ':test'
  try {
    const res = await request({ url: `${base}/${g.code}/test`, method: 'post' })
    results[g.code] = res.data
    const lv = res.data?.level
    ElMessage[lv === 'ok' ? 'success' : lv === 'warn' ? 'warning' : 'error'](res.message || '自检完成')
  } finally {
    busy.value = ''
  }
}

onMounted(load)
</script>

<style scoped>
.page { padding: 4px; }
.hd { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
.ttl { font-weight: 600; margin-right: 10px; }
.tip { color: #909399; font-size: 12px; }
.gw-hd { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
.gw-name { display: flex; align-items: center; gap: 8px; }
.code { color: #909399; font-size: 12px; }
.gw-badges { display: flex; gap: 6px; flex-wrap: wrap; }
.gw-note { color: #606266; font-size: 12px; margin-bottom: 10px; }
.gw-form { margin-top: 4px; }
.hint { color: #909399; font-size: 12px; line-height: 1.5; margin-top: 2px; }
.gw-act { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 8px; }
.doc { font-size: 12px; color: #409eff; text-decoration: none; }
.res { margin-top: 10px; border-radius: 4px; padding: 8px 10px; font-size: 12px; }
.res.ok { background: #f0f9eb; color: #529b2e; }
.res.warn { background: #fdf6ec; color: #b88230; }
.res.fail { background: #fef0f0; color: #c45656; }
.res-hd { display: flex; gap: 10px; align-items: baseline; }
.res ul { margin: 6px 0 0; padding-left: 18px; }
.res li { line-height: 1.7; }
.res li.bad { color: #c45656; }
.res li.ok { color: #529b2e; }
.res li .d { color: #909399; }
.rules { margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.9; color: #606266; }
</style>
