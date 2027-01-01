<template>
  <div>
    <el-card shadow="never">
      <template #header>
        <div class="head">
          <span>分类管理</span>
          <div class="tools">
            <el-radio-group v-model="taxonomy" size="small" @change="onTaxonomyChange">
              <el-radio-button label="post_category">文章分类</el-radio-button>
              <el-radio-button label="post_tag">文章标签</el-radio-button>
              <el-radio-button label="product_cat">商品分类</el-radio-button>
            </el-radio-group>
            <el-button type="primary" @click="openCreate">新建</el-button>
          </div>
        </div>
      </template>

      <!-- 检索条：标签动辄几百条，没有搜索和维度筛选就只能靠翻页 -->
      <div class="filter-bar">
        <el-input
          v-model="keyword"
          placeholder="搜索名称 / 别名 / 描述"
          clearable
          size="small"
          class="filter-search"
        >
          <template #prefix><el-icon><Search /></el-icon></template>
        </el-input>

        <el-select
          v-model="filterParent"
          placeholder="按维度筛选"
          clearable
          size="small"
          class="filter-parent"
        >
          <el-option :value="0" label="全部（不限维度）" />
          <el-option
            v-for="o in parentOptions"
            :key="o.id"
            :value="o.id"
            :label="o.level === 0 ? '■ ' + o.name : '　└ ' + o.name"
          />
        </el-select>

        <el-button v-if="!isFlatMode" size="small" @click="toggleExpand">
          {{ expandAll ? '全部折叠' : '全部展开' }}
        </el-button>

        <span class="filter-stat">
          共 {{ list.length }} 条<template v-if="isFlatMode"> · 命中 {{ displayList.length }}</template><template v-else> · 顶级 {{ displayList.length }}</template>
        </span>
      </div>

      <el-table
        v-if="isFlatMode"
        v-loading="loading"
        :data="displayList"
        row-key="id"
        size="small"
      >
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column prop="name" label="名称" min-width="200" show-overflow-tooltip />
        <el-table-column prop="slug" label="别名" min-width="160" show-overflow-tooltip />
        <el-table-column label="父级" width="140" show-overflow-tooltip>
          <template #default="{ row }">{{ parentName(row.parent_id) }}</template>
        </el-table-column>
        <el-table-column prop="count" label="内容数" width="80" align="right" />
        <el-table-column prop="sort" label="排序" width="80" align="right" />
        <el-table-column label="操作" width="260" align="right">
          <template #default="{ row }">
            <el-button link type="primary" @click="openEdit(row)">编辑</el-button>
            <el-button v-if="convertMap" link type="warning" @click="doConvert(row)">{{ convertMap.label }}</el-button>
            <el-button link type="danger" @click="remove(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <el-table
        v-else
        ref="tableRef"
        v-loading="loading"
        :data="displayList"
        row-key="id"
        :tree-props="{ children: 'children' }"
        size="small"
      >
        <el-table-column prop="name" label="名称" min-width="260" show-overflow-tooltip />
        <el-table-column prop="slug" label="别名" min-width="180" show-overflow-tooltip />
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column prop="count" label="内容数" width="80" align="right" />
        <el-table-column prop="sort" label="排序" width="80" align="right" />
        <el-table-column label="操作" width="260" align="right">
          <template #default="{ row }">
            <el-button link type="primary" @click="openEdit(row)">编辑</el-button>
            <el-button v-if="convertMap" link type="warning" @click="doConvert(row)">{{ convertMap.label }}</el-button>
            <el-button link type="danger" @click="remove(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>

      <el-empty v-if="!loading && displayList.length === 0" description="没有匹配的项，换个关键词试试" />
    </el-card>

    <el-dialog v-model="dialog" :title="form.id ? '编辑分类' : '新建分类'" width="460px">
      <el-form :model="form" label-width="80px">
        <el-form-item label="名称" required>
          <el-input v-model="form.name" />
        </el-form-item>
        <el-form-item label="别名">
          <el-input v-model="form.slug" placeholder="留空自动生成" />
        </el-form-item>
        <el-form-item label="父级">
          <el-select v-model="form.parent_id" clearable placeholder="顶级" style="width:100%">
            <el-option
              v-for="t in list.filter(x => x.id !== form.id)"
              :key="t.id"
              :label="t.name"
              :value="t.id"
            />
          </el-select>
        </el-form-item>
        <el-form-item label="排序">
          <el-input-number v-model="form.sort" :min="0" />
        </el-form-item>
        <el-form-item label="描述">
          <el-input
            v-model="form.description"
            type="textarea"
            :rows="10"
            maxlength="500"
            show-word-limit
            placeholder="这一段会直接渲染在标签页正文里，按【性质】【国别】【机型】【证据】【来源】【局限】分段写"
          />
          <div style="color:#a8abb2;font-size:12px;margin-top:4px">
            前台标签页把它原样输出（保留换行），不再另拼说明文字。
          </div>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialog = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submit">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch, nextTick } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Search } from '@element-plus/icons-vue'
import { getTerms, createTerm, updateTerm, deleteTerm, convertTerm } from '@/api/content'

const route = useRoute()
const loading = ref(false)
const saving = ref(false)
const dialog = ref(false)
const list = ref([])
const taxonomy = ref('post_category')
const form = ref({ id: 0, name: '', slug: '', parent_id: 0, sort: 0, description: '' })

const keyword = ref('')
const filterParent = ref(0)
const expandAll = ref(false)
const tableRef = ref(null)

/** el-table 的树展开只能逐行控制（default-expand-all 只在首帧生效），故递归展开 */
const expandRows = (rows, open) => {
  const table = tableRef.value
  if (!table) return
  const walk = list => {
    list.forEach(row => {
      if (row.children && row.children.length) {
        table.toggleRowExpansion(row, open)
        walk(row.children)
      }
    })
  }
  walk(rows)
}

/** 首帧自动展开到「维度」这一层：否则一进来只有 4 行，看不出 526 条在哪 */
const expandFirstLevel = () => {
  const rows = displayList.value
  rows.forEach(row => {
    if (row.children && row.children.length) tableRef.value && tableRef.value.toggleRowExpansion(row, true)
  })
}

const parentName = pid => {
  if (!pid) return '—'
  const p = list.value.find(x => x.id === pid)
  return p ? p.name : '—'
}

/** 可选的「维度」：顶级项 + 顶级项的直接子级（标签体系里维度都挂在根下） */
const parentOptions = computed(() => {
  const roots = list.value.filter(x => !x.parent_id)
  const rootIds = new Set(roots.map(r => r.id))
  const dims = list.value.filter(x => rootIds.has(x.parent_id))
  return [
    ...roots.map(r => ({ id: r.id, name: r.name, level: 0 })),
    ...dims.map(d => ({ id: d.id, name: d.name, level: 1 }))
  ]
})

/** 搜索或按维度筛选时用平铺（怕树里把命中项藏在折叠的父级下面），否则用树 */
const isFlatMode = computed(() => !!keyword.value.trim() || !!filterParent.value)

const displayList = computed(() => {
  if (!isFlatMode.value) {
    const map = {}
    const roots = []
    list.value.forEach(x => { map[x.id] = { ...x, children: [] } })
    list.value.forEach(x => {
      const parent = x.parent_id ? map[x.parent_id] : null
      if (parent) parent.children.push(map[x.id])
      else roots.push(map[x.id])
    })
    const prune = node => {
      if (node.children && node.children.length) node.children.forEach(prune)
      else delete node.children
    }
    roots.forEach(prune)
    return roots
  }

  let arr = list.value
  if (filterParent.value) {
    arr = arr.filter(x => x.id === filterParent.value || x.parent_id === filterParent.value)
  }
  const k = keyword.value.trim().toLowerCase()
  if (k) {
    arr = arr.filter(x =>
      (x.name || '').toLowerCase().includes(k) ||
      (x.slug || '').toLowerCase().includes(k) ||
      (x.description || '').toLowerCase().includes(k)
    )
  }
  return arr
})

const toggleExpand = () => {
  expandAll.value = !expandAll.value
  expandRows(displayList.value, expandAll.value)
}

const load = async () => {
  loading.value = true
  try {
    const res = await getTerms({ taxonomy: taxonomy.value })
    list.value = res.data || []
    await nextTick()
    if (!isFlatMode.value) expandFirstLevel()
  } finally {
    loading.value = false
  }
}

const onTaxonomyChange = () => {
  keyword.value = ''
  filterParent.value = 0
  expandAll.value = false
  load()
}

const reset = () => {
  form.value = { id: 0, name: '', slug: '', parent_id: 0, sort: 0, description: '' }
}

const openCreate = () => {
  reset()
  dialog.value = true
}

const openEdit = row => {
  form.value = {
    id: row.id,
    name: row.name,
    slug: row.slug,
    parent_id: row.parent_id || 0,
    sort: row.sort || 0,
    description: row.description || ''
  }
  dialog.value = true
}

const submit = async () => {
  if (!form.value.name.trim()) {
    ElMessage.warning('名称必填')
    return
  }
  saving.value = true
  try {
    const payload = { ...form.value, taxonomy: taxonomy.value }
    if (form.value.id) {
      await updateTerm(form.value.id, payload)
    } else {
      await createTerm(payload)
    }
    ElMessage.success('已保存')
    dialog.value = false
    load()
  } finally {
    saving.value = false
  }
}

const remove = async row => {
  try {
    await ElMessageBox.confirm(`确定删除分类「${row.name}」？`, '删除分类', { type: 'warning' })
  } catch (e) {
    return
  }
  try {
    await deleteTerm(row.id)
    ElMessage.success('已删除')
    load()
  } catch (e) {
    /* 错误消息由拦截器提示 */
  }
}

/** 当前列表能转到哪：分类↔标签互通，商品分类不参与文章互转 */
const convertMap = computed(() => {
  if (taxonomy.value === 'post_category') {
    return { label: '转标签', target: 'post_tag', targetName: '文章标签' }
  }
  if (taxonomy.value === 'post_tag') {
    return { label: '转分类', target: 'post_category', targetName: '文章分类' }
  }
  return null
})

const doConvert = async row => {
  const m = convertMap.value
  if (!m) return
  try {
    await ElMessageBox.confirm(
      `把「${row.name}」转成${m.targetName}？关联文章原样保留；若${m.targetName}中已有同别名（${row.slug}）的项，会自动合并过去。`,
      '转换类型',
      { type: 'warning', confirmButtonText: '转换', cancelButtonText: '取消' }
    )
  } catch (e) {
    return
  }
  try {
    await convertTerm(row.id, { taxonomy: m.target })
    ElMessage.success('已转换')
    load()
  } catch (e) {
    /* 错误消息由拦截器提示 */
  }
}

/** 支持从仪表盘带参数跳过来（taxonomy / parent） */
const applyRouteQuery = () => {
  const q = route.query || {}
  if (q.taxonomy && ['post_category', 'post_tag', 'product_cat'].includes(q.taxonomy)) {
    taxonomy.value = q.taxonomy
  }
  if (q.parent) {
    const p = Number(q.parent)
    if (p > 0) filterParent.value = p
  }
}

watch(() => route.query, () => {
  if (route.path !== '/content/terms') return
  applyRouteQuery()
})

onMounted(() => {
  applyRouteQuery()
  load()
})
</script>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; }
.head > span { font-weight: 600; }
.tools { display: flex; gap: 10px; align-items: center; }
.filter-bar { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; flex-wrap: wrap; }
.filter-search { width: 260px; }
.filter-parent { width: 200px; }
.filter-stat { margin-left: auto; font-size: 12px; color: #909399; }
</style>
