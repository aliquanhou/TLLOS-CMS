<template>
  <div v-loading="loading">
    <el-row :gutter="12" style="margin-bottom:16px">
      <el-col :xs="12" :sm="6">
        <el-card shadow="never" class="stat"><div class="num">{{ stats.total }}</div><div class="lb">媒体总数</div></el-card>
      </el-col>
      <el-col :xs="12" :sm="6">
        <el-card shadow="never" class="stat"><div class="num">{{ (stats.total_size / 1048576).toFixed(1) }} MB</div><div class="lb">占用空间</div></el-card>
      </el-col>
      <el-col :xs="12" :sm="6">
        <el-card shadow="never" class="stat"><div class="num">{{ stats.images }}</div><div class="lb">图片</div></el-card>
      </el-col>
      <el-col :xs="12" :sm="6">
        <el-card shadow="never" class="stat"><div class="num">{{ stats.referenced }}</div><div class="lb">被业务引用</div></el-card>
      </el-col>
    </el-row>

    <el-card shadow="never">
      <template #header>
        <div class="head">
          <span>媒体库</span>
          <div class="tools">
            <el-input
              v-model="query.keyword"
              placeholder="搜索文件名或路径"
              clearable
              style="width:240px"
              @keyup.enter="search"
              @clear="search"
            />
            <el-select v-model="query.mime" placeholder="全部类型" clearable style="width:130px" @change="search">
              <el-option label="图片" value="image/" />
              <el-option label="视频" value="video/" />
            </el-select>
            <el-button type="primary" @click="search">查询</el-button>
          </div>
        </div>
      </template>

      <div v-if="list.length" class="grid">
        <div v-for="m in list" :key="m.id" class="item">
          <div class="thumb">
            <el-image
              v-if="m.mime && m.mime.startsWith('image/')"
              :src="m.url"
              fit="cover"
              :preview-src-list="[m.url]"
              preview-teleported
            >
              <template #error><div class="noimg">无法预览</div></template>
            </el-image>
            <div v-else class="noimg">{{ m.ext || '文件' }}</div>
          </div>

          <div class="meta">
            <div class="name" :title="m.path">{{ m.name || m.path }}</div>
            <div class="sub">
              {{ m.width && m.height ? `${m.width}×${m.height}` : '—' }}
              · {{ formatSize(m.size) }}
              · {{ m.disk }}
            </div>
            <div class="foot">
              <el-tag v-if="m.ref_count > 0" size="small" type="success">引用 {{ m.ref_count }}</el-tag>
              <el-tag v-else size="small" type="info">未引用</el-tag>
              <el-button
                size="small"
                link
                type="danger"
                @click="remove(m)"
              >删除</el-button>
            </div>
          </div>
        </div>
      </div>

      <el-empty v-else description="没有匹配的媒体" />

      <el-pagination
        v-model:current-page="query.page"
        v-model:page-size="query.page_size"
        :total="total"
        :page-sizes="[24, 48, 96]"
        layout="total, sizes, prev, pager, next"
        style="margin-top:16px;justify-content:flex-end"
        @current-change="load"
        @size-change="search"
      />
    </el-card>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { getMediaList, getMediaStats, deleteMedia } from '@/api/systemExtra'

const loading = ref(false)
const list = ref([])
const total = ref(0)
const stats = ref({ total: 0, total_size: 0, images: 0, videos: 0, referenced: 0 })
const query = ref({ keyword: '', mime: '', page: 1, page_size: 24 })

const formatSize = n => {
  if (!n) return '0 B'
  if (n < 1024) return n + ' B'
  if (n < 1048576) return (n / 1024).toFixed(0) + ' KB'
  return (n / 1048576).toFixed(1) + ' MB'
}

const load = async () => {
  loading.value = true
  try {
    const res = await getMediaList(query.value)
    list.value = res.data.list || []
    total.value = res.data.total || 0
  } finally {
    loading.value = false
  }
}

const loadStats = async () => {
  const res = await getMediaStats()
  stats.value = res.data
}

const search = () => {
  query.value.page = 1
  load()
}

const remove = async m => {
  try {
    await ElMessageBox.confirm(
      m.ref_count > 0
        ? `「${m.name || m.path}」正被 ${m.ref_count} 处业务引用，删除会导致这些位置图片丢失。确定强制删除？`
        : `确定删除「${m.name || m.path}」？文件会从磁盘移除。`,
      '删除媒体',
      { type: 'warning' }
    )
  } catch (e) {
    return
  }

  try {
    // 被引用的媒体走后端引用保护，必须显式 force 才会真删
    await deleteMedia(m.id, m.ref_count > 0)
    ElMessage.success('已删除')
    await Promise.all([load(), loadStats()])
  } catch (e) {
    // 引用保护等业务错误由 request 拦截器统一提示
  }
}

onMounted(() => {
  load()
  loadStats()
})
</script>

<style scoped>
.stat { text-align: center; }
.stat .num { font-size: 22px; font-weight: 600; color: #303133; }
.stat .lb { font-size: 12px; color: #909399; margin-top: 4px; }
.head { display: flex; align-items: center; justify-content: space-between; }
.tools { display: flex; gap: 8px; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 12px; }
.item { border: 1px solid #ebeef5; border-radius: 6px; overflow: hidden; background: #fff; }
.thumb { height: 140px; background: #f5f7fa; display: flex; align-items: center; justify-content: center; }
.thumb :deep(.el-image) { width: 100%; height: 100%; }
.noimg { color: #c0c4cc; font-size: 12px; }
.meta { padding: 8px 10px; }
.name { font-size: 13px; color: #303133; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sub { font-size: 11px; color: #909399; margin-top: 3px; }
.foot { display: flex; align-items: center; justify-content: space-between; margin-top: 6px; }
</style>
