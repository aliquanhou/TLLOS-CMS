<template>
  <div>
    <el-card shadow="never">
      <template #header>
        <div class="head">
          <span>{{ meta.title }}</span>
          <div class="tools">
            <el-input
              v-model="query.keyword"
              placeholder="搜索标题或别名"
              clearable
              style="width:200px"
              @keyup.enter="search"
              @clear="search"
            />
            <el-button type="primary" @click="search">查询</el-button>
            <el-button :loading="exporting" @click="exportCsv">导出 CSV</el-button>
            <el-button type="primary" plain @click="create">新建{{ meta.one }}</el-button>
          </div>
        </div>
      </template>

      <!-- 类型切换：后台新建的内容类型也在这里出现，不必为每种类型加一个菜单 -->
      <div class="type-bar" v-if="types.length > 1">
        <label>内容类型</label>
        <select :value="postType" @change="onTypeChange">
          <option v-for="t in types" :key="t.key" :value="t.key">{{ t.label }}</option>
        </select>
        <span class="type-hint">共 {{ types.length }} 种类型</span>
      </div>

      <!-- 状态筛选：全部 | 已发布 | 草稿 | 回收站，用可点的标签条而不是下拉 -->
      <el-radio-group v-model="statusTab" size="small" class="status-tabs" @change="onTabChange">
        <el-radio-button label="all">全部</el-radio-button>
        <el-radio-button label="1">已发布</el-radio-button>
        <el-radio-button label="0">草稿</el-radio-button>
        <el-radio-button label="2">待审核</el-radio-button>
        <el-radio-button label="4">定时发布</el-radio-button>
        <el-radio-button label="5">私有</el-radio-button>
        <el-radio-button label="3">回收站</el-radio-button>
      </el-radio-group>

      <!-- 回收站提示条 -->
      <el-alert
        v-if="isTrash"
        type="warning"
        :closable="false"
        show-icon
        style="margin-bottom:12px"
        title="当前在回收站视图：内容不对外展示，可还原为草稿或彻底删除（不可恢复）"
      />

      <el-table v-loading="loading" :data="list" style="width:100%">
        <el-table-column prop="title" :label="meta.title" min-width="300">
          <template #default="{ row }">
            <div class="title-cell">
              <span class="t" :class="{ draft: row.status === 0 }">{{ row.title || '（无标题）' }}</span>
              <el-tag v-if="row.is_top" size="small" type="danger" effect="plain">置顶</el-tag>
            </div>
            <div class="slug">/{{ row.slug }}</div>
          </template>
        </el-table-column>

        <el-table-column label="分类" width="180">
          <template #default="{ row }">
            <el-tag v-for="t in row.terms" :key="t.id" size="small" style="margin:1px 3px 1px 0">{{ t.name }}</el-tag>
            <span v-if="!row.terms || !row.terms.length" class="dim">—</span>
          </template>
        </el-table-column>

        <el-table-column label="状态" width="96">
          <template #default="{ row }">
            <el-tag :type="statusType(row.status)" size="small" effect="light">{{ statusText(row.status) }}</el-tag>
          </template>
        </el-table-column>

        <el-table-column label="发布时间" width="170">
          <template #default="{ row }">{{ row.published_at || '—' }}</template>
        </el-table-column>

        <el-table-column prop="views" label="浏览" width="80" align="right" />

        <el-table-column label="操作" :width="isTrash ? 170 : 140" align="right">
          <template #default="{ row }">
            <template v-if="isTrash">
              <el-button v-if="row.can_edit !== false" link type="primary" @click="restore(row)">还原</el-button>
              <el-button v-if="row.can_delete !== false" link type="danger" @click="hardRemove(row)">彻底删除</el-button>
              <span v-if="row.can_edit === false" class="dim">无权限</span>
            </template>
            <template v-else>
              <el-button v-if="row.can_edit !== false" link type="primary" @click="edit(row)">编辑</el-button>
              <el-button v-if="row.can_delete !== false" link type="danger" @click="remove(row)">删除</el-button>
              <span v-if="row.can_edit === false" class="dim">只读</span>
            </template>
          </template>
        </el-table-column>
      </el-table>

      <div class="pager">
        <el-pagination
          v-model:current-page="query.page"
          :page-size="query.page_size"
          :total="total"
          layout="total, prev, pager, next"
          background
          @current-change="load"
        />
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getPostList,
  getPostTypes,
  deletePost,
  restorePost,
  forceDeletePost,
  downloadPostsCsv
} from '@/api/content'

const route = useRoute()
const router = useRouter()

// 类型来自三处：动态路由参数（自定义类型）> 路由 meta（文章/页面）> 兜底 post
const postType = computed(() => route.params.type || route.meta.postType || 'post')

// 后台新建的内容类型也要能在列表页切换过去，所以类型清单从接口取（含数据库里的类型）
const types = ref([])
const typeLabel = k => types.value.find(t => t.key === k)?.label || k

const loadTypes = async () => {
  try {
    const res = await getPostTypes()
    const raw = res.data || {}
    types.value = Array.isArray(raw) ? raw : Object.values(raw)
  } catch (e) {
    types.value = []
  }
}

// 内置两种类型有固定页面，其余类型走 /content/type/:type
const typePath = k =>
  k === 'post' ? '/content/posts' : k === 'page' ? '/content/pages' : `/content/type/${k}`

const onTypeChange = e => {
  const k = e.target.value
  if (k && k !== postType.value) router.push(typePath(k))
}

const meta = computed(() => ({
  title: typeLabel(postType.value),
  one: typeLabel(postType.value)
}))

const loading = ref(false)
const exporting = ref(false)
const list = ref([])
const total = ref(0)
const statusTab = ref('all')
const query = ref({ type: postType.value, keyword: '', status: '', page: 1, page_size: 20 })

const isTrash = computed(() => statusTab.value === '3')

const statusText = s =>
  ({ 0: '草稿', 1: '已发布', 2: '待审核', 3: '回收站', 4: '定时发布', 5: '私有' }[s] ?? '未知')
const statusType = s =>
  ({ 0: 'info', 1: 'success', 2: 'warning', 3: 'danger', 4: 'primary', 5: 'info' }[s] ?? 'info')

const onTabChange = () => {
  query.value.page = 1
  load()
}

const load = async () => {
  loading.value = true
  try {
    const params = { ...query.value, type: postType.value }
    params.status = statusTab.value === 'all' ? undefined : Number(statusTab.value)
    const res = await getPostList(params)
    list.value = res.data.list || []
    total.value = res.data.total || 0
  } finally {
    loading.value = false
  }
}

// 文章与页面复用同一组件，路由切换时需重新载入
watch(() => route.path, () => {
  query.value.type = postType.value
  query.value.keyword = ''
  statusTab.value = 'all'
  query.value.page = 1
  load()
})

const search = () => {
  query.value.page = 1
  load()
}

const edit = row => router.push({ path: '/content/edit', query: { id: row.id, type: postType.value } })

const create = () => router.push({ path: '/content/edit', query: { type: postType.value } })

const remove = async row => {
  try {
    await ElMessageBox.confirm(
      `「${row.title || '未命名'}」将移入回收站，前台立即下线，可在回收站还原。`,
      '移入回收站',
      { type: 'warning' }
    )
  } catch (e) {
    return
  }
  await deletePost(row.id)
  ElMessage.success('已移入回收站')
  load()
}

const restore = async row => {
  await restorePost(row.id)
  ElMessage.success('已还原为草稿')
  load()
}

const hardRemove = async row => {
  try {
    await ElMessageBox.confirm(
      `彻底删除「${row.title || '未命名'}」？正文、分类关系、历史版本、评论会一并删除，不可恢复。`,
      '彻底删除',
      { type: 'error', confirmButtonText: '彻底删除' }
    )
  } catch (e) {
    return
  }
  await forceDeletePost(row.id)
  ElMessage.success('已彻底删除')
  load()
}

const exportCsv = async () => {
  exporting.value = true
  try {
    const blob = await downloadPostsCsv({
      type: postType.value,
      status: statusTab.value === 'all' ? undefined : Number(statusTab.value)
    })
    const url = window.URL.createObjectURL(new Blob([blob], { type: 'text/csv;charset=utf-8' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `${postType.value}-${new Date().toISOString().slice(0, 10)}.csv`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    window.URL.revokeObjectURL(url)
    ElMessage.success('导出完成')
  } finally {
    exporting.value = false
  }
}

onMounted(async () => {
  await loadTypes()
  await load()
})
</script>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; }
.type-bar { display: flex; align-items: center; gap: 8px; margin: 0 0 12px; font-size: 13px; color: #606266; }
.type-bar select { min-width: 160px; height: 30px; padding: 0 8px; border: 1px solid #dcdfe6; border-radius: 4px; background: #fff; color: #303133; font-size: 13px; }
.type-bar .type-hint { color: #b0b3b8; font-size: 12px; }
.head > span { font-weight: 600; }
.tools { display: flex; gap: 8px; flex-wrap: wrap; }
.status-tabs { margin-bottom: 12px; }
.title-cell { display: flex; align-items: center; gap: 8px; }
.title-cell .t { font-weight: 500; }
.title-cell .t.draft { color: #909399; }
.slug { color: #b0b3b8; font-size: 12px; margin-top: 2px; }
.dim { color: #c0c4cc; }
.pager { display: flex; justify-content: flex-end; margin-top: 14px; }
</style>
