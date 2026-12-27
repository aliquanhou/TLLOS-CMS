<template>
  <el-card shadow="never">
    <template #header><span>操作日志</span>
      <span class="hint">只记改动了数据的动作（登录、内容增删改、权限与模块变更），只读请求不进日志</span>
    </template>
    <el-form :inline="true" class="search-form">
      <el-form-item label="关键词"><el-input v-model="query.keyword" placeholder="管理员/模块/内容" clearable style="width:180px" /></el-form-item>
      <el-form-item label="模块">
        <el-select v-model="query.module" placeholder="全部" clearable style="width:150px">
          <el-option v-for="m in facets.modules" :key="m" :value="m" :label="moduleLabel(m)" />
        </el-select>
      </el-form-item>
      <el-form-item label="动作">
        <el-select v-model="query.action" placeholder="全部" clearable style="width:130px">
          <el-option v-for="a in facets.actions" :key="a" :value="a" :label="a" />
        </el-select>
      </el-form-item>
      <el-form-item label="时间">
        <el-date-picker v-model="range" type="daterange" value-format="YYYY-MM-DD" start-placeholder="开始" end-placeholder="结束" style="width:230px" />
      </el-form-item>
      <el-form-item><el-button type="primary" @click="search">搜索</el-button><el-button @click="resetQuery">重置</el-button></el-form-item>
    </el-form>
    <el-table :data="list" border v-loading="loading" size="small">
      <el-table-column prop="id" label="ID" width="70" align="center" />
      <el-table-column prop="admin_name" label="管理员" width="110" />
      <el-table-column label="模块" width="110">
        <template #default="{ row }">{{ moduleLabel(row.module) }}</template>
      </el-table-column>
      <el-table-column prop="action" label="动作" width="150" />
      <el-table-column prop="content" label="操作内容" min-width="280" show-overflow-tooltip />
      <el-table-column prop="ip" label="IP" width="130" />
      <el-table-column prop="created_at" label="时间" width="165" align="center" />
    </el-table>
    <el-pagination v-model:current-page="query.page" v-model:page-size="query.limit" :total="total" :page-sizes="[20,50,100]" layout="total, sizes, prev, pager, next, jumper" @size-change="fetchList" @current-change="fetchList" style="margin-top:16px;justify-content:flex-end" />
  </el-card>
</template>
<script setup>
import { ref, reactive, onMounted } from 'vue'
import { getLogList } from '@/api/system'
import request from '@/utils/request'

const list = ref([]); const total = ref(0); const loading = ref(false)
const range = ref([])
const facets = reactive({ modules: [], actions: [] })
const query = reactive({ page:1, limit:20, keyword:'', module:null, action:null, date_from:null, date_to:null })

// 后台路径第一段 → 人话；认不出来的原样显示，不做假映射
const LABELS = {
  posts:'内容', content:'内容', media:'媒体', users:'会员', order:'订单', product:'商品',
  modules:'模块', roles:'权限', admins:'管理员', settings:'设置', config:'设置',
  system:'系统', theme:'主题', widgets:'小工具', menus:'菜单', taxonomy:'分类',
  fields:'字段', related:'相关', auth:'登录', '登录':'登录',
}
const moduleLabel = (m) => LABELS[m] || m || '—'

const fetchFacets = async () => {
  try { const res = await request.get('/system/logs/facets'); facets.modules = res.data.modules || []; facets.actions = res.data.actions || [] } catch (e) {}
}
const fetchList = async () => {
  loading.value = true
  try {
    query.date_from = range.value?.[0] || null
    query.date_to = range.value?.[1] || null
    const res = await getLogList(query)
    list.value = res.data.list || []; total.value = res.data.total || 0
  } finally { loading.value = false }
}
const search = () => { query.page = 1; fetchList() }
const resetQuery = () => { Object.assign(query,{page:1,limit:20,keyword:'',module:null,action:null,date_from:null,date_to:null}); range.value = []; fetchList() }
onMounted(() => { fetchFacets(); fetchList() })
</script>
<style scoped>
.search-form{margin-bottom:16px}
.hint{float:right;color:#909399;font-size:12px}
</style>
