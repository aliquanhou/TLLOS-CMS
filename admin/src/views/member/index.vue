<template>
  <div class="member-page">
    <!-- 概览 -->
    <div class="stat-grid">
      <div
        class="stat"
        v-for="s in statCards"
        :key="s.key"
        :class="{ 'stat--click': s.clickable }"
        @click="s.clickable && applyStat(s.key)"
      >
        <div class="stat__label">{{ s.label }}</div>
        <div class="stat__value" :class="s.tone">{{ s.value }}</div>
      </div>
    </div>

    <!-- 会员结构：等级分布 + 近 30 天新增 -->
    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="card-header">
          <span>会员结构</span>
          <span class="muted">等级分布 · 近 30 天新增</span>
        </div>
      </template>
      <div class="analysis">
        <div class="analysis__col">
          <div class="analysis__title">等级分布</div>
          <div v-for="lv in levelDist" :key="lv.name" class="lv-row">
            <span class="lv-name">{{ lv.name }}</span>
            <div class="lv-bar"><i :style="{ width: lvPct(lv) + '%' }"></i></div>
            <span class="lv-cnt">{{ lv.cnt }}</span>
          </div>
          <div v-if="!levelDist.length" class="muted">暂无数据</div>
        </div>
        <div class="analysis__col">
          <div class="analysis__title">近 30 天新增</div>
          <div class="mini-bars">
            <div v-for="d in trend" :key="d.date" class="mini-bar" :title="`${d.date} 新增 ${d.count}`">
              <i :style="{ height: trendH(d.count) }"></i>
            </div>
          </div>
          <div class="mini-foot">
            <span>{{ trendRange }}</span>
            <span>合计 {{ trendSum }} 人</span>
          </div>
        </div>
      </div>
    </el-card>

    <el-card shadow="never" style="margin-top:16px">
      <el-form :inline="true" :model="search" class="search-form">
        <el-form-item label="关键词">
          <el-input v-model="search.keyword" placeholder="手机 / 邮箱 / 昵称" clearable style="width:200px" @keyup.enter="fetchList" />
        </el-form-item>
        <el-form-item label="状态">
          <el-select v-model="search.status" placeholder="全部" clearable style="width:110px">
            <el-option label="正常" :value="1" />
            <el-option label="停用" :value="0" />
          </el-select>
        </el-form-item>
        <el-form-item label="手机号">
          <el-select v-model="search.has_mobile" placeholder="全部" clearable style="width:110px">
            <el-option label="已绑手机" :value="1" />
            <el-option label="未绑手机" :value="0" />
          </el-select>
        </el-form-item>
        <el-form-item label="标签">
          <el-input v-model="search.tags" placeholder="标签" clearable style="width:120px" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="fetchList">搜索</el-button>
          <el-button @click="resetSearch">重置</el-button>
        </el-form-item>
      </el-form>
    </el-card>

    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="card-header">
          <span>会员列表（共 {{ total }} 人）</span>
          <div class="header-right">
            <el-tag v-if="filterChip" closable size="small" type="warning" @close="resetSearch">
              {{ filterChip }}
            </el-tag>
            <el-button size="small" :loading="exporting" @click="doExport">导出当前筛选</el-button>
            <el-button size="small" type="primary" plain @click="openNotify">发消息</el-button>
          </div>
        </div>
      </template>

      <el-table :data="list" v-loading="loading" stripe>
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column label="会员" min-width="180">
          <template #default="{ row }">
            <div class="who">
              <el-avatar :size="30" :src="row.avatar">{{ (row.nickname || 'U').charAt(0) }}</el-avatar>
              <div class="who__meta">
                <b>{{ row.nickname || '未命名' }}</b>
                <span>{{ row.mobile || row.email || '—' }}</span>
              </div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="等级" width="100">
          <template #default="{ row }">
            <el-tag size="small" effect="plain">{{ row.level_name || '普通会员' }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="累计消费" width="110" align="right">
          <template #default="{ row }">¥{{ row.total_consumption || '0.00' }}</template>
        </el-table-column>
        <el-table-column label="标签" min-width="120">
          <template #default="{ row }">
            <el-tag v-for="t in tagList(row.tags)" :key="t" size="small" type="info" style="margin-right:4px">{{ t }}</el-tag>
            <span v-if="!row.tags" class="muted">—</span>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="90" align="center">
          <template #default="{ row }">
            <el-tag :type="row.status === 1 ? 'success' : 'info'" size="small">{{ row.status === 1 ? '正常' : '停用' }}</el-tag>
            <el-tag v-if="row.is_blacklisted" type="danger" size="small" style="margin-left:4px">黑</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="created_at" label="注册时间" width="160" />
        <el-table-column prop="last_login_at" label="最近登录" width="160" />
        <el-table-column label="操作" width="150" fixed="right">
          <template #default="{ row }">
            <el-button size="small" @click="openDetail(row)">档案</el-button>
            <el-dropdown trigger="click" @command="cmd => onAction(cmd, row)">
              <el-button size="small" type="primary" plain style="margin-left:6px">处置</el-button>
              <template #dropdown>
                <el-dropdown-menu>
                  <el-dropdown-item :command="row.status === 1 ? 'disable' : 'enable'">
                    {{ row.status === 1 ? '停用账号' : '恢复账号' }}
                  </el-dropdown-item>
                  <el-dropdown-item :command="row.is_blacklisted ? 'unblacklist' : 'blacklist'">
                    {{ row.is_blacklisted ? '解除黑名单' : '拉入黑名单' }}
                  </el-dropdown-item>
                  <el-dropdown-item command="reset">重置密码</el-dropdown-item>
                </el-dropdown-menu>
              </template>
            </el-dropdown>
          </template>
        </el-table-column>
      </el-table>

      <div class="pagination">
        <el-pagination
          v-model:current-page="page"
          v-model:page-size="limit"
          :page-sizes="[10, 20, 50, 100]"
          :total="total"
          layout="total, sizes, prev, pager, next, jumper"
          @size-change="fetchList"
          @current-change="fetchList"
        />
      </div>
    </el-card>

    <!-- 登录与风控 -->
    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="card-header">
          <span>登录与风控 · 近 24 小时</span>
          <div>
            <el-tag v-if="risk.fail_24h > 0" type="danger" size="small">失败/拦截 {{ risk.fail_24h }} 次</el-tag>
            <el-tag v-else type="success" size="small">暂无异常登录</el-tag>
            <el-button size="small" style="margin-left:8px" @click="openLogs">查看全部日志</el-button>
          </div>
        </div>
      </template>
      <div class="risk-grid">
        <div>
          <div class="risk-title">被反复尝试的账号</div>
          <el-table :data="risk.top_accounts || []" size="small" max-height="220" empty-text="暂无">
            <el-table-column prop="account" label="账号" min-width="140" />
            <el-table-column prop="times" label="次数" width="70" align="right" />
            <el-table-column prop="last_at" label="最近一次" width="150" />
          </el-table>
        </div>
        <div>
          <div class="risk-title">同一 IP 下多个账号</div>
          <el-table :data="risk.top_ips || []" size="small" max-height="220" empty-text="暂无">
            <el-table-column prop="ip" label="IP" min-width="140" />
            <el-table-column prop="accounts" label="账号数" width="80" align="right" />
            <el-table-column prop="times" label="登录次数" width="90" align="right" />
          </el-table>
        </div>
      </div>
    </el-card>

    <!-- 全量登录日志抽屉 -->
    <el-drawer v-model="logsVisible" title="会员登录日志" size="900px">
      <el-form :inline="true" :model="logSearch" size="small">
        <el-form-item label="关键词">
          <el-input v-model="logSearch.keyword" placeholder="手机/邮箱/IP/昵称" clearable style="width:180px" @keyup.enter="fetchLogs" />
        </el-form-item>
        <el-form-item label="结果">
          <el-select v-model="logSearch.result" placeholder="全部" clearable style="width:110px">
            <el-option label="成功" value="success" />
            <el-option label="新注册" value="new" />
            <el-option label="密码错" value="fail" />
            <el-option label="已拦截" value="blocked" />
            <el-option label="限频" value="throttled" />
          </el-select>
        </el-form-item>
        <el-form-item label="方式">
          <el-select v-model="logSearch.channel" placeholder="全部" clearable style="width:100px">
            <el-option label="手机" value="mobile" />
            <el-option label="邮箱" value="email" />
            <el-option label="订单号" value="order" />
          </el-select>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="fetchLogs">查询</el-button>
        </el-form-item>
      </el-form>

      <el-table :data="logs" v-loading="logsLoading" size="small" stripe>
        <el-table-column prop="created_at" label="时间" width="150" />
        <el-table-column prop="account" label="账号" min-width="130" />
        <el-table-column prop="nickname" label="会员" width="100">
          <template #default="{ row }">{{ row.nickname || (row.user_id ? '#' + row.user_id : '—') }}</template>
        </el-table-column>
        <el-table-column prop="channel" label="方式" width="70" />
        <el-table-column label="结果" width="90">
          <template #default="{ row }">
            <el-tag size="small" :type="['success', 'new'].includes(row.result) ? 'success' : 'danger'">
              {{ resultText(row.result) }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="ip" label="IP" width="130" />
        <el-table-column prop="ua" label="客户端" min-width="160" show-overflow-tooltip />
      </el-table>

      <div class="pagination">
        <el-pagination
          v-model:current-page="logPage"
          v-model:page-size="logLimit"
          :page-sizes="[20, 50, 100]"
          :total="logTotal"
          layout="total, sizes, prev, pager, next"
          @size-change="fetchLogs"
          @current-change="fetchLogs"
        />
      </div>
    </el-drawer>

    <!-- 会员档案抽屉 -->
    <el-drawer v-model="detailVisible" title="会员档案" size="620px">
      <div v-if="detail.user" v-loading="detailLoading">
        <div class="profile">
          <el-avatar :size="56" :src="detail.user.avatar">{{ (detail.user.nickname || 'U').charAt(0) }}</el-avatar>
          <div class="profile__main">
            <h3>{{ detail.user.nickname || '未命名' }}</h3>
            <p>
              ID {{ detail.user.id }}
              <span v-if="detail.user.mobile"> · {{ detail.user.mobile }}</span>
              <span v-if="detail.user.email"> · {{ detail.user.email }}</span>
            </p>
            <p class="muted">
              注册 {{ detail.user.created_at }} · 来源 {{ detail.user.source || '网站登录' }}
              <span v-if="detail.user.register_ip"> · IP {{ detail.user.register_ip }}</span>
            </p>
          </div>
        </div>

        <div class="mini-stats">
          <div><b>{{ detail.order_count }}</b><span>订单数</span></div>
          <div><b>{{ detail.paid_count }}</b><span>已付订单</span></div>
          <div><b>¥{{ detail.paid_amount }}</b><span>实付金额</span></div>
          <div><b>{{ detail.patterns_bought }}</b><span>购得图案</span></div>
        </div>

        <el-divider content-position="left">运营记录</el-divider>
        <el-form label-width="72px">
          <el-form-item label="备注">
            <el-input v-model="editForm.remark" type="textarea" :rows="2" maxlength="255" show-word-limit placeholder="谁介绍来的、投诉记录、特殊约定…" />
          </el-form-item>
          <el-form-item label="标签">
            <el-input v-model="editForm.tags" placeholder="逗号分隔，如：老客户,批发" maxlength="255" />
          </el-form-item>
          <el-form-item>
            <el-button type="primary" :loading="saving" @click="saveProfile">保存记录</el-button>
          </el-form-item>
        </el-form>

        <el-divider content-position="left">最近登录</el-divider>
        <el-table :data="detail.logins || []" size="small">
          <el-table-column prop="created_at" label="时间" width="160" />
          <el-table-column prop="channel" label="方式" width="80" />
          <el-table-column label="结果" width="90">
            <template #default="{ row }">
              <el-tag size="small" :type="row.result === 'success' || row.result === 'new' ? 'success' : 'danger'">
                {{ resultText(row.result) }}
              </el-tag>
            </template>
          </el-table-column>
          <el-table-column prop="ip" label="IP" />
        </el-table>

        <el-divider content-position="left">最近订单</el-divider>
        <el-table :data="detail.orders || []" size="small">
          <el-table-column label="订单号" min-width="180">
            <template #default="{ row }">
              <el-link type="primary" :underline="false" @click="gotoOrder(row.order_no)">{{ row.order_no }}</el-link>
            </template>
          </el-table-column>
          <el-table-column label="金额" width="90" align="right">
            <template #default="{ row }">¥{{ row.total_amount }}</template>
          </el-table-column>
          <el-table-column prop="created_at" label="下单时间" width="150" />
        </el-table>

        <el-divider content-position="left">
          站内消息（未读 {{ detailNotify.unread_count || 0 }} / 共 {{ detailNotify.total || 0 }}）
        </el-divider>
        <el-table :data="detailNotify.list || []" size="small" empty-text="暂无下发记录">
          <el-table-column prop="title" label="标题" min-width="150" />
          <el-table-column prop="content" label="内容" min-width="180" show-overflow-tooltip />
          <el-table-column label="状态" width="80">
            <template #default="{ row }">
              <el-tag size="small" :type="row.is_read ? 'info' : 'warning'">
                {{ row.is_read ? '已读' : '未读' }}
              </el-tag>
            </template>
          </el-table-column>
          <el-table-column prop="created_at" label="下发时间" width="150" />
        </el-table>
      </div>
    </el-drawer>

    <!-- 发站内消息 -->
    <el-dialog v-model="notifyVisible" title="给会员发消息" width="560px">
      <el-form label-width="88px">
        <el-form-item label="接收对象">
          <el-radio-group v-model="notifyForm.scope">
            <el-radio value="filter">当前筛选结果</el-radio>
            <el-radio value="all">全部会员</el-radio>
            <el-radio v-if="notifyForm.ids.length" value="ids">
              已选 {{ notifyForm.ids.length }} 人
            </el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item label="标题">
          <el-input v-model="notifyForm.title" maxlength="100" show-word-limit placeholder="例：会员等级权益说明" />
        </el-form-item>
        <el-form-item label="内容">
          <el-input
            v-model="notifyForm.content"
            type="textarea"
            :rows="4"
            maxlength="1000"
            show-word-limit
            placeholder="会员登录后在「会员中心 → 消息通知」看到这条内容"
          />
        </el-form-item>
        <el-alert
          v-if="notifyCount !== null"
          :title="`当前条件命中 ${notifyCount} 位会员（仅启用状态）`"
          type="info"
          :closable="false"
          show-icon
        />
      </el-form>
      <template #footer>
        <el-button @click="notifyVisible = false">取消</el-button>
        <el-button :loading="notifyLoading" @click="previewNotify">预览人数</el-button>
        <el-button type="primary" :loading="notifyLoading" @click="sendNotify">发送</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getMemberList, getMemberDetail, updateMember,
  changeMemberStatus, resetMemberPassword, getMemberLoginLogs,
  getMemberTrend, exportMembers, notifyMembers, getMemberNotifications
} from '@/api/member'

const router = useRouter()
const route = useRoute()

const list = ref([])
const total = ref(0)
const loading = ref(false)
const page = ref(1)
const limit = ref(20)
const stats = ref({})
const search = reactive({ keyword: '', status: null, has_mobile: null, tags: '', has_email: null, paid: null, start_time: '' })

const detailVisible = ref(false)
const detailLoading = ref(false)
const detail = ref({})
const detailNotify = ref({})
const editForm = reactive({ remark: '', tags: '' })
const saving = ref(false)

// 登录与风控
const risk = ref({})
const logsVisible = ref(false)
const logs = ref([])
const logTotal = ref(0)
const logPage = ref(1)
const logLimit = ref(20)
const logsLoading = ref(false)
const logSearch = reactive({ keyword: '', result: '', channel: '' })

// 会员结构（等级分布 + 30 天新增）
const trend = ref([])
const exporting = ref(false)

// 站内消息
const notifyVisible = ref(false)
const notifyLoading = ref(false)
const notifyCount = ref(null)
const notifyForm = reactive({ scope: 'filter', title: '', content: '', ids: [] })

const levelDist = computed(() => stats.value.level_dist || [])
const levelTotal = computed(() => levelDist.value.reduce((s, x) => s + Number(x.cnt || 0), 0) || 1)
const lvPct = (lv) => Math.round(Number(lv.cnt || 0) / levelTotal.value * 100)

const trendMax = computed(() => Math.max(1, ...trend.value.map(d => Number(d.count) || 0)))
const trendH = (v) => {
  const h = Math.round((Number(v) || 0) / trendMax.value * 56)
  return (h < 2 && v > 0 ? 2 : h) + 'px'
}
const trendSum = computed(() => trend.value.reduce((s, d) => s + Number(d.count || 0), 0))
const trendRange = computed(() => {
  if (!trend.value.length) return ''
  return trend.value[0].date.slice(5) + ' ~ ' + trend.value[trend.value.length - 1].date.slice(5)
})

const fetchTrend = async () => {
  try {
    const res = await getMemberTrend({ days: 30 })
    trend.value = res.data || []
  } catch (e) { /* 趋势图失败不影响主流程 */ }
}

const doExport = async () => {
  exporting.value = true
  try {
    const params = { page: 1, limit: 20 }
    Object.keys(search).forEach(k => {
      if (search[k] !== '' && search[k] !== null && search[k] !== undefined) params[k] = search[k]
    })
    const blob = await exportMembers(params)
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `会员-${fmtDate(new Date())}.csv`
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

/* ---------- 发站内消息 ---------- */
const notifyFilters = () => {
  const params = {}
  Object.keys(search).forEach(k => {
    if (search[k] !== '' && search[k] !== null && search[k] !== undefined) params[k] = search[k]
  })
  return params
}

const openNotify = () => {
  notifyForm.scope = 'filter'
  notifyForm.title = ''
  notifyForm.content = ''
  notifyCount.value = null
  notifyVisible.value = true
}

const notifyPayload = (dryRun) => {
  const p = { title: notifyForm.title, content: notifyForm.content, type: 'admin' }
  if (dryRun) p.dry_run = 1
  if (notifyForm.scope === 'ids') {
    p.user_ids = notifyForm.ids
  } else if (notifyForm.scope === 'all') {
    p.all = 1
  } else {
    p.all = 1
    Object.assign(p, notifyFilters())
  }
  return p
}

const previewNotify = async () => {
  notifyLoading.value = true
  try {
    const r = await notifyMembers(notifyPayload(true))
    notifyCount.value = r.data?.count ?? 0
    if (!notifyCount.value) ElMessage.warning('当前条件没有命中会员')
  } catch (e) {
    ElMessage.error(e?.message || '预览失败')
  } finally {
    notifyLoading.value = false
  }
}

const sendNotify = async () => {
  if (!notifyForm.title.trim()) return ElMessage.warning('请填写标题')
  if (!notifyForm.content.trim()) return ElMessage.warning('请填写内容')
  notifyLoading.value = true
  try {
    const r = await notifyMembers(notifyPayload(false))
    ElMessage.success(r.message || `已发送 ${r.data?.sent || 0} 条`)
    notifyVisible.value = false
    notifyCount.value = null
  } catch (e) {
    ElMessage.error(e?.message || '发送失败')
  } finally {
    notifyLoading.value = false
  }
}

const statCards = computed(() => [
  { key: 'all', label: '会员总数', value: stats.value.total ?? 0, clickable: true },
  { key: 'today', label: '今日新增', value: stats.value.today_new ?? 0, tone: 'up', clickable: true },
  { key: 'week', label: '近7日新增', value: stats.value.week_new ?? 0, clickable: true },
  { key: 'login7d', label: '7日登录活跃', value: stats.value.login_7d ?? 0, clickable: true },
  { key: 'mobile', label: '已绑手机', value: stats.value.with_mobile ?? 0, clickable: true },
  { key: 'email', label: '已绑邮箱', value: stats.value.with_email ?? 0, clickable: true },
  { key: 'paid', label: '付费会员', value: stats.value.paid_users ?? 0, tone: 'up', clickable: true },
  { key: 'income', label: '累计消费额', value: '¥' + (stats.value.total_income ?? 0) },
])

// 当前筛选的通俗说明，避免点了卡片后看不懂列表为什么变短
const filterChip = computed(() => {
  if (search.start_time && search.start_time === fmtDate(new Date())) return '今日新增'
  if (search.start_time) return search.start_time + ' 之后注册'
  if (search.has_mobile === 1) return '已绑手机'
  if (search.has_email === 1) return '已绑邮箱'
  if (search.paid === 1) return '付费会员'
  return ''
})

function fmtDate(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const applyStat = (key) => {
  search.keyword = ''
  search.status = null
  search.has_mobile = null
  search.has_email = null
  search.paid = null
  search.tags = ''
  search.start_time = ''

  if (key === 'today') {
    search.start_time = fmtDate(new Date())
  } else if (key === 'week') {
    const d = new Date()
    d.setDate(d.getDate() - 6)
    search.start_time = fmtDate(d)
  } else if (key === 'mobile') {
    search.has_mobile = 1
  } else if (key === 'email') {
    search.has_email = 1
  } else if (key === 'paid') {
    search.paid = 1
  } else if (key === 'login7d') {
    openLogs()
    return
  }

  page.value = 1
  fetchList()
}

const fetchRisk = async () => {
  try {
    const res = await getMemberLoginLogs({ limit: 1 })
    risk.value = res.data.risk || {}
  } catch (e) { /* 风控信息拿不到不影响主流程 */ }
}

const fetchLogs = async () => {
  logsLoading.value = true
  try {
    const params = { page: logPage.value, limit: logLimit.value }
    Object.keys(logSearch).forEach(k => {
      if (logSearch[k]) params[k] = logSearch[k]
    })
    const res = await getMemberLoginLogs(params)
    logs.value = res.data.list || []
    logTotal.value = res.data.total || 0
    if (res.data.risk) risk.value = res.data.risk
  } catch (e) {
    ElMessage.error(e.message || '加载登录日志失败')
  } finally {
    logsLoading.value = false
  }
}

const openLogs = () => {
  logsVisible.value = true
  logPage.value = 1
  fetchLogs()
}

const tagList = (tags) => String(tags || '').split(',').map(s => s.trim()).filter(Boolean)

const resultText = (r) => ({
  success: '成功', new: '新注册', fail: '密码错', blocked: '已拦截', throttled: '限频'
}[r] || r)

const fetchList = async () => {
  loading.value = true
  try {
    const params = { page: page.value, limit: limit.value }
    Object.keys(search).forEach(k => {
      if (search[k] !== '' && search[k] !== null && search[k] !== undefined) params[k] = search[k]
    })
    const res = await getMemberList(params)
    list.value = res.data.list || []
    total.value = res.data.total || 0
    stats.value = res.data.stats || {}
  } catch (e) {
    ElMessage.error(e.message || '加载失败')
  } finally {
    loading.value = false
  }
}

const resetSearch = () => {
  search.keyword = ''
  search.status = null
  search.has_mobile = null
  search.has_email = null
  search.paid = null
  search.tags = ''
  search.start_time = ''
  page.value = 1
  fetchList()
}

const openDetail = async (row) => {
  detailVisible.value = true
  detailLoading.value = true
  detailNotify.value = {}
  try {
    const res = await getMemberDetail(row.id)
    detail.value = res.data || {}
    editForm.remark = detail.value.user?.remark || ''
    editForm.tags = detail.value.user?.tags || ''
    getMemberNotifications(row.id, { page: 1, limit: 20 })
      .then(r => { detailNotify.value = r.data || {} })
      .catch(() => { detailNotify.value = {} })
  } catch (e) {
    ElMessage.error(e.message || '加载档案失败')
  } finally {
    detailLoading.value = false
  }
}

const saveProfile = async () => {
  if (!detail.value.user) return
  saving.value = true
  try {
    await updateMember(detail.value.user.id, { remark: editForm.remark, tags: editForm.tags })
    ElMessage.success('已保存')
    detail.value.user.remark = editForm.remark
    detail.value.user.tags = editForm.tags
    fetchList()
  } catch (e) {
    ElMessage.error(e.message || '保存失败')
  } finally {
    saving.value = false
  }
}

const onAction = async (cmd, row) => {
  if (cmd === 'reset') {
    try {
      const { value } = await ElMessageBox.prompt(
        `为「${row.nickname || row.mobile || row.id}」设置新密码（至少 6 位）`,
        '重置密码',
        { inputPattern: /^.{6,64}$/, inputErrorMessage: '密码需 6-64 位' }
      )
      await resetMemberPassword(row.id, value)
      ElMessage.success('密码已重置，该会员需重新登录')
    } catch (e) {
      if (e !== 'cancel') ElMessage.error(e.message || '重置失败')
    }
    return
  }

  const label = { disable: '停用', enable: '恢复', blacklist: '拉黑', unblacklist: '解除黑名单' }[cmd]
  try {
    await ElMessageBox.confirm(`确定要${label}该会员吗？`, '确认', { type: 'warning' })
  } catch (e) {
    return
  }
  try {
    await changeMemberStatus(row.id, cmd)
    ElMessage.success(`${label}成功`)
    fetchList()
  } catch (e) {
    ElMessage.error(e.message || '操作失败')
  }
}

onMounted(() => {
  const q = route.query.keyword
  if (q) {
    search.keyword = String(q)
  }
  fetchList()
  fetchRisk()
  fetchTrend()
})

// 从会员档案点订单号，直接跳到订单列表并按单号过滤（命中唯一一单会自动弹详情）
const gotoOrder = (orderNo) => {
  router.push({ path: '/order/list', query: { order_no: orderNo } })
}
</script>

<style scoped>
.stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; }
.stat { background: #fff; border: 1px solid #eef0f3; border-radius: 10px; padding: 14px 16px; }
.stat--click { cursor: pointer; transition: border-color .15s, box-shadow .15s, transform .15s; }
.stat--click:hover { border-color: #bfe3d6; box-shadow: 0 4px 14px rgba(15, 157, 117, .10); transform: translateY(-1px); }
.stat__label { font-size: 12px; color: #8a9099; }
.stat__value { font-size: 22px; font-weight: 700; margin-top: 6px; color: #1f2329; }
.stat__value.up { color: #0f9d75; }

.search-form { margin-bottom: 0; }
.card-header { display: flex; justify-content: space-between; align-items: center; }
.pagination { margin-top: 16px; display: flex; justify-content: flex-end; }

.who { display: flex; align-items: center; gap: 8px; }
.who__meta { display: flex; flex-direction: column; line-height: 1.35; }
.who__meta b { font-size: 13px; }
.who__meta span { font-size: 12px; color: #8a9099; }
.muted { color: #b6bcc4; }

.profile { display: flex; gap: 14px; align-items: center; }
.profile__main h3 { margin: 0 0 4px; font-size: 16px; }
.profile__main p { margin: 0; font-size: 12.5px; color: #5c6068; }

.mini-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-top: 16px; }
.mini-stats > div { background: #f7f8fa; border-radius: 8px; padding: 10px; text-align: center; }
.mini-stats b { display: block; font-size: 17px; }
.mini-stats span { font-size: 11.5px; color: #8a9099; }

.risk-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; }
.risk-title { font-size: 13px; font-weight: 600; color: #1f2329; margin-bottom: 8px; }

.header-right { display: flex; align-items: center; gap: 10px; }

.analysis { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; }
.analysis__col { min-width: 0; }
.analysis__title { font-size: 13px; font-weight: 600; color: #1f2329; margin-bottom: 12px; }

.lv-row { display: flex; align-items: center; gap: 10px; margin-bottom: 9px; font-size: 12.5px; }
.lv-name { width: 76px; color: #5c6068; flex: none; }
.lv-bar { flex: 1; height: 8px; background: #f2f4f7; border-radius: 4px; overflow: hidden; }
.lv-bar i { display: block; height: 100%; background: linear-gradient(90deg, #34d399, #0f9d75); border-radius: 4px; }
.lv-cnt { width: 44px; text-align: right; color: #1f2329; font-weight: 600; }

.mini-bars { display: flex; align-items: flex-end; gap: 3px; height: 62px; }
.mini-bar { flex: 1; display: flex; align-items: flex-end; height: 100%; }
.mini-bar i { display: block; width: 100%; background: #bfe3d6; border-radius: 2px 2px 0 0; min-height: 1px; }
.mini-bar:hover i { background: #0f9d75; }
.mini-foot { display: flex; justify-content: space-between; font-size: 11.5px; color: #8a9099; margin-top: 6px; }
</style>
