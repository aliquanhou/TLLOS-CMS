<template>
  <div v-loading="loading">
    <el-alert
      type="info"
      :closable="false"
      show-icon
      style="margin-bottom:16px"
      title="语言是一份数据，不是一个开关。启用一种语言，前台的 /&lt;语言段&gt;/ 路径、切换器、内容译文都会自动生效；界面词条来自该语言的 PO 语言包，内容译文在「内容翻译」页维护。"
    />

    <el-card shadow="never">
      <template #header>
        <div class="head">
          <span>站点语言</span><span class="head-sub">源语言：{{ baseLocale }}</span>
          <div>
            <el-button size="small" :loading="compiling" @click="compile">编译语言包</el-button>
            <el-button size="small" type="primary" @click="openCreate">新增语言</el-button>
          </div>
        </div>
      </template>

      <el-table :data="rows" size="small" border>
        <el-table-column label="语言" min-width="150">
          <template #default="{ row }">
            <div class="lang-name">
              <strong>{{ row.native }}</strong>
              <span class="sub">{{ row.name }} · {{ row.locale }}</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column prop="code" label="URL 段" width="100" />
        <el-table-column label="方向" width="80" align="center">
          <template #default="{ row }">{{ row.direction === 'rtl' ? '从右到左' : '从左到右' }}</template>
        </el-table-column>
        <el-table-column label="状态" width="150">
          <template #default="{ row }">
            <el-tag v-if="row.is_default" size="small" type="success">默认语言</el-tag>
            <el-tag v-else-if="row.enabled" size="small" type="primary">已启用</el-tag>
            <el-tag v-else size="small" type="info">未启用</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="界面词条覆盖率" min-width="190">
          <template #default="{ row }">
            <div v-if="covOf(row)" class="cov">
              <el-progress
                :percentage="Number(covOf(row).percent || 0)"
                :status="Number(covOf(row).percent || 0) >= 100 ? 'success' : undefined"
                :stroke-width="10"
              />
              <span class="cov-num">{{ covOf(row).translated }}/{{ covOf(row).base }}</span>
            </div>
            <span v-else class="muted">—</span>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="300" align="center">
          <template #default="{ row }">
            <el-button v-if="!row.is_default && !row.enabled" size="small" type="primary" @click="toggle(row, true)">启用</el-button>
            <el-button v-if="!row.is_default && row.enabled" size="small" @click="toggle(row, false)">停用</el-button>
            <el-button v-if="!row.is_default && !row.enabled" size="small" @click="setDefault(row)">设为默认</el-button>
            <el-button size="small" @click="exportMissing(row)">导出缺词</el-button>
            <el-button v-if="!row.is_default" size="small" type="danger" plain @click="remove(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <div class="tip">
        新增语言后系统会自动生成 <code>po/{{ '{locale}' }}/</code> 语言包骨架；译者只需填 msgstr，编译后前台立即可用。
        未翻译的词条会按 目标语言 → 英文 → 源语言 逐级回落，不会出现空白。
      </div>
    </el-card>

    <el-dialog v-model="createVisible" title="新增语言" width="480px">
      <el-form :model="form" label-width="110px">
        <el-form-item label="locale">
          <el-input v-model="form.locale" placeholder="ja / pt_BR / zh_TW" />
        </el-form-item>
        <el-form-item label="URL 段">
          <el-input v-model="form.code" placeholder="ja / pt-br（留空自动生成）" />
        </el-form-item>
        <el-form-item label="本地名">
          <el-input v-model="form.native" placeholder="日本語（切换器上显示的名字）" />
        </el-form-item>
        <el-form-item label="中文名">
          <el-input v-model="form.name" placeholder="日语（后台列表显示）" />
        </el-form-item>
        <el-form-item label="书写方向">
          <el-radio-group v-model="form.direction">
            <el-radio label="ltr">从左到右</el-radio>
            <el-radio label="rtl">从右到左</el-radio>
          </el-radio-group>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="createVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submitCreate">创建</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getLanguages, createLanguage, updateLanguage, deleteLanguage,
  compileLanguagePack, downloadMissing
} from '@/api/language'

const loading = ref(false)
const compiling = ref(false)
const saving = ref(false)
const createVisible = ref(false)
const rows = ref([])
const baseLocale = ref('zh_CN')

const form = reactive({ locale: '', code: '', native: '', name: '', direction: 'ltr' })

// 覆盖率：PackService 按域返回，_total 是所有域的合计
const covOf = row => (row.coverage && row.coverage._total) || null

const load = async () => {
  loading.value = true
  try {
    const d = await getLanguages()
    console.warn('[DBG languages]', JSON.stringify(d).slice(0, 300))
    rows.value = d.languages || []
    baseLocale.value = d.base_locale || 'zh_CN'
  } catch (e) {
    ElMessage.error('语言列表加载失败：' + (e.message || e))
  } finally {
    loading.value = false
  }
}

const openCreate = () => {
  Object.assign(form, { locale: '', code: '', native: '', name: '', direction: 'ltr' })
  createVisible.value = true
}

const submitCreate = async () => {
  if (!form.locale || !form.native) {
    ElMessage.warning('locale 和本地名必填')
    return
  }
  saving.value = true
  try {
    const res = await createLanguage({ ...form })
    ElMessage.success(res.message || '语言已创建')
    createVisible.value = false
    await load()
  } finally {
    saving.value = false
  }
}

const toggle = async (row, enabled) => {
  await updateLanguage(row.locale, { enabled })
  ElMessage.success(enabled ? '已启用' : '已停用')
  await load()
}

const setDefault = async row => {
  await ElMessageBox.confirm(`把 ${row.native} 设为站点默认语言？原文内容将按该语言展示。`, '确认')
  await updateLanguage(row.locale, { is_default: true })
  ElMessage.success('默认语言已切换')
  await load()
}

const remove = async row => {
  await ElMessageBox.confirm(`删除 ${row.native}？该语言的语言包与内容译文会一并清理。`, '确认', { type: 'warning' })
  await deleteLanguage(row.locale)
  ElMessage.success('已删除')
  await load()
}

const compile = async () => {
  compiling.value = true
  try {
    await compileLanguagePack()
    ElMessage.success('语言包已编译')
    await load()
  } finally {
    compiling.value = false
  }
}

const exportMissing = async row => {
  try {
    const blob = await downloadMissing(row.locale, 'site')
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `${row.locale}-site-missing.po`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e) {
    ElMessage.error('导出失败，可能没有缺词')
  }
}

onMounted(load)
</script>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; gap: 8px; }\n.head-sub { color: #909399; font-size: 12px; margin-left: 8px; }
.lang-name { display: flex; flex-direction: column; }
.lang-name .sub { color: #909399; font-size: 12px; }
.cov { display: flex; align-items: center; gap: 8px; }
.cov :deep(.el-progress) { flex: 1; }
.cov-num { font-size: 12px; color: #606266; white-space: nowrap; }
.muted { color: #c0c4cc; }
.tip { margin-top: 12px; color: #909399; font-size: 12px; line-height: 1.7; }
</style>
