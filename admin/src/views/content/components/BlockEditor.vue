<template>
  <div class="block-editor">
    <div v-if="!blocks.length" class="empty">
      <p class="empty-title">还没有内容块</p>
      <p class="empty-desc">正文由内容块组成，网页、PDF 报价单读的是同一份结构，不会出现两边不一致。</p>
    </div>

    <div v-for="(block, index) in blocks" :key="block.__k" class="blk">
      <div class="blk-head">
        <span class="blk-icon">{{ def(block.type).icon || '▢' }}</span>
        <span class="blk-label">{{ def(block.type).label || block.type }}</span>
        <span class="blk-type">{{ block.type }}</span>
        <span class="blk-spacer" />
        <el-button link :disabled="index === 0" @click="move(index, -1)">上移</el-button>
        <el-button link :disabled="index === blocks.length - 1" @click="move(index, 1)">下移</el-button>
        <el-button link @click="duplicate(index)">复制</el-button>
        <el-button link type="danger" @click="remove(index)">删除</el-button>
      </div>

      <div class="blk-body">
        <template v-for="field in def(block.type).fields" :key="field.name">
          <!-- 文本 / 富文本 / 多行 -->
          <div v-if="['text', 'textarea', 'richtext'].includes(field.type)" class="field">
            <label class="field-label">
              {{ field.label }}<span v-if="field.required" class="req">*</span>
            </label>
            <el-input
              v-model="block.data[field.name]"
              :type="field.type === 'text' ? 'text' : 'textarea'"
              :rows="field.type === 'richtext' ? 6 : 3"
              :placeholder="field.type === 'richtext' ? '支持 HTML，如 <p>段落</p>' : ''"
            />
          </div>

          <!-- 数字 -->
          <div v-else-if="field.type === 'number'" class="field">
            <label class="field-label">{{ field.label }}</label>
            <el-input-number v-model="block.data[field.name]" :min="0" style="width:100%" />
          </div>

          <!-- 下拉（选项少，用标签条，避免弹层定位问题） -->
          <div v-else-if="field.type === 'select'" class="field">
            <label class="field-label">{{ field.label }}</label>
            <el-radio-group v-model="block.data[field.name]" size="small">
              <el-radio-button
                v-for="o in field.options || []"
                :key="o.value"
                :value="o.value"
              >{{ o.label }}</el-radio-button>
            </el-radio-group>
          </div>

          <!-- 图片地址（带缩略预览） -->
          <div v-else-if="field.type === 'media'" class="field">
            <label class="field-label">
              {{ field.label }}<span v-if="field.required" class="req">*</span>
            </label>
            <div class="media-row">
              <el-input v-model="block.data[field.name]" placeholder="/images/xxx.jpg 或 https://" />
              <img v-if="block.data[field.name]" :src="block.data[field.name]" class="thumb" alt="" />
            </div>
          </div>

          <!-- 重复项（图集等） -->
          <div v-else-if="field.type === 'repeater'" class="field">
            <label class="field-label">
              {{ field.label }}<span v-if="field.required" class="req">*</span>
              <span class="count">（{{ (block.data[field.name] || []).length }}）</span>
            </label>
            <div class="rep">
              <div
                v-for="(item, i) in block.data[field.name] || []"
                :key="i"
                class="rep-item"
              >
                <div class="rep-fields">
                  <div v-for="sub in field.item || []" :key="sub.name" class="rep-field">
                    <span class="rep-label">{{ sub.label }}</span>
                    <el-input v-model="item[sub.name]" size="small" />
                  </div>
                </div>
                <div class="rep-actions">
                  <img v-if="item.url" :src="item.url" class="thumb-sm" alt="" />
                  <el-button link type="danger" @click="block.data[field.name].splice(i, 1)">移除</el-button>
                </div>
              </div>
              <el-button size="small" @click="addRepeater(block, field)">+ 添加一项</el-button>
            </div>
          </div>

          <!-- 表格（参数表 / 机台兼容） -->
          <div v-else-if="field.type === 'table'" class="field">
            <label class="field-label">
              {{ field.label }}<span v-if="field.required" class="req">*</span>
              <span class="count">（{{ (block.data[field.name] || []).length }} 行）</span>
            </label>
            <table class="grid">
              <thead>
                <tr>
                  <th v-for="col in field.columns || []" :key="col.name" :style="{ width: col.width }">
                    {{ col.label }}
                  </th>
                  <th style="width:64px">操作</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(row, ri) in block.data[field.name] || []" :key="ri">
                  <td v-for="col in field.columns || []" :key="col.name">
                    <el-input v-model="row[col.name]" size="small" />
                  </td>
                  <td>
                    <el-button link type="danger" @click="block.data[field.name].splice(ri, 1)">删</el-button>
                  </td>
                </tr>
              </tbody>
            </table>
            <el-button size="small" style="margin-top:6px" @click="addRow(block, field)">+ 添加一行</el-button>
          </div>
        </template>
      </div>
    </div>

    <el-button type="primary" plain @click="pickerOpen = !pickerOpen">
      {{ pickerOpen ? '收起块类型' : '+ 插入内容块' }}
    </el-button>

    <div v-if="pickerOpen" class="picker">
      <template v-for="(label, g) in groups" :key="g">
        <div class="picker-group">{{ label }}</div>
        <div class="picker-grid">
          <button
            v-for="b in byGroup(g)"
            :key="b.type"
            type="button"
            class="picker-card"
            @click="pick(b.type)"
          >
            <span class="picker-icon">{{ b.icon }}</span>
            <span class="picker-name">{{ b.label }}</span>
            <span class="picker-desc">{{ b.desc }}</span>
          </button>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { getBlockRegistry } from '@/api/content'

const props = defineProps({
  modelValue: { type: Array, default: () => [] }
})
const emit = defineEmits(['update:modelValue'])

const registry = ref([])
const groups = ref({})
const pickerOpen = ref(false)
const seq = ref(0)

const blocks = computed({
  get: () => props.modelValue || [],
  set: v => emit('update:modelValue', v)
})

const def = type => registry.value.find(b => b.type === type) || { fields: [] }
const byGroup = g => registry.value.filter(b => b.group === g)

const key = () => `b${Date.now().toString(36)}${(seq.value++).toString(36)}`

const defaults = type => {
  const out = {}
  for (const f of def(type).fields || []) {
    out[f.name] = f.type === 'repeater' || f.type === 'table' ? [] : (f.default ?? '')
  }
  return out
}

const insert = type => {
  const list = [...blocks.value]
  list.push({ __k: key(), type, data: defaults(type) })
  blocks.value = list
}

const pick = type => {
  insert(type)
  pickerOpen.value = false
}

const move = (index, delta) => {
  const list = [...blocks.value]
  const target = index + delta
  if (target < 0 || target >= list.length) return
  ;[list[index], list[target]] = [list[target], list[index]]
  blocks.value = list
}

const duplicate = index => {
  const list = [...blocks.value]
  const clone = JSON.parse(JSON.stringify(list[index]))
  clone.__k = key()
  list.splice(index + 1, 0, clone)
  blocks.value = list
}

const remove = index => {
  const list = [...blocks.value]
  list.splice(index, 1)
  blocks.value = list
}

const addRepeater = (block, field) => {
  if (!block.data[field.name]) block.data[field.name] = []
  const item = {}
  for (const sub of field.item || []) item[sub.name] = sub.default ?? ''
  block.data[field.name].push(item)
}

const addRow = (block, field) => {
  if (!block.data[field.name]) block.data[field.name] = []
  const row = {}
  for (const col of field.columns || []) row[col.name] = ''
  block.data[field.name].push(row)
}

/** 前端补齐 __k，避免 v-for 复用错位；提交前由调用方剥离 */
const ensureKeys = list =>
  (list || []).map((b, i) => ({ __k: b.__k || `k${i}`, ...b }))

onMounted(async () => {
  const res = await getBlockRegistry()
  registry.value = res.data.blocks || []
  groups.value = res.data.groups || {}
  if (blocks.value.length) blocks.value = ensureKeys(blocks.value)
})

defineExpose({ ensureKeys })
</script>

<style scoped>
.block-editor { }
.empty { background: #fafbfc; border: 1px dashed #dcdfe6; border-radius: 6px; padding: 18px; margin-bottom: 12px; }
.empty-title { margin: 0 0 4px; font-size: 14px; color: #606266; }
.empty-desc { margin: 0; font-size: 12px; color: #a8abb2; line-height: 1.6; }
.blk { border: 1px solid #e4e7ed; border-radius: 6px; margin-bottom: 12px; background: #fff; }
.blk-head { display: flex; align-items: center; gap: 8px; padding: 8px 12px; background: #f7f8fa; border-bottom: 1px solid #e4e7ed; border-radius: 6px 6px 0 0; }
.blk-icon { width: 18px; text-align: center; color: #2b6cb0; }
.blk-label { font-size: 13px; font-weight: 600; color: #303133; }
.blk-type { font-size: 11px; color: #b0b3b8; font-family: monospace; }
.blk-spacer { flex: 1; }
.blk-body { padding: 12px; }
.field { margin-bottom: 12px; }
.field:last-child { margin-bottom: 0; }
.field-label { display: block; font-size: 12px; color: #606266; margin-bottom: 4px; }
.req { color: #f56c6c; margin-left: 2px; }
.count { color: #a8abb2; }
.media-row { display: flex; gap: 8px; align-items: center; }
.thumb { width: 44px; height: 44px; object-fit: cover; border-radius: 4px; border: 1px solid #eee; }
.thumb-sm { width: 32px; height: 32px; object-fit: cover; border-radius: 3px; margin-right: 6px; }
.rep-item { display: flex; gap: 8px; align-items: flex-end; padding: 8px; border: 1px solid #eef0f3; border-radius: 4px; margin-bottom: 6px; }
.rep-fields { flex: 1; display: flex; gap: 8px; }
.rep-field { flex: 1; }
.rep-label { display: block; font-size: 11px; color: #909399; margin-bottom: 2px; }
.rep-actions { display: flex; align-items: center; }
.grid { width: 100%; border-collapse: collapse; }
.grid th { font-size: 12px; color: #5a6472; background: #f5f7fa; border: 1px solid #e4e7ed; padding: 4px 6px; text-align: left; }
.grid td { border: 1px solid #e4e7ed; padding: 3px 4px; }
.grp { font-size: 12px; color: #a8abb2; }
.ins-icon { display: inline-block; width: 18px; color: #2b6cb0; }
.ins-desc { color: #b0b3b8; font-size: 11px; margin-left: 8px; }
.picker { border: 1px solid #e4e7ed; border-radius: 6px; padding: 12px; margin-top: 10px; background: #fcfcfd; }
.picker-group { font-size: 12px; color: #909399; margin: 6px 0; }
.picker-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 8px; }
.picker-card { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; text-align: left; cursor: pointer; padding: 8px 10px; border: 1px solid #e4e7ed; border-radius: 6px; background: #fff; transition: border-color .15s, box-shadow .15s; }
.picker-card:hover { border-color: #2b6cb0; box-shadow: 0 2px 8px rgba(43,108,176,.12); }
.picker-icon { color: #2b6cb0; font-size: 14px; }
.picker-name { font-size: 13px; font-weight: 600; color: #303133; }
.picker-desc { font-size: 11px; color: #a8abb2; line-height: 1.4; }
</style>
