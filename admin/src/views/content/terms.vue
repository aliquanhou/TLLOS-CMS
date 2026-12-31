<template>
  <div>
    <el-card shadow="never">
      <template #header>
        <div class="head">
          <span>分类管理</span>
          <div class="tools">
            <el-radio-group v-model="taxonomy" size="small" @change="load">
              <el-radio-button label="post_category">文章分类</el-radio-button>
              <el-radio-button label="post_tag">文章标签</el-radio-button>
              <el-radio-button label="product_cat">商品分类</el-radio-button>
            </el-radio-group>
            <el-button type="primary" @click="openCreate">新建</el-button>
          </div>
        </div>
      </template>

      <el-table v-loading="loading" :data="list" row-key="id">
        <el-table-column prop="id" label="ID" width="70" />
        <el-table-column prop="name" label="名称" min-width="200" />
        <el-table-column prop="slug" label="别名" min-width="160" />
        <el-table-column label="父级" width="140">
          <template #default="{ row }">{{ parentName(row.parent_id) }}</template>
        </el-table-column>
        <el-table-column prop="count" label="内容数" width="90" align="right" />
        <el-table-column prop="sort" label="排序" width="80" align="right" />
        <el-table-column label="操作" width="230" align="right">
          <template #default="{ row }">
            <el-button link type="primary" @click="openEdit(row)">编辑</el-button>
            <el-button v-if="convertMap" link type="warning" @click="doConvert(row)">{{ convertMap.label }}</el-button>
            <el-button link type="danger" @click="remove(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>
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
          <el-input v-model="form.description" type="textarea" :rows="2" />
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
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { getTerms, createTerm, updateTerm, deleteTerm, convertTerm } from '@/api/content'

const loading = ref(false)
const saving = ref(false)
const dialog = ref(false)
const list = ref([])
const taxonomy = ref('post_category')
const form = ref({ id: 0, name: '', slug: '', parent_id: 0, sort: 0, description: '' })

const parentName = pid => {
  if (!pid) return '—'
  const p = list.value.find(x => x.id === pid)
  return p ? p.name : '—'
}

const load = async () => {
  loading.value = true
  try {
    const res = await getTerms({ taxonomy: taxonomy.value })
    list.value = res.data || []
  } finally {
    loading.value = false
  }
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

onMounted(load)
</script>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; }
.head > span { font-weight: 600; }
.tools { display: flex; gap: 10px; align-items: center; }
</style>
