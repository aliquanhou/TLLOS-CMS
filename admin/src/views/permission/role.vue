<template>
  <el-card shadow="never">
    <template #header><div class="card-header"><span>角色管理</span><el-button type="primary" @click="handleAdd">新增角色</el-button></div></template>
    <el-table :data="list" border>
      <el-table-column prop="name" label="角色名称" width="150" />
      <el-table-column prop="description" label="角色描述" min-width="200" />
      <el-table-column label="菜单权限" width="100" align="center"><template #default="{row}">{{row.permissions?JSON.parse(row.permissions).length:0}}</template></el-table-column>
      <el-table-column label="动作能力" width="100" align="center"><template #default="{row}">{{ capsOf(row.id).length }}</template></el-table-column>
      <el-table-column label="状态" width="100" align="center"><template #default="{row}"><el-tag :type="row.status===1?'success':'info'" size="small">{{row.status===1?'启用':'禁用'}}</el-tag></template></el-table-column>
      <el-table-column label="操作" width="300" align="center"><template #default="{row}"><el-button size="small" @click="handleEdit(row)">编辑</el-button><el-button size="small" type="primary" @click="handlePermission(row)">分配菜单</el-button><el-button size="small" type="success" @click="handleCaps(row)">动作能力</el-button><el-button size="small" type="danger" @click="handleDelete(row)">删除</el-button></template></el-table-column>
    </el-table>
    <el-dialog v-model="dialogVisible" :title="isEdit?'编辑角色':'新增角色'" width="500px">
      <el-form :model="form" label-width="100px">
        <el-form-item label="角色名称"><el-input v-model="form.name" /></el-form-item>
        <el-form-item label="角色描述"><el-input v-model="form.description" type="textarea" :rows="2" /></el-form-item>
        <el-form-item label="状态"><el-switch v-model="form.status" :active-value="1" :inactive-value="0" /></el-form-item>
      </el-form>
      <template #footer><el-button @click="dialogVisible=false">取消</el-button><el-button type="primary" @click="handleSubmit">确定</el-button></template>
    </el-dialog>
    <el-dialog v-model="permVisible" title="分配菜单" width="600px">
      <el-tree :data="menuTree" show-checkbox node-key="id" :default-checked-keys="checkedKeys" ref="permTree" />
      <template #footer><el-button @click="permVisible=false">取消</el-button><el-button type="primary" @click="handleSavePerm">保存</el-button></template>
    </el-dialog>

    <!-- W-09 动作能力：与菜单权限互补，决定能不能"发布/编辑他人/删除/上传"等具体动作 -->
    <el-dialog v-model="capsVisible" :title="`动作能力 · ${capsRole?.name || ''}`" width="560px">
      <el-alert
        type="info"
        :closable="false"
        show-icon
        style="margin-bottom:12px"
        title="菜单权限决定能进哪些页面；动作能力决定页面上能做哪些操作。超级管理员固定为全量，不可修改。"
      />
      <el-checkbox-group v-model="capsChecked">
        <div v-for="(label, key) in capDefs" :key="key" class="cap-row">
          <el-checkbox :label="key" :disabled="capsRole?.id === 1">
            <span class="cap-name">{{ key }}</span>
            <span class="cap-label">{{ label }}</span>
          </el-checkbox>
        </div>
      </el-checkbox-group>
      <template #footer>
        <el-button @click="capsVisible=false">取消</el-button>
        <el-button type="primary" :disabled="capsRole?.id === 1" @click="handleSaveCaps">保存</el-button>
      </template>
    </el-dialog>
  </el-card>
</template>
<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getRoleList, createRole, updateRole, deleteRole, getMenuList,
  getCapabilities, saveCapabilities
} from '@/api/permission'

const list = ref([])
const dialogVisible = ref(false)
const permVisible = ref(false)
const capsVisible = ref(false)
const isEdit = ref(false)
const menuTree = ref([])
const checkedKeys = ref([])
const permTree = ref(null)
const currentRole = ref(null)

const capDefs = ref({})
const roleCaps = ref([])
const capsRole = ref(null)
const capsChecked = ref([])

const form = ref({ id:null, name:'', description:'', permissions:'[]', status:1 })

const capsOf = roleId => {
  const row = roleCaps.value.find(r => Number(r.role_id) === Number(roleId))
  return row ? row.caps || [] : []
}

const fetchList = async () => { const res = await getRoleList(); list.value = res.data.list||[] }
const fetchMenu = async () => { const res = await getMenuList(); menuTree.value = res.data.list||[] }
const fetchCaps = async () => {
  const res = await getCapabilities()
  capDefs.value = res.data.definitions || {}
  roleCaps.value = res.data.roles || []
}

const handleAdd = () => { isEdit.value=false; form.value={id:null,name:'',description:'',permissions:'[]',status:1}; dialogVisible.value=true }
const handleEdit = row => { isEdit.value=true; form.value={...row}; dialogVisible.value=true }
const handlePermission = row => { currentRole.value=row; try { checkedKeys.value = JSON.parse(row.permissions||'[]') } catch(e) { checkedKeys.value=[] }; permVisible.value=true }
const handleSubmit = async () => { if (!form.value.name) { ElMessage.warning('请输入角色名称'); return }; if(isEdit.value){await updateRole(form.value.id,form.value);ElMessage.success('更新成功')}else{await createRole(form.value);ElMessage.success('创建成功')}; dialogVisible.value=false; fetchList() }
const handleSavePerm = async () => { const keys = permTree.value.getCheckedKeys(); await updateRole(currentRole.value.id,{permissions:JSON.stringify(keys)}); ElMessage.success('权限分配成功'); permVisible.value=false; fetchList() }
const handleDelete = async row => { await ElMessageBox.confirm(`确定删除角色"${row.name}"？`,'提示',{type:'warning'}); await deleteRole(row.id); ElMessage.success('删除成功'); fetchList() }

const handleCaps = async row => {
  capsRole.value = row
  if (!Object.keys(capDefs.value).length) await fetchCaps()
  capsChecked.value = [...capsOf(row.id)]
  capsVisible.value = true
}
const handleSaveCaps = async () => {
  await saveCapabilities(capsRole.value.id, capsChecked.value)
  ElMessage.success('动作能力已保存')
  capsVisible.value = false
  fetchCaps()
}

onMounted(() => { fetchList(); fetchMenu(); fetchCaps() })
</script>
<style scoped>
.card-header{display:flex;justify-content:space-between;align-items:center}
.cap-row{padding:2px 0}
.cap-name{font-family:ui-monospace,Menlo,monospace;color:#303133}
.cap-label{color:#909399;margin-left:8px;font-size:12px}
</style>
