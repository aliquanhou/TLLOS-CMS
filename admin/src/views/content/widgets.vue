<template>
  <div v-loading="loading">
    <el-alert
      type="info"
      :closable="false"
      show-icon
      style="margin-bottom:16px"
      title="小工具是页面上可以自己拼的组件块：侧栏、正文之后、页脚三栏。前台是服务端直出（有利于收录），改完刷新页面即生效。"
    />

    <!-- 区域切换 -->
    <div class="areas">
      <button
        v-for="a in areas"
        :key="a.key"
        class="area"
        :class="{ on: activeArea === a.key }"
        @click="switchArea(a.key)"
      >
        <span class="area__name">{{ a.label }}</span>
        <span class="area__n">{{ a.items.length }}</span>
      </button>
    </div>

    <div class="hint" v-if="currentArea">{{ currentArea.hint }}</div>

    <el-row :gutter="16">
      <!-- 左：已放的小工具 -->
      <el-col :xs="24" :md="14">
        <el-card shadow="never">
          <template #header>
            <div class="card-head">
              <span>已放置（按顺序从上到下）</span>
              <span class="card-head__n">{{ items.length }} 个</span>
            </div>
          </template>

          <el-empty v-if="!items.length" description="这个区域还空着，右边挑一个组件加进来" :image-size="80" />

          <div v-for="(w, i) in items" :key="w.id" class="wrow" :class="{ off: w.status !== 1 }">
            <div class="wrow__main">
              <div class="wrow__title">
                {{ w.title || '（无标题）' }}
                <el-tag size="small" effect="plain">{{ typeLabel(w.type) }}</el-tag>
                <el-tag v-if="w.status !== 1" size="small" type="info">已隐藏</el-tag>
              </div>
              <div class="wrow__sum">{{ summary(w) }}</div>
            </div>
            <div class="wrow__ops">
              <el-button link size="small" :disabled="i === 0" @click="move(i, -1)">上移</el-button>
              <el-button link size="small" :disabled="i === items.length - 1" @click="move(i, 1)">下移</el-button>
              <el-button link size="small" @click="toggle(w)">{{ w.status === 1 ? '隐藏' : '显示' }}</el-button>
              <el-button link size="small" type="primary" @click="edit(w)">编辑</el-button>
              <el-button link size="small" type="danger" @click="remove(w)">删除</el-button>
            </div>
          </div>
        </el-card>
      </el-col>

      <!-- 右：新增 / 编辑 -->
      <el-col :xs="24" :md="10">
        <el-card shadow="never">
          <template #header>
            <div class="card-head">
              <span>{{ editingId ? '编辑小工具' : '添加小工具' }}</span>
              <el-button v-if="editingId" link size="small" @click="resetForm">取消编辑</el-button>
            </div>
          </template>

          <div class="field">
            <label>类型</label>
            <div class="types">
              <button
                v-for="(def, key) in types"
                :key="key"
                class="type"
                :class="{ on: form.type === key, locked: !!editingId }"
                :disabled="!!editingId && form.type !== key"
                @click="pickType(key)"
              >
                {{ def.label }}
              </button>
            </div>
            <div class="type-desc" v-if="form.type">{{ types[form.type].desc }}</div>
          </div>

          <div class="field">
            <label>标题（可空）</label>
            <el-input v-model="form.title" maxlength="120" show-word-limit placeholder="显示在块顶部的小标题" />
          </div>

          <div v-for="(def, key) in currentFields" :key="key" class="field">
            <label>{{ def.label }}</label>
            <el-input
              v-if="def.kind === 'textarea'"
              v-model="form.settings[key]"
              type="textarea"
              :rows="def.rows || 5"
              :placeholder="def.placeholder || ''"
            />
            <el-input
              v-else-if="def.kind === 'number'"
              v-model.number="form.settings[key]"
              type="number"
              :min="def.min"
              :max="def.max"
            />
            <select v-else-if="def.kind === 'select'" v-model="form.settings[key]" class="native-select">
              <option v-for="(label, val) in def.options" :key="val" :value="val">{{ label }}</option>
            </select>
          </div>

          <div class="submit">
            <el-button type="primary" :loading="saving" @click="save">
              {{ editingId ? '保存修改' : '添加到「' + (currentArea ? currentArea.label : '') + '」' }}
            </el-button>
          </div>
        </el-card>
      </el-col>
    </el-row>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getWidgets, createWidget, updateWidget, deleteWidget, toggleWidget, reorderWidgets
} from '@/api/content'

const loading = ref(false)
const saving = ref(false)
const areas = ref([])
const types = ref({})
const activeArea = ref('sidebar')
const editingId = ref(null)

const form = ref({ type: 'text', title: '', settings: {} })

const currentArea = computed(() => areas.value.find(a => a.key === activeArea.value))
const items = computed(() => (currentArea.value ? currentArea.value.items : []))
const currentFields = computed(() => (form.value.type && types.value[form.value.type] ? types.value[form.value.type].fields : {}))

const typeLabel = (t) => (types.value[t] ? types.value[t].label : t)

const summary = (w) => {
  const s = w.settings || {}
  switch (w.type) {
    case 'text': return (s.body || '').replace(/\s+/g, ' ').slice(0, 70) || '（空）'
    case 'html': return (s.html || '').replace(/<[^>]+>/g, '').slice(0, 70) || '（空）'
    case 'links': return ((s.links || '').split('\n').filter(Boolean).length) + ' 条链接'
    case 'recent': return `最新 ${s.limit || 5} 条 · ${s.post_type === 'product' ? '花型商品' : s.post_type === 'all' ? '全部类型' : '文章'}`
    case 'categories': return s.taxonomy === 'product_cat' ? '花型分类' : '文章分类'
    case 'search': return '搜索框'
    default: return ''
  }
}

const load = async () => {
  loading.value = true
  try {
    const res = await getWidgets()
    areas.value = res.data.areas || []
    types.value = res.data.types || {}
    if (!areas.value.find(a => a.key === activeArea.value) && areas.value.length) {
      activeArea.value = areas.value[0].key
    }
  } finally {
    loading.value = false
  }
}

const switchArea = (key) => {
  activeArea.value = key
  resetForm()
}

const pickType = (key) => {
  if (editingId.value) return
  form.value.type = key
  const fields = types.value[key] ? types.value[key].fields : {}
  const s = {}
  Object.keys(fields).forEach((k) => {
    s[k] = fields[k].kind === 'number' ? (fields[k].default ?? 5) : (fields[k].default ?? '')
  })
  form.value.settings = s
}

const resetForm = () => {
  editingId.value = null
  form.value = { type: 'text', title: '', settings: {} }
  pickType('text')
}

const edit = (w) => {
  editingId.value = w.id
  form.value = { type: w.type, title: w.title || '', settings: { ...(w.settings || {}) } }
  // 老数据可能缺字段，按类型定义补齐，避免输入框 v-model 到 undefined
  const fields = types.value[w.type] ? types.value[w.type].fields : {}
  Object.keys(fields).forEach((k) => {
    if (form.value.settings[k] === undefined) {
      form.value.settings[k] = fields[k].kind === 'number' ? (fields[k].default ?? 5) : ''
    }
  })
}

const save = async () => {
  if (!form.value.type) {
    ElMessage.warning('先选一个类型')
    return
  }
  saving.value = true
  try {
    const payload = {
      area: activeArea.value,
      type: form.value.type,
      title: form.value.title,
      settings: form.value.settings
    }
    if (editingId.value) {
      await updateWidget(editingId.value, payload)
      ElMessage.success('已保存')
    } else {
      await createWidget(payload)
      ElMessage.success('已添加')
    }
    resetForm()
    await load()
    activeArea.value = payload.area
  } finally {
    saving.value = false
  }
}

const toggle = async (w) => {
  await toggleWidget(w.id)
  await load()
  ElMessage.success(w.status === 1 ? '已隐藏' : '已显示')
}

const remove = async (w) => {
  await ElMessageBox.confirm(`删除「${w.title || typeLabel(w.type)}」后，前台这一块会立即消失。`, '确认删除', { type: 'warning' })
  await deleteWidget(w.id)
  ElMessage.success('已删除')
  await load()
}

const move = async (i, dir) => {
  const arr = [...items.value]
  const j = i + dir
  if (j < 0 || j >= arr.length) return
  ;[arr[i], arr[j]] = [arr[j], arr[i]]
  currentArea.value.items = arr
  await reorderWidgets(activeArea.value, arr.map(x => x.id))
  ElMessage.success('顺序已保存')
  await load()
}

onMounted(() => {
  resetForm()
  load()
})
</script>

<style scoped>
.areas { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 10px; }
.area {
  display: flex; align-items: center; gap: 8px; cursor: pointer;
  background: #fff; border: 1px solid #e4e7ed; border-radius: 8px;
  padding: 8px 14px; font-size: 13px; color: #303133;
}
.area:hover { border-color: #b9c0cc; }
.area.on { border-color: var(--el-color-primary); color: var(--el-color-primary); box-shadow: 0 0 0 2px rgba(64,158,255,.12); }
.area__n { font-size: 11px; background: #f2f3f5; border-radius: 9px; padding: 1px 7px; color: #606266; }
.area.on .area__n { background: var(--el-color-primary); color: #fff; }
.hint { font-size: 12px; color: #909399; margin-bottom: 14px; line-height: 1.7; }
.card-head { display: flex; align-items: center; justify-content: space-between; font-size: 14px; }
.card-head__n { font-size: 12px; color: #909399; }
.wrow { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 12px 0; border-bottom: 1px dashed #ebeef5; }
.wrow:last-child { border-bottom: 0; padding-bottom: 0; }
.wrow.off { opacity: .55; }
.wrow__title { font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.wrow__sum { font-size: 12px; color: #909399; margin-top: 4px; line-height: 1.6; }
.wrow__ops { display: flex; align-items: center; gap: 2px; flex-shrink: 0; }
.field { margin-bottom: 14px; }
.field > label { display: block; font-size: 12px; color: #606266; margin-bottom: 6px; }
.types { display: flex; gap: 6px; flex-wrap: wrap; }
.type { font-size: 12px; padding: 5px 11px; border-radius: 6px; border: 1px solid #dcdfe6; background: #fff; cursor: pointer; color: #303133; }
.type.on { border-color: var(--el-color-primary); color: var(--el-color-primary); background: rgba(64,158,255,.06); }
.type.locked:not(.on) { opacity: .45; cursor: not-allowed; }
.type-desc { font-size: 12px; color: #909399; margin-top: 8px; line-height: 1.7; }
.native-select { width: 100%; height: 32px; border: 1px solid #dcdfe6; border-radius: 6px; padding: 0 8px; font-size: 13px; color: #303133; background: #fff; }
.submit { margin-top: 18px; }
</style>
