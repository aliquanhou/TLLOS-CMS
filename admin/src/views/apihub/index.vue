<template>
  <div class="apihub">
    <!-- 覆盖率总览 -->
    <el-card shadow="never">
      <div class="head">
        <div class="head__left">
          <h2>API 总成</h2>
          <p>整站接口总台账 · 逐条实测 · 逐一销账</p>
        </div>
        <div class="head__right">
          <el-select v-model="probeRole" size="default" style="width:118px" title="批量实测用谁的身份">
            <el-option label="管理员态" value="admin" />
            <el-option label="会员态" value="user" />
            <el-option label="商户态" value="merchant" />
            <el-option label="CEO态" value="ceo" />
          </el-select>
          <el-input-number v-model="concurrency" :min="1" :max="20" size="default" style="width:104px" title="并发数" />
          <el-button :loading="syncing" @click="doSync">从路由同步台账</el-button>
          <el-button type="primary" :loading="batching" @click="doBatch">实测未验证接口</el-button>
        </div>
      </div>

      <div class="kpis">
        <div class="kpi"><b>{{ stats.total || 0 }}</b><span>接口总数</span></div>
        <div class="kpi kpi--ok"><b>{{ stats.passed || 0 }}</b><span>已通过</span></div>
        <div class="kpi kpi--bad"><b>{{ stats.failed || 0 }}</b><span>报错待修</span></div>
        <div class="kpi kpi--skip"><b>{{ stats.blocked || 0 }}</b><span>已知缺口</span></div>
        <div class="kpi"><b>{{ stats.need_data || 0 }}/{{ stats.need_auth || 0 }}</b><span>缺参数/身份</span></div>
        <div class="kpi"><b>{{ stats.untested || 0 }}</b><span>待验证</span></div>
        <div class="kpi kpi--rate"><b>{{ stats.coverage || 0 }}%</b><span>覆盖率</span></div>
        <div class="kpi"><b>{{ stats.reads || 0 }} / {{ stats.writes || 0 }}</b><span>读 / 写</span></div>
      </div>

      <el-progress :percentage="Math.min(100, Number(stats.coverage) || 0)" :stroke-width="12" status="success" />
    </el-card>

    <!-- 模块覆盖 -->
    <el-card shadow="never" style="margin-top:16px">
      <template #header><div class="card-header"><span>按模块覆盖</span><span class="muted">点模块名可筛台账</span></div></template>
      <div class="mod-grid">
        <div
          v-for="m in stats.modules || []"
          :key="m.module"
          class="mod"
          :class="{ on: filters.module === m.module }"
          @click="filterByModule(m.module)"
        >
          <div class="mod__name">{{ m.module }}</div>
          <div class="mod__num">{{ m.passed || 0 }}/{{ m.total }}</div>
          <div class="mod__bar">
            <i :style="{ width: pct(m) + '%' }"></i>
          </div>
        </div>
      </div>
    </el-card>

    <!-- 台账 -->
    <el-card shadow="never" style="margin-top:16px">
      <el-form :inline="true" :model="filters" class="search-form">
        <el-form-item label="关键词">
          <el-input v-model="filters.keyword" placeholder="路径 / 控制器 / 方法名" clearable style="width:240px" @keyup.enter="fetchList" />
        </el-form-item>
        <el-form-item label="模块">
          <el-select v-model="filters.module" placeholder="全部" clearable style="width:140px">
            <el-option v-for="m in stats.modules || []" :key="m.module" :label="m.module" :value="m.module" />
          </el-select>
        </el-form-item>
        <el-form-item label="状态">
          <el-select v-model="filters.status" placeholder="全部" clearable style="width:120px">
            <el-option label="待验证" :value="0" />
            <el-option label="已通过" :value="1" />
            <el-option label="未通过" :value="2" />
            <el-option label="需人工" :value="3" />
          </el-select>
        </el-form-item>
        <el-form-item label="鉴权">
          <el-select v-model="filters.auth" placeholder="全部" clearable style="width:120px">
            <el-option label="管理员" value="admin" />
            <el-option label="会员" value="user" />
            <el-option label="商户" value="merchant" />
            <el-option label="公开" value="public" />
          </el-select>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="fetchList">搜索</el-button>
          <el-button @click="resetFilters">重置</el-button>
        </el-form-item>
      </el-form>

      <el-table :data="list" v-loading="loading" stripe size="small" :row-class-name="rowClass">
        <el-table-column width="80">
          <template #default="{ row }">
            <el-tag size="small" :type="methodType(row.method)" effect="dark">{{ row.method }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="uri" label="路径" min-width="330" show-overflow-tooltip />
        <el-table-column prop="module" label="模块" width="110" />
        <el-table-column label="鉴权" width="80">
          <template #default="{ row }">
            <span class="muted">{{ authText(row.auth) }}</span>
          </template>
        </el-table-column>
        <el-table-column label="风险" width="70">
          <template #default="{ row }">
            <el-tag size="small" :type="riskType(row.risk)" effect="plain">{{ riskText(row.risk) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="110">
          <template #default="{ row }">
            <el-tag size="small" :type="levelType(row)">{{ levelText(row) }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="最近结果" min-width="200" show-overflow-tooltip>
          <template #default="{ row }">
            <span v-if="row.last_message" :class="row.status === 1 ? 'ok-text' : 'bad-text'">
              {{ row.last_code ? '[' + row.last_code + '] ' : '' }}{{ row.last_message }}
            </span>
            <span v-else class="muted">未测</span>
          </template>
        </el-table-column>
        <el-table-column prop="last_tested_at" label="最近实测" width="150" />
        <el-table-column label="操作" width="180" fixed="right">
          <template #default="{ row }">
            <el-button size="small" :loading="testingId === row.id" @click="testOne(row)">实测</el-button>
            <el-button size="small" @click="openNote(row)">备注</el-button>
          </template>
        </el-table-column>
      </el-table>

      <div class="pagination">
        <el-pagination
          v-model:current-page="page"
          v-model:page-size="limit"
          :page-sizes="[20, 50, 100, 200]"
          :total="total"
          layout="total, sizes, prev, pager, next, jumper"
          @size-change="fetchList"
          @current-change="fetchList"
        />
      </div>
    </el-card>

    <!-- 最近一次实测的响应 -->
    <el-card v-if="lastResult" shadow="never" style="margin-top:16px">
      <template #header>
        <div class="card-header">
          <span>最近一次实测：{{ lastResult.method }} {{ lastResult.uri }}</span>
          <el-button text @click="lastResult = null">关闭</el-button>
        </div>
      </template>
      <p class="muted">HTTP {{ lastResult.code }} · {{ lastResult.ms }}ms · {{ lastResult.message }}</p>
      <pre class="resp">{{ lastResult.body }}</pre>
    </el-card>

    <!-- 接口配置 / 人工销账 -->
    <el-dialog v-model="noteVisible" title="接口配置 · 人工销账" width="600px">
      <el-form label-width="90px">
        <el-form-item label="接口">
          <span class="muted">{{ noteForm.method }} {{ noteForm.uri }}</span>
        </el-form-item>
        <el-form-item label="状态">
          <el-select v-model="noteForm.status" style="width:100%">
            <el-option label="待验证" :value="0" />
            <el-option label="已通过（人工确认）" :value="1" />
            <el-option label="未通过" :value="2" />
            <el-option label="需人工/跳过" :value="3" />
          </el-select>
        </el-form-item>
        <el-form-item label="测试参数">
          <el-input
            v-model="noteForm.payload"
            type="textarea"
            :rows="4"
            placeholder='JSON，例如 {"account":"&lt;会员账号&gt;","password":"&lt;会员密码&gt;"}；留空则用空参数探测'
          />
          <div class="muted" style="margin-top:4px">写接口（POST/PUT/DELETE）必须先在这里存好参数，否则只能空跑。</div>
        </el-form-item>
        <el-form-item label="备注">
          <el-input v-model="noteForm.note" type="textarea" :rows="2" maxlength="255" show-word-limit placeholder="为什么跳过、失败原因、依赖什么数据…" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="noteVisible = false">取消</el-button>
        <el-button :loading="testingId === noteForm.id" @click="testFromDialog">按此参数实测</el-button>
        <el-button type="primary" @click="saveNote">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  syncApiLedger, getApiLedger, testApi, batchTestApi, updateApiLedger
} from '@/api/apihub'

const list = ref([])
const total = ref(0)
const loading = ref(false)
const syncing = ref(false)
const batching = ref(false)
const testingId = ref(null)
const stats = ref({})
const page = ref(1)
const limit = ref(50)
const filters = reactive({ keyword: '', module: '', status: null, auth: '' })
const lastResult = ref(null)

// 批量实测的身份与并发：商户/CEO 态接口必须用对应身份才测得准
const probeRole = ref('admin')
const concurrency = ref(3)

const noteVisible = ref(false)
const noteForm = reactive({ id: null, method: '', uri: '', status: 0, note: '', payload: '', is_write: 0, risk: 0 })

const parsePayload = (text) => {
  const s = (text || '').trim()
  if (!s) return null
  try {
    return JSON.parse(s)
  } catch (e) {
    ElMessage.error('测试参数不是合法 JSON')
    return undefined
  }
}

const pct = (m) => {
  const t = Number(m.total) || 0
  return t ? Math.round((Number(m.passed) || 0) / t * 100) : 0
}

const methodType = (m) => ({ GET: 'success', POST: 'primary', PUT: 'warning', PATCH: 'warning', DELETE: 'danger' }[m] || 'info')
const authText = (a) => ({ admin: '管理员', user: '会员', merchant: '商户', public: '公开' }[a] || a)
const riskText = (r) => ['安全', '谨慎', '危险'][r] || '安全'
const riskType = (r) => ['success', 'warning', 'danger'][r] || 'info'
const statusText = (s) => ['待验证', '已通过', '未通过', '需人工'][s] || '待验证'
const statusType = (s) => ['info', 'success', 'danger', 'warning'][s] || 'info'

// 销账等级：比状态更细，能说清「为什么没过」
const levelMap = {
  passed: ['已通过', 'success'],
  failed: ['报错待修', 'danger'],
  need_data: ['缺参数/无记录', 'warning'],
  need_auth: ['身份不足', 'warning'],
  throttled: ['被限流', 'warning'],
  blocked: ['待人工', 'info'],
}
const levelText = (row) => (levelMap[row.level] ? levelMap[row.level][0] : statusText(row.status))
const levelType = (row) => (levelMap[row.level] ? levelMap[row.level][1] : statusType(row.status))
const rowClass = ({ row }) => (row.status === 2 ? 'row-bad' : '')

const fetchList = async () => {
  loading.value = true
  try {
    const params = { page: page.value, limit: limit.value }
    if (filters.keyword) params.keyword = filters.keyword
    if (filters.module) params.module = filters.module
    if (filters.status !== null && filters.status !== '') params.status = filters.status
    if (filters.auth) params.auth = filters.auth
    const res = await getApiLedger(params)
    list.value = res.data.list || []
    total.value = res.data.total || 0
    stats.value = res.data.stats || {}
  } catch (e) {
    ElMessage.error(e.message || '加载台账失败')
  } finally {
    loading.value = false
  }
}

const resetFilters = () => {
  filters.keyword = ''
  filters.module = ''
  filters.status = null
  filters.auth = ''
  page.value = 1
  fetchList()
}

const filterByModule = (m) => {
  filters.module = filters.module === m ? '' : m
  page.value = 1
  fetchList()
}

const doSync = async () => {
  syncing.value = true
  try {
    const res = await syncApiLedger()
    ElMessage.success(res.message || '已同步')
    fetchList()
  } catch (e) {
    ElMessage.error(e.message || '同步失败')
  } finally {
    syncing.value = false
  }
}

const doBatch = async () => {
  batching.value = true
  try {
    const res = await batchTestApi({
      limit: 40,
      only_untested: true,
      as_role: probeRole.value,
      concurrency: concurrency.value,
    })
    ElMessage.success(res.message || '实测完成')
    fetchList()
  } catch (e) {
    ElMessage.error(e.message || '实测失败')
  } finally {
    batching.value = false
  }
}

const testOne = async (row) => {
  let confirmFlag = false
  // 危险接口（删除/退款/清空）先拦一道：要显式确认才发
  if (row.risk === 2) {
    try {
      await ElMessageBox.confirm(
        `${row.method} ${row.uri} 属于危险接口，会真实执行删除/退款类动作。\n建议先在「测试参数」里把 _path.id 指向不存在的记录（如 999999），这样只验链路不伤数据。确认继续？`,
        '危险接口实测',
        { type: 'error', confirmButtonText: '我确认执行', cancelButtonText: '取消' }
      )
      confirmFlag = true
    } catch (e) { return }
  } else if (row.is_write === 1) {
    try {
      await ElMessageBox.confirm(
        `${row.method} ${row.uri} 会真实写入生产库，确认执行？`,
        '写接口实测',
        { type: 'warning', confirmButtonText: '执行', cancelButtonText: '取消' }
      )
    } catch (e) { return }
  }
  testingId.value = row.id
  try {
    const payload = halfDecode(row.payload)
    if (payload === undefined) return
    const res = await testApi({ id: row.id, allow_write: row.is_write === 1, payload, confirm: confirmFlag, as_role: probeRole.value === 'admin' ? null : probeRole.value })
    lastResult.value = { ...row, ...res.data }
    ElMessage[res.data.ok ? 'success' : 'warning'](res.message || '已执行')
    fetchList()
  } catch (e) {
    ElMessage.error(e.message || '实测失败')
  } finally {
    testingId.value = null
  }
}

// 台账里的 payload 是字符串，解析成对象再发给后端
const halfDecode = (raw) => {
  if (!raw) return null
  try { return JSON.parse(raw) } catch (e) { return null }
}

const testFromDialog = async () => {
  const payload = parsePayload(noteForm.payload)
  if (payload === undefined) return
  testingId.value = noteForm.id
  try {
    const res = await testApi({
      id: noteForm.id,
      allow_write: noteForm.is_write === 1,
      payload,
      save_payload: true,
      confirm: noteForm.risk === 2,
    })
    lastResult.value = { ...noteForm, ...res.data }
    ElMessage[res.data.ok ? 'success' : 'warning'](res.message || '已执行')
    fetchList()
  } catch (e) {
    ElMessage.error(e.message || '实测失败')
  } finally {
    testingId.value = null
  }
}

const openNote = (row) => {
  noteForm.id = row.id
  noteForm.method = row.method
  noteForm.uri = row.uri
  noteForm.status = row.status
  noteForm.note = row.note || ''
  noteForm.payload = row.payload || ''
  noteForm.is_write = row.is_write
  noteForm.risk = row.risk
  noteVisible.value = true
}

const saveNote = async () => {
  const p = parsePayload(noteForm.payload)
  if (p === undefined) return
  try {
    await updateApiLedger(noteForm.id, {
      status: noteForm.status,
      note: noteForm.note,
      payload: noteForm.payload ? JSON.stringify(p) : null,
    })
    ElMessage.success('已保存')
    noteVisible.value = false
    fetchList()
  } catch (e) {
    ElMessage.error(e.message || '保存失败')
  }
}

onMounted(fetchList)
</script>

<style scoped>
.head { display: flex; justify-content: space-between; align-items: flex-start; }
.head__left h2 { margin: 0 0 4px; font-size: 18px; }
.head__left p { margin: 0; font-size: 12.5px; color: #8a9099; }
.kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 12px; margin: 18px 0 14px; }
.kpi { background: #f7f8fa; border-radius: 8px; padding: 12px 14px; }
.kpi b { display: block; font-size: 20px; }
.kpi span { font-size: 12px; color: #8a9099; }
.kpi--ok b { color: #0f9d75; }
.kpi--bad b { color: #e34d59; }
.kpi--skip b { color: #d98a00; }
.kpi--rate b { color: #2b6de5; }

.mod-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 10px; }
.mod { border: 1px solid #eef0f3; border-radius: 8px; padding: 10px; cursor: pointer; transition: .15s; }
.mod:hover { border-color: #c9d6e8; }
.mod.on { border-color: #2b6de5; background: #f4f8ff; }
.mod__name { font-size: 12px; color: #5c6068; }
.mod__num { font-size: 15px; font-weight: 700; margin: 2px 0 6px; }
.mod__bar { height: 4px; background: #eef0f3; border-radius: 2px; overflow: hidden; }
.mod__bar i { display: block; height: 100%; background: #0f9d75; }

.search-form { margin-bottom: 8px; }
.card-header { display: flex; justify-content: space-between; align-items: center; }
.muted { color: #8a9099; font-size: 12px; }
.ok-text { color: #0f9d75; }
.bad-text { color: #e34d59; }
.pagination { margin-top: 16px; display: flex; justify-content: flex-end; }
.resp { background: #0f172a; color: #d7e3f4; padding: 12px; border-radius: 8px; font-size: 12px; max-height: 320px; overflow: auto; white-space: pre-wrap; word-break: break-all; }
:deep(.row-bad) { background: #fff6f6; }
</style>
