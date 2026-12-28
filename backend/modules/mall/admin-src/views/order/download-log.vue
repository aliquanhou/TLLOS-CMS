<template>
  <div class="dl-ledger">
    <!-- 说明：在线下载是唯一交付方式，这里存的是每次下载的凭证 -->
    <el-row :gutter="16" class="stat-row">
      <el-col :xs="12" :sm="6"><div class="stat-card"><div class="stat-num">{{ stats.total }}</div><div class="stat-label">累计下载次数</div></div></el-col>
      <el-col :xs="12" :sm="6"><div class="stat-card"><div class="stat-num">{{ stats.today }}</div><div class="stat-label">今日下载</div></div></el-col>
      <el-col :xs="12" :sm="6"><div class="stat-card"><div class="stat-num">{{ stats.orders }}</div><div class="stat-label">涉及订单</div></div></el-col>
      <el-col :xs="12" :sm="6"><div class="stat-card"><div class="stat-num">{{ stats.users }}</div><div class="stat-label">涉及会员</div></div></el-col>
    </el-row>

    <el-card shadow="never">
      <template #header>
        <div class="hd">
          <span>下载凭证台账</span>
          <span class="hd-tip">客户付款后在线下载得到的每个文件，系统都会在这里留一条记录，可作交付凭证</span>
        </div>
      </template>

      <el-form :inline="true" class="search-form">
        <el-form-item label="关键词">
          <el-input v-model="query.keyword" placeholder="订单号 / 账号 / 图案 / IP" clearable style="width:220px" @keyup.enter="reload" />
        </el-form-item>
        <el-form-item label="开始">
          <el-date-picker v-model="query.start" type="date" value-format="YYYY-MM-DD" placeholder="起始日期" style="width:150px" />
        </el-form-item>
        <el-form-item label="结束">
          <el-date-picker v-model="query.end" type="date" value-format="YYYY-MM-DD" placeholder="结束日期" style="width:150px" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="reload">搜索</el-button>
          <el-button @click="reset">重置</el-button>
          <el-button @click="exportCsv">导出 CSV</el-button>
        </el-form-item>
      </el-form>

      <el-table :data="list" border v-loading="loading" empty-text="暂无下载记录">
        <el-table-column prop="id" label="ID" width="70" align="center" />
        <el-table-column prop="created_at" label="下载时间" width="165" align="center" />
        <el-table-column prop="order_no" label="订单号" width="200" />
        <el-table-column prop="account" label="账号" width="130" />
        <el-table-column prop="product_name" label="图案" min-width="180" show-overflow-tooltip />
        <el-table-column prop="file_name" label="交付文件" min-width="160" show-overflow-tooltip />
        <el-table-column prop="size_text" label="大小" width="90" align="center" />
        <el-table-column prop="source" label="来源" width="100" align="center" />
        <el-table-column prop="ip" label="IP" width="130" />
      </el-table>

      <div class="pager">
        <el-pagination
          background
          layout="total, sizes, prev, pager, next"
          :total="total"
          :page-size="query.page_size"
          :current-page="query.page"
          :page-sizes="[20, 50, 100]"
          @current-change="onPage"
          @size-change="onSize"
        />
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getDownloadLogs, exportDownloadLogs } from '@/api/downloadLog'

const list = ref([])
const total = ref(0)
const loading = ref(false)
const stats = reactive({ total: 0, today: 0, orders: 0, users: 0 })
const query = reactive({ keyword: '', start: '', end: '', page: 1, page_size: 20 })

const fetchList = async () => {
  loading.value = true
  try {
    const res = await getDownloadLogs(query)
    const d = res.data || {}
    list.value = d.list || []
    total.value = d.total || 0
    Object.assign(stats, d.stats || {})
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '加载下载凭证失败')
  } finally {
    loading.value = false
  }
}

const reload = () => { query.page = 1; fetchList() }
const reset = () => { query.keyword = ''; query.start = ''; query.end = ''; reload() }
const onPage = p => { query.page = p; fetchList() }
const onSize = s => { query.page_size = s; query.page = 1; fetchList() }
const exportCsv = async () => {
  try {
    const res = await exportDownloadLogs({ keyword: query.keyword, start: query.start, end: query.end })
    const blob = new Blob([res], { type: 'text/csv;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `下载凭证-${new Date().toISOString().slice(0, 10)}.csv`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
  } catch (e) {
    ElMessage.error('导出失败，请稍后再试')
  }
}

onMounted(fetchList)
</script>

<style scoped>
.stat-row { margin-bottom: 16px; }
.stat-card { background: #fff; border-radius: 8px; padding: 18px 20px; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
.stat-num { font-size: 26px; font-weight: 600; color: #1890ff; line-height: 1.2; }
.stat-label { margin-top: 6px; font-size: 13px; color: #8c8c8c; }
.hd { display: flex; align-items: baseline; gap: 12px; flex-wrap: wrap; }
.hd-tip { font-size: 12px; color: #999; }
.search-form { margin-bottom: 12px; }
.pager { margin-top: 16px; display: flex; justify-content: flex-end; }
</style>
