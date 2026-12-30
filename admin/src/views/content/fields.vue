<template>
  <div class="fields-page">
    <div class="page-head">
      <div>
        <h2>内容字段</h2>
        <p>
          内容类型决定一条内容能填什么；字段是数据不是代码，加完立刻能用。
          <b>计算字段</b>由其它字段算出来（例如：总针数 = 花宽 × 路数），改一个数其它全跟着对。
        </p>
      </div>
      <div class="head-acts">
        <button class="btn" @click="openType(null)">+ 新建内容类型</button>
        <button class="btn btn--primary" @click="openField(null)">+ 添加字段</button>
      </div>
    </div>

    <div class="cols">
      <!-- 左：内容类型 -->
      <aside class="types">
        <div class="types-head">内容类型（{{ types.length }}）</div>
        <div
          v-for="t in types"
          :key="t.key"
          :class="['titem', { active: t.key === cur }]"
          @click="pick(t.key)"
        >
          <span class="tname">{{ t.label }}</span>
          <span class="tkey">{{ t.key }}</span>
          <span class="tcount">{{ t.fields.length }}</span>
        </div>
      </aside>

      <!-- 右：字段 -->
      <main class="body" v-if="currentType">
        <div class="type-card">
          <div class="type-main">
            <h3>
              {{ currentType.label }}
              <em v-if="currentType.is_builtin">内置</em>
              <em v-else class="custom">自定义</em>
            </h3>
            <p>{{ currentType.description || '还没有写说明' }}</p>
            <div class="type-meta">
              <span>标识 <code>{{ currentType.key }}</code></span>
              <span>归档页 {{ currentType.has_archive ? '开' : '关' }}</span>
              <span>状态 {{ currentType.status ? '启用' : '停用' }}</span>
            </div>
          </div>
          <div class="type-acts">
            <button class="btn" @click="openType(currentType)">编辑类型</button>
            <button
              v-if="!currentType.is_builtin"
              class="btn btn--danger"
              @click="removeType(currentType)"
            >
              删除类型
            </button>
          </div>
        </div>

        <!-- 字段表单 -->
        <div v-if="form.open" class="panel">
          <div class="panel-head">
            {{ form.id ? '编辑字段' : '添加字段' }}
            <span>{{ form.id ? '标识与类型不可改（改了就换了一个字段）' : '标识用小写字母开头，只能小写字母数字下划线' }}</span>
          </div>
          <div class="grid2">
            <label>
              <span>名称</span>
              <input v-model="form.label" placeholder="例：花宽" />
            </label>
            <label>
              <span>标识</span>
              <input v-model="form.key" :disabled="!!form.id" placeholder="例：pattern_width" />
            </label>
            <label>
              <span>类型</span>
              <select v-model="form.type" :disabled="!!form.id">
                <option v-for="(name, k) in fieldTypes" :key="k" :value="k">{{ name }}</option>
              </select>
            </label>
            <label>
              <span>默认值</span>
              <input v-model="form.default_value" placeholder="可空" />
            </label>
          </div>

          <div v-if="form.type === 'number'" class="grid3">
            <label><span>单位</span><input v-model="form.unit" placeholder="针 / 色 / 克" /></label>
            <label><span>最小值</span><input v-model="form.min" type="number" /></label>
            <label><span>最大值</span><input v-model="form.max" type="number" /></label>
          </div>

          <label v-if="form.type === 'select'" class="full">
            <span>选项（一行一个，<code>值|显示名</code>）</span>
            <textarea v-model="form.options_text" rows="4" placeholder="low|低&#10;mid|中&#10;high|高"></textarea>
          </label>

          <label v-if="form.type === 'computed'" class="full">
            <span>公式（只能用数字字段的标识、四则运算与 ceil/floor/round/abs/min/max/sqrt）</span>
            <input v-model="form.formula" placeholder="例：pattern_width * 4" />
            <small v-if="numericKeys.length">可引用：{{ numericKeys.join('、') }}</small>
            <small v-else>当前类型还没有数字字段，先加一个数字字段</small>
          </label>

          <div class="checks">
            <label><input type="checkbox" v-model="form.required" /> 必填</label>
            <label><input type="checkbox" v-model="form.show_in_front" /> 前台显示（生成参数表）</label>
            <label><input type="checkbox" v-model="form.status" /> 启用</label>
          </div>

          <!-- C-03：这三个开关决定前台能不能按这个字段筛选/排序 -->
          <div class="checks">
            <label><input type="checkbox" v-model="form.filterable" /> 可筛选（前台出筛选项）</label>
            <label><input type="checkbox" v-model="form.sortable" /> 可排序</label>
            <label><input type="checkbox" v-model="form.searchable" /> 可搜索</label>
          </div>

          <div class="panel-foot">
            <button class="btn" @click="form.open = false">取消</button>
            <button class="btn btn--primary" :disabled="saving" @click="saveField">
              {{ saving ? '保存中…' : '保存' }}
            </button>
          </div>
        </div>

        <!-- 字段列表 -->
        <div class="table-wrap">
          <table class="ftable">
            <thead>
              <tr>
                <th style="width: 150px">名称</th>
                <th style="width: 150px">标识</th>
                <th style="width: 104px">类型</th>
                <th>取值 / 公式</th>
                <th style="width: 66px">前台</th>
                <th style="width: 66px">状态</th>
                <th style="width: 208px">操作</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(f, i) in currentType.fields" :key="f.id">
                <td class="strong">{{ f.label }}</td>
                <td><code>{{ f.key }}</code></td>
                <td>
                  <span :class="['tag', f.type === 'computed' ? 'tag--calc' : '']">
                    {{ fieldTypes[f.type] || f.type }}
                  </span>
                </td>
                <td class="muted cell-ellipsis">{{ describe(f) }}</td>
                <td>
                  <span :class="['dot', f.show_in_front ? 'on' : '']"></span>
                </td>
                <td>
                  <span :class="['dot', f.status ? 'on' : '']"></span>
                </td>
                <td class="ops">
                  <button class="link" :disabled="i === 0" @click="move(i, -1)">上移</button>
                  <button
                    class="link"
                    :disabled="i === currentType.fields.length - 1"
                    @click="move(i, 1)"
                  >
                    下移
                  </button>
                  <button class="link" @click="openField(f)">编辑</button>
                  <button class="link link--danger" @click="removeField(f)">删除</button>
                </td>
              </tr>
              <tr v-if="!currentType.fields.length">
                <td colspan="7" class="empty">
                  这个类型还没有字段。点右上「添加字段」开始；想让前台自动出参数表，勾上「前台显示」。
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </main>
    </div>

    <!-- 内容类型表单 -->
    <div v-if="typeForm.open" class="modal-mask" @click.self="typeForm.open = false">
      <div class="modal">
        <h3>{{ typeForm.isNew ? '新建内容类型' : '编辑内容类型' }}</h3>
        <div class="grid2">
          <label><span>名称</span><input v-model="typeForm.label" placeholder="例：案例" /></label>
          <label>
            <span>标识</span>
            <input v-model="typeForm.key" :disabled="!typeForm.isNew" placeholder="例：case" />
          </label>
        </div>
        <label class="full"><span>说明</span><input v-model="typeForm.description" /></label>
        <div class="checks">
          <label><input type="checkbox" v-model="typeForm.has_archive" /> 有归档页</label>
          <label><input type="checkbox" v-model="typeForm.status" /> 启用</label>
        </div>
        <div class="panel-foot">
          <button class="btn" @click="typeForm.open = false">取消</button>
          <button class="btn btn--primary" :disabled="saving" @click="saveType">保存</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getFields,
  createField,
  updateField,
  deleteField,
  reorderFields,
  createContentType,
  updateContentType,
  deleteContentType,
} from '@/api/content'

const types = ref([])
const fieldTypes = ref({})
const cur = ref('')
const saving = ref(false)

const currentType = computed(() => types.value.find(t => t.key === cur.value) || null)

const numericKeys = computed(() => {
  if (!currentType.value) return []
  return currentType.value.fields.filter(f => f.type === 'number').map(f => f.key)
})

const blankForm = () => ({
  open: false,
  id: null,
  label: '',
  key: '',
  type: 'text',
  formula: '',
  default_value: '',
  options_text: '',
  unit: '',
  min: '',
  max: '',
  required: false,
  show_in_front: false,
  filterable: true,
  sortable: true,
  searchable: true,
  status: true,
})

const form = reactive(blankForm())

const typeForm = reactive({
  open: false,
  isNew: true,
  key: '',
  label: '',
  description: '',
  has_archive: true,
  status: true,
})

async function load(keepKey) {
  const res = await getFields()
  types.value = res.data.types || []
  fieldTypes.value = res.data.fieldTypes || {}
  if (keepKey && types.value.some(t => t.key === keepKey)) {
    cur.value = keepKey
  } else if (!types.value.some(t => t.key === cur.value)) {
    cur.value = types.value[0]?.key || ''
  }
}

function pick(key) {
  cur.value = key
  form.open = false
}

function describe(f) {
  if (f.type === 'computed') return '= ' + (f.formula || '')
  if (f.type === 'select') {
    const opts = Array.isArray(f.options) ? f.options.map(o => (o && o.label) || o) : []
    return opts.join(' / ')
  }
  if (f.type === 'number') {
    const o = f.options || {}
    const parts = []
    if (o.unit) parts.push('单位 ' + o.unit)
    if (o.min !== undefined && o.min !== null) parts.push('≥' + o.min)
    if (o.max !== undefined && o.max !== null) parts.push('≤' + o.max)
    if (f.default_value) parts.push('默认 ' + f.default_value)
    return parts.join(' · ') || '—'
  }
  return f.default_value ? '默认 ' + f.default_value : '—'
}

function openField(f) {
  Object.assign(form, blankForm(), { open: true })
  if (f) {
    const o = f.options || {}
    Object.assign(form, {
      id: f.id,
      label: f.label,
      key: f.key,
      type: f.type,
      formula: f.formula || '',
      default_value: f.default_value || '',
      unit: (f.type === 'number' && o.unit) || '',
      min: f.type === 'number' && o.min !== undefined && o.min !== null ? o.min : '',
      max: f.type === 'number' && o.max !== undefined && o.max !== null ? o.max : '',
      options_text:
        f.type === 'select' && Array.isArray(f.options)
          ? f.options.map(x => (x.label && x.label !== x.value ? `${x.value}|${x.label}` : x.value)).join('\n')
          : '',
      required: !!f.required,
      show_in_front: !!f.show_in_front,
      filterable: !!f.filterable,
      sortable: !!f.sortable,
      searchable: !!f.searchable,
      status: !!f.status,
    })
  }
}

async function saveField() {
  if (!form.label.trim() || !form.key.trim()) {
    ElMessage.warning('名称和标识都要填')
    return
  }
  const payload = {
    post_type: cur.value,
    label: form.label.trim(),
    key: form.key.trim(),
    type: form.type,
    formula: form.formula,
    default_value: form.default_value,
    options_text: form.options_text,
    unit: form.unit,
    min: form.min === '' ? null : form.min,
    max: form.max === '' ? null : form.max,
    required: form.required ? 1 : 0,
    show_in_front: form.show_in_front ? 1 : 0,
    filterable: form.filterable ? 1 : 0,
    sortable: form.sortable ? 1 : 0,
    searchable: form.searchable ? 1 : 0,
    status: form.status ? 1 : 0,
  }
  saving.value = true
  try {
    if (form.id) {
      await updateField(form.id, payload)
    } else {
      await createField(payload)
    }
    ElMessage.success('已保存')
    form.open = false
    await load(cur.value)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function removeField(f) {
  try {
    await ElMessageBox.confirm(
      `删除字段「${f.label}」会同时删掉所有内容在这个字段上填的值，确定吗？`,
      '删除字段',
      { type: 'warning' }
    )
  } catch (e) {
    return
  }
  await deleteField(f.id)
  ElMessage.success('已删除')
  await load(cur.value)
}

async function move(i, dir) {
  const list = [...currentType.value.fields]
  const j = i + dir
  if (j < 0 || j >= list.length) return
  ;[list[i], list[j]] = [list[j], list[i]]
  await reorderFields(cur.value, list.map(f => f.id))
  await load(cur.value)
}

function openType(t) {
  if (!t) {
    Object.assign(typeForm, {
      open: true,
      isNew: true,
      key: '',
      label: '',
      description: '',
      has_archive: true,
      status: true,
    })
    return
  }
  Object.assign(typeForm, {
    open: true,
    isNew: false,
    key: t.key,
    label: t.label,
    description: t.description || '',
    has_archive: !!t.has_archive,
    status: !!t.status,
  })
}

async function saveType() {
  if (!typeForm.label.trim() || !typeForm.key.trim()) {
    ElMessage.warning('名称和标识都要填')
    return
  }
  saving.value = true
  try {
    if (typeForm.isNew) {
      await createContentType({
        key: typeForm.key.trim(),
        label: typeForm.label.trim(),
        description: typeForm.description,
        has_archive: typeForm.has_archive ? 1 : 0,
        status: typeForm.status ? 1 : 0,
      })
      cur.value = typeForm.key.trim()
    } else {
      await updateContentType(typeForm.key, {
        label: typeForm.label.trim(),
        description: typeForm.description,
        has_archive: typeForm.has_archive ? 1 : 0,
        status: typeForm.status ? 1 : 0,
      })
    }
    ElMessage.success('已保存')
    typeForm.open = false
    await load(cur.value)
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

async function removeType(t) {
  try {
    await ElMessageBox.confirm(`删除内容类型「${t.label}」会一起删掉它的字段定义，确定吗？`, '删除类型', {
      type: 'warning',
    })
  } catch (e) {
    return
  }
  try {
    await deleteContentType(t.key)
    ElMessage.success('已删除')
    cur.value = ''
    await load()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '删除失败')
  }
}

onMounted(() => load(cur.value))
</script>

<style scoped>
.fields-page { padding: 18px 22px 40px; }
.page-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; margin-bottom: 16px; }
.page-head h2 { margin: 0 0 6px; font-size: 20px; }
.page-head p { margin: 0; color: #8a8f99; font-size: 13px; line-height: 1.7; max-width: 760px; }
.page-head b { color: #1a1a1a; }
.head-acts { display: flex; gap: 8px; flex-shrink: 0; }

.cols { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 16px; align-items: start; }

.types { background: #fff; border: 1px solid #ececf0; border-radius: 10px; overflow: hidden; }
.types-head { padding: 12px 14px; font-size: 12px; color: #8a8f99; border-bottom: 1px solid #f2f2f5; }
.titem {
  display: flex; align-items: center; gap: 8px; padding: 11px 14px;
  cursor: pointer; border-left: 3px solid transparent; font-size: 14px;
}
.titem:hover { background: #fafafc; }
.titem.active { background: #fff5f4; border-left-color: #d8342a; }
.tname { font-weight: 600; }
.tkey { color: #b0b4bd; font-size: 12px; font-family: ui-monospace, Menlo, monospace; }
.tcount { margin-left: auto; background: #f2f2f5; color: #6b7280; border-radius: 9px; padding: 1px 7px; font-size: 12px; }

.body { display: flex; flex-direction: column; gap: 14px; }
.type-card {
  background: #fff; border: 1px solid #ececf0; border-radius: 10px; padding: 16px 18px;
  display: flex; justify-content: space-between; gap: 16px; align-items: flex-start;
}
.type-card h3 { margin: 0 0 6px; font-size: 16px; display: flex; align-items: center; gap: 8px; }
.type-card h3 em {
  font-style: normal; font-size: 11px; font-weight: 400; padding: 1px 7px;
  border-radius: 4px; background: #eef2ff; color: #4b5bd6;
}
.type-card h3 em.custom { background: #fff3e8; color: #c26a16; }
.type-card p { margin: 0 0 8px; color: #8a8f99; font-size: 13px; }
.type-meta { display: flex; gap: 14px; font-size: 12px; color: #8a8f99; }
.type-meta code { background: #f5f5f8; padding: 1px 6px; border-radius: 4px; }
.type-acts { display: flex; gap: 8px; flex-shrink: 0; }

.panel { background: #fff; border: 1px solid #ececf0; border-radius: 10px; padding: 16px 18px; }
.panel-head { font-size: 14px; font-weight: 600; margin-bottom: 14px; }
.panel-head span { font-weight: 400; color: #a0a4ad; font-size: 12px; margin-left: 10px; }
.grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 12px; }
label { display: block; font-size: 13px; }
label.full { margin-top: 12px; }
label > span { display: block; color: #6b7280; margin-bottom: 5px; font-size: 12px; }
label small { display: block; color: #a0a4ad; font-size: 12px; margin-top: 5px; }
input, select, textarea {
  width: 100%; box-sizing: border-box; padding: 8px 10px; border: 1px solid #e2e2e8;
  border-radius: 6px; font-size: 13px; font-family: inherit; background: #fff; color: #1a1a1a;
}
input:disabled { background: #f7f7f9; color: #a0a4ad; }
input:focus, select:focus, textarea:focus { outline: none; border-color: #d8342a; }
.checks { display: flex; gap: 20px; margin-top: 14px; font-size: 13px; }
.checks label { display: flex; align-items: center; gap: 6px; }
.checks input { width: auto; }
.panel-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 16px; }

.table-wrap { background: #fff; border: 1px solid #ececf0; border-radius: 10px; overflow: hidden; }
.ftable { width: 100%; border-collapse: collapse; font-size: 13px; }
.ftable th {
  text-align: left; font-weight: 500; color: #8a8f99; font-size: 12px;
  padding: 11px 12px; border-bottom: 1px solid #f2f2f5; background: #fcfcfd;
}
.ftable td { padding: 11px 12px; border-bottom: 1px solid #f7f7f9; vertical-align: middle; }
.ftable tr:last-child td { border-bottom: 0; }
.ftable .strong { font-weight: 600; }
.muted { color: #8a8f99; }
.cell-ellipsis { max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ftable code { background: #f5f5f8; padding: 1px 6px; border-radius: 4px; font-size: 12px; }
.tag { display: inline-block; white-space: nowrap; font-size: 12px; background: #f2f2f5; color: #5b6068; padding: 2px 8px; border-radius: 4px; }
.tag--calc { background: #eef2ff; color: #4b5bd6; }
.dot { display: inline-block; width: 7px; height: 7px; border-radius: 50%; background: #d9dbe0; }
.dot.on { background: #22a06b; }
.ops { white-space: nowrap; }
.link { background: none; border: 0; color: #4b5bd6; font-size: 12px; cursor: pointer; padding: 2px 5px; white-space: nowrap; }
.link:disabled { color: #d9dbe0; cursor: not-allowed; }
.link--danger { color: #d8342a; }
.empty { text-align: center; color: #a0a4ad; padding: 34px 12px; }

.btn {
  padding: 7px 14px; border: 1px solid #e2e2e8; background: #fff; border-radius: 7px;
  font-size: 13px; cursor: pointer; color: #363a42;
}
.btn:hover { border-color: #c9cbd2; }
.btn--primary { background: #d8342a; border-color: #d8342a; color: #fff; }
.btn--primary:hover { background: #c02c23; }
.btn--primary:disabled { opacity: 0.6; cursor: default; }
.btn--danger { color: #d8342a; border-color: #f3cfcb; }
.btn--danger:hover { background: #fff5f4; }

.modal-mask {
  position: fixed; inset: 0; background: rgba(16, 18, 22, 0.42);
  display: flex; align-items: center; justify-content: center; z-index: 2000;
}
.modal {
  width: 520px; max-width: 92vw; background: #fff; border-radius: 12px; padding: 20px 22px;
}
.modal h3 { margin: 0 0 16px; font-size: 16px; }

@media (max-width: 1100px) {
  .cols { grid-template-columns: 1fr; }
  .types { display: flex; overflow-x: auto; }
  .types-head { display: none; }
  .titem { border-left: 0; border-bottom: 3px solid transparent; white-space: nowrap; }
  .titem.active { border-bottom-color: #d8342a; }
  .grid2, .grid3 { grid-template-columns: 1fr; }
}
</style>
