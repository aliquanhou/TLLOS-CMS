<template>
  <el-card shadow="never">
    <template #header>
      <div class="hd">
        <span>301 / 302 跳转</span>
        <el-button type="primary" @click="openEdit(null)">新增跳转</el-button>
      </div>
    </template>

    <el-alert
      type="warning"
      :closable="false"
      show-icon
      title="只做「旧地址 → 新地址」的搬迁，不要用它做活动页临时跳转"
      description="301 是永久：搜索引擎会把旧地址的权重与收录过继给新地址，用错了撤不回来（撤掉后旧地址仍是死链）。临时活动请用 302。"
      style="margin-bottom:16px"
    />

    <div class="bar">
      <el-input
        v-model="keyword"
        placeholder="按来源路径或目标地址搜索"
        clearable
        style="width:320px"
        @keyup.enter="load"
        @clear="load"
      />
      <el-button @click="load">搜索</el-button>
      <span class="tip">命中次数（hits）能看出这条规则到底有没有人走，长期为 0 的规则可以删。</span>
    </div>

    <el-table v-loading="loading" :data="list" size="small" border>
      <el-table-column prop="from_path" label="来源路径" min-width="240" show-overflow-tooltip />
      <el-table-column label="目标地址" min-width="240" show-overflow-tooltip>
        <template #default="{ row }">
          <a :href="row.to_url" target="_blank" rel="noopener">{{ row.to_url }}</a>
        </template>
      </el-table-column>
      <el-table-column prop="code" label="状态码" width="90">
        <template #default="{ row }">
          <el-tag size="small" :type="row.code === 301 ? 'success' : 'warning'">{{ row.code }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="hits" label="命中" width="80" />
      <el-table-column label="启用" width="80">
        <template #default="{ row }">
          <el-tag size="small" :type="row.enabled ? 'success' : 'info'">{{ row.enabled ? '是' : '否' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="note" label="备注" min-width="160" show-overflow-tooltip />
      <el-table-column label="操作" width="150" fixed="right">
        <template #default="{ row }">
          <el-button link type="primary" @click="openEdit(row)">编辑</el-button>
          <el-button link type="danger" @click="remove(row)">删除</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-pagination
      v-model:current-page="page"
      :page-size="pageSize"
      :total="total"
      layout="total, prev, pager, next"
      style="margin-top:12px;justify-content:flex-end"
      @current-change="load"
    />

    <el-dialog v-model="editVisible" :title="form.id ? '编辑跳转' : '新增跳转'" width="600px">
      <el-form :model="form" label-width="100px">
        <el-form-item label="来源路径" required>
          <el-input v-model="form.from_path" placeholder="/old-page" />
          <div class="tip">只写路径，不带域名；支持前缀 /old/*</div>
        </el-form-item>
        <el-form-item label="目标地址" required>
          <el-input v-model="form.to_url" placeholder="/new-page 或 https://shop.tllos.com/new-page" />
        </el-form-item>
        <el-form-item label="状态码">
          <el-radio-group v-model="form.code">
            <el-radio :value="301">301 永久（搬迁、合并页面）</el-radio>
            <el-radio :value="302">302 临时</el-radio>
          </el-radio-group>
        </el-form-item>
        <el-form-item label="启用">
          <el-switch v-model="form.enabled" :active-value="1" :inactive-value="0" />
        </el-form-item>
        <el-form-item label="备注">
          <el-input v-model="form.note" placeholder="为什么跳、谁要求的" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="editVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submit">保存</el-button>
      </template>
    </el-dialog>
  </el-card>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { getSeoRedirects, saveSeoRedirect, deleteSeoRedirect } from '@/api/seo'

const list = ref([])
const total = ref(0)
const page = ref(1)
const pageSize = 20
const keyword = ref('')
const loading = ref(false)
const editVisible = ref(false)
const saving = ref(false)
const form = ref({})

const load = async () => {
  loading.value = true
  try {
    const r = await getSeoRedirects({ keyword: keyword.value, page: page.value, page_size: pageSize })
    list.value = r.data?.list || []
    total.value = r.data?.total || 0
  } finally {
    loading.value = false
  }
}

const openEdit = (row) => {
  form.value = row ? { ...row } : { from_path: '', to_url: '', code: 301, enabled: 1, note: '' }
  editVisible.value = true
}

const submit = async () => {
  saving.value = true
  try {
    await saveSeoRedirect(form.value)
    ElMessage.success('已保存')
    editVisible.value = false
    load()
  } finally {
    saving.value = false
  }
}

const remove = async (row) => {
  await ElMessageBox.confirm(`删除 ${row.from_path} → ${row.to_url}？删除后旧地址会变 404。`, '确认', { type: 'warning' })
  await deleteSeoRedirect(row.id)
  ElMessage.success('已删除')
  load()
}

onMounted(load)
</script>

<style scoped>
.hd { display: flex; align-items: center; justify-content: space-between }
.bar { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; flex-wrap: wrap }
.tip { color: #909399; font-size: 12px; line-height: 1.6; margin-top: 4px }
</style>
