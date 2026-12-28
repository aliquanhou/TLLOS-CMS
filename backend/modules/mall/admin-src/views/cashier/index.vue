<template>
  <div class="cashier-page">
    <!-- 收款概览 -->
    <div class="stat-grid">
      <div class="stat stat--main stat--click" @click="openScope('paid')">
        <div class="stat__label">今日收款</div>
        <div class="stat__value">¥{{ overview.today?.amount ?? '0.00' }}</div>
        <div class="stat__sub">{{ overview.today?.count ?? 0 }} 笔 · 点开看明细</div>
      </div>
      <div class="stat">
        <div class="stat__label">昨日收款</div>
        <div class="stat__value">¥{{ overview.yesterday?.amount ?? '0.00' }}</div>
        <div class="stat__sub">{{ overview.yesterday?.count ?? 0 }} 笔</div>
      </div>
      <div class="stat">
        <div class="stat__label">本月收款</div>
        <div class="stat__value">¥{{ overview.month?.amount ?? '0.00' }}</div>
        <div class="stat__sub">{{ overview.month?.count ?? 0 }} 笔</div>
      </div>
      <div class="stat">
        <div class="stat__label">累计收款</div>
        <div class="stat__value">¥{{ overview.total?.amount ?? '0.00' }}</div>
        <div class="stat__sub">{{ overview.total?.count ?? 0 }} 笔</div>
      </div>
      <div class="stat stat--click" :class="{ 'stat--warn': overview.pending > 0 }" @click="openScope('pending')">
        <div class="stat__label">疑似掉单（24h内）</div>
        <div class="stat__value">{{ overview.pending ?? 0 }}</div>
        <div class="stat__sub">已发起未回调 · 点开看是哪几笔</div>
      </div>
      <div class="stat stat--click" @click="openScope('stale')">
        <div class="stat__label">历史作废</div>
        <div class="stat__value">{{ overview.stale ?? 0 }}</div>
        <div class="stat__sub">超24h未支付 · 点开看明细</div>
      </div>
    </div>

    <!-- 通道 -->
    <el-card shadow="never" style="margin-top:16px">
      <template #header><div class="card-header"><span>收款通道</span><span class="muted">开关只影响前台是否展示，密钥不回显</span></div></template>
      <div class="channels">
        <div v-for="c in channels" :key="c.code" class="channel">
          <div class="channel__head">
            <b>{{ c.name }}</b>
            <el-tag size="small" :type="c.enabled ? 'success' : 'info'">{{ c.enabled ? '已启用' : '已停用' }}</el-tag>
          </div>
          <div class="channel__row"><span>APPID</span><em>{{ c.app_id || '未配置' }}</em></div>
          <div class="channel__row"><span>应用私钥</span><em>{{ c.has_private ? '已配置' : '缺失' }}</em></div>
          <div class="channel__row"><span>平台公钥</span><em>{{ c.has_public ? '已配置' : '缺失' }}</em></div>
          <div class="channel__row"><span>回调地址</span><em class="break">{{ c.notify_url || '—' }}</em></div>
          <div class="channel__foot">
            <el-switch
              :model-value="c.enabled"
              active-text="启用"
              @change="v => toggleChannel(c, v)"
            />
          </div>
        </div>
        <div v-if="!channels.length" class="muted">暂无通道配置</div>
      </div>
    </el-card>

    <!-- 流水 -->
    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="card-header">
          <span>支付流水</span>
          <div class="header-right">
            <span class="muted">当前筛选合计 ¥{{ sumAmount }}</span>
            <el-button size="small" :loading="exporting" @click="doExport">导出当前筛选</el-button>
          </div>
        </div>
      </template>

      <el-form :inline="true" :model="search" class="search-form">
        <el-form-item label="关键词">
          <el-input v-model="search.keyword" placeholder="支付单/订单号/交易号/手机" clearable style="width:220px" @keyup.enter="fetchPayments" />
        </el-form-item>
        <el-form-item label="状态">
          <el-select v-model="search.status" placeholder="全部" clearable style="width:120px">
            <el-option label="成功" :value="1" />
            <el-option label="待支付" :value="0" />
            <el-option label="失败" :value="-1" />
          </el-select>
        </el-form-item>
        <el-form-item label="日期">
          <el-date-picker
            v-model="dateRange"
            type="daterange"
            value-format="YYYY-MM-DD"
            start-placeholder="开始"
            end-placeholder="结束"
            style="width:240px"
          />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="fetchPayments">搜索</el-button>
          <el-button @click="resetSearch">重置</el-button>
        </el-form-item>
      </el-form>

      <el-table :data="list" v-loading="loading" stripe>
        <el-table-column prop="payment_no" label="支付单号" min-width="190" />
        <el-table-column prop="order_no" label="订单号" min-width="190" />
        <el-table-column label="金额" width="100" align="right">
          <template #default="{ row }">¥{{ row.amount }}</template>
        </el-table-column>
        <el-table-column label="通道" width="100">
          <template #default="{ row }">{{ row.provider || (row.pay_type === 2 ? '支付宝' : row.pay_type === 1 ? '微信' : '—') }}</template>
        </el-table-column>
        <el-table-column label="状态" width="100" align="center">
          <template #default="{ row }">
            <el-tag size="small" :type="row.status === 1 ? 'success' : row.status === 0 ? 'warning' : 'danger'">
              {{ row.status === 1 ? '已支付' : row.status === 0 ? '待支付' : '失败' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="third_payment_no" label="平台交易号" min-width="200" show-overflow-tooltip />
        <el-table-column prop="pay_time" label="支付时间" width="160" />
        <el-table-column prop="created_at" label="创建时间" width="160" />
      </el-table>

      <div class="pagination">
        <el-pagination
          v-model:current-page="page"
          v-model:page-size="limit"
          :page-sizes="[10, 20, 50, 100]"
          :total="total"
          layout="total, sizes, prev, pager, next, jumper"
          @size-change="fetchPayments"
          @current-change="fetchPayments"
        />
      </div>
    </el-card>

    <!-- 近 30 天 -->
    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="card-header">
          <span>近 30 天每日收款</span>
          <span class="muted">柱子越高当天收款越多</span>
        </div>
      </template>
      <div class="bars">
        <div v-for="d in daily" :key="d.date" class="bar">
          <div class="bar__col" :style="{ height: barHeight(d.amount) }" :title="`${d.date} ¥${d.amount}（${d.count} 笔）`"></div>
          <div class="bar__label">{{ d.date.slice(5) }}</div>
        </div>
      </div>

      <el-divider content-position="left">按通道（近 30 天已支付）</el-divider>
      <div class="ch-list">
        <div v-for="c in byChannel" :key="c.name" class="ch-row">
          <span class="ch-name">{{ c.name }}</span>
          <div class="ch-bar"><i :style="{ width: c.percent + '%' }"></i></div>
          <span class="ch-amt">¥{{ c.amount }}</span>
          <span class="ch-cnt">{{ c.count }} 笔 · {{ c.percent }}%</span>
        </div>
        <div v-if="!byChannel.length" class="muted">近 30 天暂无成功收款</div>
      </div>
    </el-card>

    <!-- 明细抽屉：点统计卡片下钻，口径与上方计数完全一致 -->
    <el-drawer v-model="scopeVisible" :title="scopeTitle" size="1000px">
      <el-alert
        v-if="scope === 'pending'"
        type="warning"
        :closable="false"
        show-icon
        title="这些支付单已向支付平台发起，但 10 分钟到 24 小时内没有收到成功回调。先在支付平台后台核对交易状态，确认已付款的按补单流程处理。"
        style="margin-bottom:12px"
      />
      <el-alert
        v-else-if="scope === 'stale'"
        type="info"
        :closable="false"
        show-icon
        title="超过 24 小时仍未支付的记录，属于用户下单后放弃，不算掉单，仅作历史留存。"
        style="margin-bottom:12px"
      />

      <div class="scope-sum">
        共 <b>{{ scopeTotal }}</b> 笔，本页合计 ¥{{ scopeSum }}
      </div>

      <el-table :data="scopeList" v-loading="scopeLoading" size="small" stripe>
        <el-table-column prop="payment_no" label="支付单号" min-width="185" show-overflow-tooltip />
        <el-table-column label="订单号" min-width="185" show-overflow-tooltip>
          <template #default="{ row }">
            <el-link type="primary" :underline="false" @click="gotoOrder(row.order_no)">{{ row.order_no }}</el-link>
          </template>
        </el-table-column>
        <el-table-column label="会员" width="120">
          <template #default="{ row }">
            <el-link
              v-if="row.receiver_mobile || row.nickname"
              type="primary"
              :underline="false"
              @click="gotoMember(row.receiver_mobile || row.nickname)"
            >{{ row.nickname || row.receiver_mobile }}</el-link>
            <span v-else>—</span>
          </template>
        </el-table-column>
        <el-table-column label="金额" width="90" align="right">
          <template #default="{ row }">¥{{ row.amount }}</template>
        </el-table-column>
        <el-table-column label="通道" width="90">
          <template #default="{ row }">{{ row.provider || (row.pay_type === 2 ? '支付宝' : row.pay_type === 1 ? '微信' : '—') }}</template>
        </el-table-column>
        <el-table-column prop="created_at" label="创建时间" width="150" />
        <el-table-column prop="third_payment_no" label="平台交易号" min-width="180" show-overflow-tooltip />
      </el-table>
    </el-drawer>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import {
  getCashierOverview, getCashierPayments,
  getCashierChannels, updateCashierChannel, getCashierDaily,
  getCashierByChannel, exportCashierPayments
} from '@/api/cashier'

const overview = ref({})
const channels = ref([])
const daily = ref([])
const byChannel = ref([])
const exporting = ref(false)
const router = useRouter()

// 跨页衔接：支付单 → 订单详情；会员 → 会员中心
const gotoOrder = (orderNo) => {
  if (!orderNo) return
  router.push({ path: '/order/list', query: { order_no: orderNo } })
}
const gotoMember = (kw) => {
  if (!kw) return
  router.push({ path: '/member/index', query: { keyword: kw } })
}

const list = ref([])
const total = ref(0)
const sumAmount = ref('0.00')
const loading = ref(false)
const page = ref(1)
const limit = ref(20)
const search = reactive({ keyword: '', status: null })
const dateRange = ref([])

// 下钻抽屉
const scopeVisible = ref(false)
const scope = ref('')
const scopeTitle = ref('')
const scopeList = ref([])
const scopeTotal = ref(0)
const scopeSum = ref('0.00')
const scopeLoading = ref(false)

const scopeTitles = {
  pending: '疑似掉单明细（发起支付 10 分钟 ~ 24 小时未回调）',
  stale: '历史作废明细（超 24 小时未支付）',
  failed: '支付失败明细',
  paid: '已支付流水',
  unpaid: '全部未支付记录',
}

const openScope = async (s) => {
  scope.value = s
  scopeTitle.value = scopeTitles[s] || s
  scopeVisible.value = true
  scopeLoading.value = true
  try {
    const params = { scope: s, page: 1, limit: 200 }
    if (s === 'paid') {
      params.start_time = new Date().toISOString().slice(0, 10)
    }
    const res = await getCashierPayments(params)
    scopeList.value = res.data.list || []
    scopeTotal.value = res.data.total || 0
    scopeSum.value = res.data.sum ?? '0.00'
  } catch (e) {
    ElMessage.error(e.message || '加载明细失败')
  } finally {
    scopeLoading.value = false
  }
}

const maxAmount = computed(() => Math.max(1, ...daily.value.map(d => Number(d.amount) || 0)))
const barHeight = (v) => Math.max(2, Math.round((Number(v) || 0) / maxAmount.value * 90)) + 'px'

const fetchOverview = async () => {
  try {
    const res = await getCashierOverview()
    overview.value = res.data || {}
  } catch (e) { /* ignore */ }
}

const fetchChannels = async () => {
  try {
    const res = await getCashierChannels()
    channels.value = res.data || []
  } catch (e) { /* ignore */ }
}

const fetchDaily = async () => {
  try {
    const res = await getCashierDaily({ days: 30 })
    daily.value = res.data || []
  } catch (e) { /* ignore */ }
}

const fetchByChannel = async () => {
  try {
    const res = await getCashierByChannel({ days: 30 })
    byChannel.value = res.data?.channels || []
  } catch (e) { /* ignore */ }
}

const doExport = async () => {
  exporting.value = true
  try {
    const params = {}
    if (search.keyword) params.keyword = search.keyword
    if (search.status !== null && search.status !== '') params.status = search.status
    if (dateRange.value && dateRange.value.length === 2) {
      params.start_time = dateRange.value[0]
      params.end_time = dateRange.value[1]
    }
    const blob = await exportCashierPayments(params)
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `支付流水-${new Date().toISOString().slice(0, 10)}.csv`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
    ElMessage.success('导出完成')
  } catch (e) {
    ElMessage.error('导出失败：' + (e.message || '未知错误'))
  } finally {
    exporting.value = false
  }
}

const fetchPayments = async () => {
  loading.value = true
  try {
    const params = { page: page.value, limit: limit.value }
    if (search.keyword) params.keyword = search.keyword
    if (search.status !== null && search.status !== '') params.status = search.status
    if (dateRange.value && dateRange.value.length === 2) {
      params.start_time = dateRange.value[0]
      params.end_time = dateRange.value[1]
    }
    const res = await getCashierPayments(params)
    list.value = res.data.list || []
    total.value = res.data.total || 0
    sumAmount.value = res.data.sum ?? '0.00'
  } catch (e) {
    ElMessage.error(e.message || '加载流水失败')
  } finally {
    loading.value = false
  }
}

const resetSearch = () => {
  search.keyword = ''
  search.status = null
  dateRange.value = []
  page.value = 1
  fetchPayments()
}

const toggleChannel = async (c, val) => {
  try {
    await updateCashierChannel(c.code, { status: val ? 1 : 0 })
    c.enabled = !!val
    ElMessage.success(val ? '通道已启用' : '通道已停用')
    fetchOverview()
  } catch (e) {
    ElMessage.error(e.message || '保存失败')
  }
}

onMounted(() => {
  fetchOverview()
  fetchChannels()
  fetchPayments()
  fetchDaily()
  fetchByChannel()
})
</script>

<style scoped>
.stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; }
.stat { background: #fff; border: 1px solid #eef0f3; border-radius: 10px; padding: 14px 16px; }
.stat--main { background: #0f172a; color: #fff; border-color: #0f172a; }
.stat--main .stat__label, .stat--main .stat__sub { color: rgba(255,255,255,.6); }
.stat--warn { border-color: #ffd8bf; background: #fff7f0; }
.stat--click { cursor: pointer; transition: border-color .15s, box-shadow .15s, transform .15s; }
.stat--click:hover { border-color: #bfe3d6; box-shadow: 0 4px 14px rgba(15, 157, 117, .10); transform: translateY(-1px); }
.scope-sum { font-size: 13px; color: #5c6068; margin-bottom: 10px; }
.scope-sum b { color: #1f2329; }
.stat__label { font-size: 12px; color: #8a9099; }
.stat__value { font-size: 22px; font-weight: 700; margin-top: 6px; color: #1f2329; }
.stat--main .stat__value { color: #fff; }
.stat__sub { font-size: 11.5px; color: #8a9099; margin-top: 2px; }

.card-header { display: flex; justify-content: space-between; align-items: center; }
.muted { color: #8a9099; font-size: 12px; }

.channels { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; }
.channel { border: 1px solid #eef0f3; border-radius: 10px; padding: 14px 16px; }
.channel__head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
.channel__row { display: flex; justify-content: space-between; gap: 12px; font-size: 12.5px; padding: 3px 0; color: #5c6068; }
.channel__row em { font-style: normal; color: #1f2329; word-break: break-all; text-align: right; }
.channel__row em.break { max-width: 62%; font-size: 11.5px; color: #8a9099; }
.channel__foot { margin-top: 10px; }

.search-form { margin-bottom: 8px; }
.pagination { margin-top: 16px; display: flex; justify-content: flex-end; }

.bars { display: flex; align-items: flex-end; gap: 4px; height: 120px; padding: 0 2px; }
.bar { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; }
.bar__col { width: 100%; background: linear-gradient(180deg, #14b8a6, #0f9d75); border-radius: 3px 3px 0 0; min-height: 2px; }
.bar__label { font-size: 10px; color: #9aa0a8; margin-top: 4px; transform: rotate(-45deg); white-space: nowrap; }

.header-right { display: flex; align-items: center; gap: 10px; }

.ch-list { display: flex; flex-direction: column; gap: 10px; }
.ch-row { display: flex; align-items: center; gap: 12px; font-size: 12.5px; }
.ch-name { width: 88px; color: #1f2329; font-weight: 600; flex: none; }
.ch-bar { flex: 1; height: 10px; background: #f2f4f7; border-radius: 5px; overflow: hidden; }
.ch-bar i { display: block; height: 100%; background: linear-gradient(90deg, #34d399, #0f9d75); border-radius: 5px; }
.ch-amt { width: 92px; text-align: right; color: #1f2329; font-weight: 600; }
.ch-cnt { width: 120px; text-align: right; color: #8a9099; }
</style>
