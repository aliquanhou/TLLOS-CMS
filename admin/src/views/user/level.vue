<template>
  <div>
    <el-card shadow="never">
      <template #header>
        <div class="card-header">
          <span>会员等级</span>
          <el-button type="primary" size="small" @click="handleAdd">新增等级</el-button>
        </div>
      </template>

      <el-alert type="info" :closable="false" show-icon class="tip">
        <template #title>升级规则</template>
        <div class="tip__body">
          买家付款成功后按 <b>消费 1 元 = 1 积分</b> 自动加积分，积分达到「升级所需积分」就自动升到该档，<b>只升不降</b>。
          本站单价低，门槛别设太高：建议 50 / 200 / 500 三档，让老客户能真升上来。
        </div>
      </el-alert>

      <el-table :data="list" v-loading="loading" stripe>
        <el-table-column prop="level" label="层级" width="80" />
        <el-table-column prop="name" label="等级名称" min-width="140" />
        <el-table-column label="升级所需积分" width="200" align="right">
          <template #default="{row}">{{ row.min_points }} 分（≈ 消费 ¥{{ row.min_points }}）</template>
        </el-table-column>
        <el-table-column label="会员折扣" width="120" align="right">
          <template #default="{row}">{{ Number(row.discount) === 100 ? '无折扣' : Number(row.discount) / 10 + ' 折' }}</template>
        </el-table-column>
        <el-table-column label="当前人数" width="100" align="right">
          <template #default="{row}">{{ row.user_count }} 人</template>
        </el-table-column>
        <el-table-column label="状态" width="90" align="center">
          <template #default="{row}">
            <el-tag size="small" :type="Number(row.status) === 1 ? 'success' : 'info'">
              {{ Number(row.status) === 1 ? '启用' : '停用' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="150" fixed="right">
          <template #default="{row}">
            <el-button size="small" @click="handleEdit(row)">编辑</el-button>
            <el-button size="small" type="danger" @click="handleDelete(row)">删除</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-dialog v-model="dialogVisible" :title="isEdit ? '编辑等级' : '新增等级'" width="480px">
      <el-form :model="form" label-width="120px">
        <el-form-item label="等级名称">
          <el-input v-model="form.name" placeholder="如 银卡会员" />
        </el-form-item>
        <el-form-item label="层级序号">
          <el-input-number v-model="form.level" :min="1" :max="20" />
          <span class="hint">数字越大级别越高</span>
        </el-form-item>
        <el-form-item label="升级所需积分">
          <el-input-number v-model="form.min_points" :min="0" :step="10" />
          <span class="hint">消费 1 元得 1 分</span>
        </el-form-item>
        <el-form-item label="折扣(%)">
          <el-input-number v-model="form.discount" :min="1" :max="100" :precision="2" />
          <span class="hint">100 = 不打折，95 = 95 折</span>
        </el-form-item>
        <el-form-item label="状态">
          <el-switch v-model="form.status" :active-value="1" :inactive-value="0" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" @click="handleSubmit">确定</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { getUserLevelList, createUserLevel, updateUserLevel, deleteUserLevel } from '@/api/userCenter'

const list = ref([])
const loading = ref(false)
const dialogVisible = ref(false)
const isEdit = ref(false)
const blank = () => ({ id: null, name: '', level: 1, min_points: 0, discount: 100, status: 1 })
const form = ref(blank())

const fetchList = async () => {
  loading.value = true
  try {
    const res = await getUserLevelList()
    list.value = res.data.list || []
  } finally {
    loading.value = false
  }
}

const handleAdd = () => {
  isEdit.value = false
  form.value = blank()
  dialogVisible.value = true
}

const handleEdit = (row) => {
  isEdit.value = true
  form.value = {
    id: row.id,
    name: row.name,
    level: Number(row.level),
    min_points: Number(row.min_points),
    discount: Number(row.discount),
    status: Number(row.status),
  }
  dialogVisible.value = true
}

const handleSubmit = async () => {
  if (!form.value.name) {
    ElMessage.warning('请输入等级名称')
    return
  }
  const payload = { ...form.value }
  delete payload.id
  if (isEdit.value) {
    await updateUserLevel(form.value.id, payload)
    ElMessage.success('更新成功')
  } else {
    await createUserLevel(payload)
    ElMessage.success('创建成功')
  }
  dialogVisible.value = false
  fetchList()
}

const handleDelete = async (row) => {
  await ElMessageBox.confirm(`确定删除等级"${row.name}"？`, '提示', { type: 'warning' })
  await deleteUserLevel(row.id)
  ElMessage.success('删除成功')
  fetchList()
}

onMounted(fetchList)
</script>

<style scoped>
.card-header { display: flex; justify-content: space-between; align-items: center; }
.tip { margin-bottom: 14px; }
.tip__body { line-height: 1.8; font-size: 13px; }
.hint { color: #909399; font-size: 12px; margin-left: 10px; }
</style>
