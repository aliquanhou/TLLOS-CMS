<template>
  <div v-loading="loading">
    <el-alert
      type="info"
      :closable="false"
      show-icon
      style="margin-bottom:16px"
      title="这里是内容层的译文：商品名、副标题、描述、详情，分类名，文章标题正文，会员等级名。译文只存在译文表里，不动主表原文；某个字段没有译文时前台自动回落上一级语言。"
    />

    <el-card shadow="never">
      <template #header>
        <div class="head">
          <div class="filters">
            <el-select v-model="type" size="small" style="width:150px" @change="loadPending">
              <el-option v-for="(label, key) in typeLabels" :key="key" :label="label" :value="key" />
            </el-select>
            <el-select v-model="locale" size="small" style="width:150px" @change="loadPending">
              <el-option v-for="l in locales" :key="l.locale" :label="`${l.native} (${l.locale})`" :value="l.locale" />
            </el-select>
            <el-button size="small" @click="loadPending">刷新</el-button>
          </div>
          <div class="stat" v-if="stat.total">
            <span>已译</span> <strong>{{ stat.translated }}</strong> / {{ stat.total }}
            <el-progress
              :percentage="Number(stat.percent || 0)"
              :status="Number(stat.percent || 0) >= 100 ? 'success' : undefined"
              :stroke-width="10"
              style="width:180px;display:inline-block;vertical-align:middle;margin-left:8px"
            />
          </div>
        </div>
      </template>

      <el-table :data="list" size="small" border>
        <el-table-column prop="id" label="ID" width="90" />
        <el-table-column label="原文（主表）" min-width="260">
          <template #default="{ row }">
            <div class="orig no-i18n">{{ row.value || row.title }}</div>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="120" align="center">
          <template #default="{ row }">
            <el-button size="small" type="primary" @click="openEdit(row)">翻译</el-button>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="!list.length" class="empty">
        {{ stat.total ? '这种语言下这一类的条目已全部翻译完成。' : '没有可翻译的条目。' }}
      </div>
    </el-card>

    <el-drawer v-model="drawer" :title="`翻译 · #${current.id}`" size="620px">
      <div v-loading="detailLoading">
        <el-form label-position="top">
          <el-form-item v-for="f in detail.fields" :key="f" :label="fieldLabel(f)">
            <div class="pair">
              <div class="src">
                <div class="src-label">原文</div>
                <div class="src-body"><span class="no-i18n">{{ detail.original?.[f] }}</span><span v-if="!detail.original?.[f]">（空）</span></div>
              </div>
              <el-input
                v-model="draft[f]"
                type="textarea"
                :autosize="{ minRows: 2, maxRows: 10 }"
                :placeholder="`填写 ${locale} 译文，留空则前台回落上一级语言`"
              />
            </div>
          </el-form-item>
        </el-form>
      </div>
      <template #footer>
        <el-button @click="drawer = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="save">保存译文</el-button>
      </template>
    </el-drawer>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getTranslationFields, getPendingTranslations, getTranslation, saveTranslation } from '@/api/language'

const typeLabels = {
  product: '商品',
  category: '商品分类',
  post: '文章',
  term: '分类法术语',
  user_level: '会员等级'
}
const fieldLabels = {
  name: '名称',
  subtitle: '副标题',
  description: '描述',
  detail: '详情（HTML）',
  title: '标题',
  summary: '摘要',
  content: '正文',
  slug: '别名'
}

const loading = ref(false)
const detailLoading = ref(false)
const saving = ref(false)
const drawer = ref(false)

const type = ref('product')
const locale = ref('en')
const locales = ref([])
const list = ref([])
const stat = reactive({ total: 0, translated: 0, percent: 0 })
const current = reactive({ id: null })
const detail = reactive({ fields: [], original: {} })
const draft = reactive({})

const fieldLabel = f => fieldLabels[f] || f

const loadMeta = async () => {
  const d = await getTranslationFields()
  locales.value = d.locales || []
  if (locales.value.length && !locales.value.some(l => l.locale === locale.value)) {
    locale.value = locales.value[0].locale
  }
}

const loadPending = async () => {
  loading.value = true
  try {
    const d = (await getPendingTranslations(type.value, { locale: locale.value, limit: 100 })) || {}
    list.value = d.list || []
    stat.total = d.total || 0
    stat.translated = d.translated || 0
    stat.percent = d.percent || 0
  } catch (e) {
    ElMessage.error('待译清单加载失败：' + (e.message || e))
  } finally {
    loading.value = false
  }
}

const openEdit = async row => {
  current.id = row.id
  drawer.value = true
  detailLoading.value = true
  Object.keys(draft).forEach(k => delete draft[k])
  try {
    const d = await getTranslation(type.value, row.id)
    detail.fields = d.fields || []
    detail.original = d.original || {}
    const t = (d.translations || {})[locale.value] || {}
    detail.fields.forEach(f => { draft[f] = t[f] || '' })
  } finally {
    detailLoading.value = false
  }
}

const save = async () => {
  saving.value = true
  try {
    await saveTranslation(type.value, current.id, { locale: locale.value, fields: { ...draft } })
    ElMessage.success('已保存')
    drawer.value = false
    await loadPending()
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  await loadMeta()
  await loadPending()
})
</script>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.filters { display: flex; gap: 8px; align-items: center; }
.stat { color: #606266; font-size: 13px; }
.orig { white-space: pre-wrap; word-break: break-word; color: #303133; }
.empty { padding: 24px; text-align: center; color: #909399; }
.pair { display: flex; flex-direction: column; gap: 8px; width: 100%; }
.src { background: #f5f7fa; border-radius: 4px; padding: 8px 10px; }
.src-label { font-size: 12px; color: #909399; margin-bottom: 4px; }
.src-body { white-space: pre-wrap; word-break: break-word; font-size: 13px; color: #303133; max-height: 180px; overflow: auto; }
</style>
