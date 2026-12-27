<template>
  <div v-loading="loading">
    <el-alert
      type="info"
      :closable="false"
      show-icon
      style="margin-bottom:16px"
      title="这里管的是站点前台导航（页头菜单），不是商城 App 的底部导航。菜单项可以直接指向一篇内容、一个分类词条、作者页、日期归档、搜索页、归档总表，也可以填自定义链接。"
    />

    <el-row :gutter="16">
      <el-col :xs="24" :md="7">
        <el-card shadow="never">
          <template #header>
            <div class="head">
              <span>菜单</span>
              <el-button size="small" type="primary" @click="openMenuDialog">新建菜单</el-button>
            </div>
          </template>

          <div
            v-for="m in menus"
            :key="m.id"
            class="menu-row"
            :class="{ active: m.id === menuId }"
            @click="selectMenu(m.id)"
          >
            <div class="menu-main">
              <b>{{ m.name }}</b>
              <code>{{ m.key }}</code>
            </div>
            <div class="menu-side">
              <span>{{ m.item_count }} 项</span>
              <el-button link type="danger" size="small" @click.stop="removeMenu(m)">删除</el-button>
            </div>
          </div>

          <div v-if="!menus.length" class="empty-tip">还没有菜单。</div>
        </el-card>
      </el-col>

      <el-col :xs="24" :md="17">
        <el-card shadow="never">
          <template #header>
            <div class="head">
              <span>菜单项{{ currentMenu ? '：' + currentMenu.name : '' }}</span>
              <div>
                <el-button size="small" :disabled="!menuId" @click="openItemDialog(null)">新增菜单项</el-button>
                <el-button size="small" :loading="loading" @click="loadItems">刷新</el-button>
              </div>
            </div>
          </template>

          <el-table
            v-if="menuId"
            :data="items"
            row-key="id"
            size="small"
            border
            default-expand-all
            :tree-props="{ children: 'children' }"
          >
            <el-table-column prop="title" label="标题" min-width="150" />
            <el-table-column label="指向" min-width="200">
              <template #default="{ row }">
                <el-tag size="small" effect="plain">{{ typeLabel(row.type) }}</el-tag>
                <span class="url">{{ row.url }}</span>
              </template>
            </el-table-column>
            <el-table-column prop="sort" label="排序" width="70" align="center" />
            <el-table-column label="状态" width="80" align="center">
              <template #default="{ row }">
                <el-tag :type="row.status ? 'success' : 'info'" size="small">{{ row.status ? '显示' : '隐藏' }}</el-tag>
              </template>
            </el-table-column>
            <el-table-column label="操作" width="140" align="center">
              <template #default="{ row }">
                <el-button link type="primary" size="small" @click="openItemDialog(row)">编辑</el-button>
                <el-button link type="danger" size="small" @click="removeItem(row)">删除</el-button>
              </template>
            </el-table-column>
          </el-table>

          <div v-else class="empty-tip">先在左边选一个菜单。</div>
        </el-card>
      </el-col>
    </el-row>

    <!-- 新建菜单 -->
    <el-dialog v-model="menuDialog" title="新建菜单" width="420px">
      <el-form label-width="80px">
        <el-form-item label="名称">
          <el-input v-model="menuForm.name" placeholder="例如：主导航" />
        </el-form-item>
        <el-form-item label="标识">
          <el-input v-model="menuForm.key" placeholder="例如 primary（留空自动生成）" />
        </el-form-item>
        <el-form-item label="说明">
          <el-input v-model="menuForm.description" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="menuDialog = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="saveMenu">创建</el-button>
      </template>
    </el-dialog>

    <!-- 新增/编辑菜单项 -->
    <el-dialog v-model="itemDialog" :title="itemForm.id ? '编辑菜单项' : '新增菜单项'" width="560px">
      <el-form label-width="96px">
        <el-form-item label="标题">
          <el-input v-model="itemForm.title" placeholder="显示在导航上的文字" />
        </el-form-item>

        <el-form-item label="指向">
          <el-select v-model="itemForm.type" style="width:100%" @change="onTypeChange">
            <el-option v-for="t in types" :key="t" :label="typeLabel(t)" :value="t" />
          </el-select>
        </el-form-item>

        <el-form-item v-if="needPost" label="选内容">
          <el-select v-model="itemForm.object_id" filterable style="width:100%">
            <el-option v-for="p in posts" :key="p.id" :label="p.label" :value="p.id" />
          </el-select>
        </el-form-item>

        <el-form-item v-if="needTerm" label="选词条">
          <el-select v-model="itemForm.object_id" filterable style="width:100%">
            <el-option v-for="t in terms" :key="t.id" :label="t.label" :value="t.id" />
          </el-select>
        </el-form-item>

        <el-form-item v-if="itemForm.type === 'link' || itemForm.type === 'custom'" label="链接">
          <el-input v-model="itemForm.url" placeholder="/page/about 或 https://…" />
        </el-form-item>

        <el-form-item label="上级">
          <el-select v-model="itemForm.parent_id" clearable style="width:100%">
            <el-option label="（顶级）" :value="0" />
            <el-option
              v-for="o in topItems"
              :key="o.id"
              :label="o.title"
              :value="o.id"
            />
          </el-select>
        </el-form-item>

        <el-form-item label="排序">
          <el-input-number v-model="itemForm.sort" :min="0" :max="9999" controls-position="right" />
          <span class="hint">数字小的排前面</span>
        </el-form-item>

        <el-form-item label="打开方式">
          <el-radio-group v-model="itemForm.target">
            <el-radio label="_self">当前窗口</el-radio>
            <el-radio label="_blank">新窗口</el-radio>
          </el-radio-group>
        </el-form-item>

        <el-form-item label="显示">
          <el-switch v-model="itemForm.status" :active-value="1" :inactive-value="0" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="itemDialog = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="saveItem">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getNavMenus, createNavMenu, deleteNavMenu,
  getNavItems, createNavItem, updateNavItem, deleteNavItem,
  getNavOptions,
} from '@/api/decorate'

const loading = ref(false)
const saving = ref(false)
const menus = ref([])
const menuId = ref(0)
const items = ref([])
const options = ref({ types: [], labels: {}, posts: [], terms: [] })

const menuDialog = ref(false)
const menuForm = ref({ name: '', key: '', description: '' })

const itemDialog = ref(false)
const itemForm = ref({
  id: 0, title: '', type: 'link', object_id: 0, url: '',
  parent_id: 0, sort: 0, target: '_self', status: 1,
})

const types = computed(() => options.value.types || [])
const posts = computed(() => options.value.posts || [])
const terms = computed(() => options.value.terms || [])
const currentMenu = computed(() => menus.value.find(m => m.id === menuId.value) || null)

const typeLabel = t => (options.value.labels && options.value.labels[t]) || t
const needPost = computed(() => ['post', 'page'].includes(itemForm.value.type))
const needTerm = computed(() => itemForm.value.type === 'term')

// 父级只能选顶级项，避免菜单出现三层以上（页头下拉放不下）
const topItems = computed(() => items.value.filter(i => !i.parent_id))

const loadMenus = async () => {
  const res = await getNavMenus()
  menus.value = res.data || []
  if (!menuId.value && menus.value.length) menuId.value = menus.value[0].id
}

const loadItems = async () => {
  if (!menuId.value) {
    items.value = []
    return
  }
  loading.value = true
  try {
    const res = await getNavItems(menuId.value)
    items.value = res.data || []
  } finally {
    loading.value = false
  }
}

const selectMenu = async id => {
  menuId.value = id
  await loadItems()
}

const openMenuDialog = () => {
  menuForm.value = { name: '', key: '', description: '' }
  menuDialog.value = true
}

const saveMenu = async () => {
  if (!menuForm.value.name.trim()) {
    ElMessage.warning('菜单名称必填')
    return
  }
  saving.value = true
  try {
    const res = await createNavMenu(menuForm.value)
    ElMessage.success('已创建')
    menuDialog.value = false
    await loadMenus()
    if (res.data && res.data.id) {
      menuId.value = res.data.id
      await loadItems()
    }
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '创建失败')
  } finally {
    saving.value = false
  }
}

const removeMenu = async m => {
  await ElMessageBox.confirm(
    `删除菜单「${m.name}」会连同它下面的 ${m.item_count} 个菜单项一起删掉，前台页头会立即变空。`,
    '确认删除菜单', { type: 'warning', confirmButtonText: '删除' }
  )
  await deleteNavMenu(m.id)
  ElMessage.success('已删除')
  if (menuId.value === m.id) menuId.value = 0
  await loadMenus()
  await loadItems()
}

const openItemDialog = row => {
  itemDialog.value = true
  if (row) {
    itemForm.value = {
      id: row.id, title: row.title, type: row.type,
      object_id: row.object_id || 0, url: row.url || '',
      parent_id: row.parent_id || 0, sort: row.sort || 0,
      target: row.target || '_self', status: row.status ? 1 : 0,
    }
  } else {
    itemForm.value = {
      id: 0, title: '', type: 'post', object_id: 0, url: '',
      parent_id: 0, sort: 0, target: '_self', status: 1,
    }
  }
}

const onTypeChange = t => {
  if (!['link', 'custom'].includes(t)) itemForm.value.url = ''
  if (!['post', 'page', 'term'].includes(t)) itemForm.value.object_id = 0
}

const saveItem = async () => {
  const f = itemForm.value
  if (!f.title.trim()) {
    ElMessage.warning('标题必填')
    return
  }
  if (['post', 'page'].includes(f.type) && !f.object_id) {
    ElMessage.warning('请选择指向的内容')
    return
  }
  if (f.type === 'term' && !f.object_id) {
    ElMessage.warning('请选择指向的词条')
    return
  }
  if (['link', 'custom'].includes(f.type) && !String(f.url || '').trim()) {
    ElMessage.warning('请填写链接')
    return
  }

  saving.value = true
  const payload = { ...f, menu_id: menuId.value }
  try {
    if (f.id) await updateNavItem(f.id, payload)
    else await createNavItem(payload)
    ElMessage.success('已保存')
    itemDialog.value = false
    await loadItems()
    await loadMenus()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '保存失败')
  } finally {
    saving.value = false
  }
}

const removeItem = async row => {
  await ElMessageBox.confirm(
    `删除菜单项「${row.title}」？它下面的子项会一起删掉。`,
    '确认删除', { type: 'warning', confirmButtonText: '删除' }
  )
  await deleteNavItem(row.id)
  ElMessage.success('已删除')
  await loadItems()
  await loadMenus()
}

onMounted(async () => {
  const res = await getNavOptions()
  options.value = res.data || options.value
  await loadMenus()
  await loadItems()
})
</script>

<style scoped>
.head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.menu-row { display: flex; align-items: center; justify-content: space-between; padding: 8px 10px; border-radius: 6px; cursor: pointer; border: 1px solid transparent; }
.menu-row:hover { background: #f5f7fa; }
.menu-row.active { background: #ecf5ff; border-color: #b3d8ff; }
.menu-main { display: flex; flex-direction: column; gap: 2px; }
.menu-main b { font-size: 13px; }
.menu-main code { font-size: 11px; color: #909399; }
.menu-side { display: flex; align-items: center; gap: 6px; font-size: 12px; color: #909399; }
.url { font-size: 11px; color: #909399; margin-left: 6px; word-break: break-all; }
.empty-tip { font-size: 12px; color: #909399; padding: 12px 0; }
.hint { font-size: 12px; color: #909399; margin-left: 10px; }
</style>
