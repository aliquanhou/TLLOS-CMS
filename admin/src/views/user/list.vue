<template>
  <div class="user-list">
    <el-card shadow="never">
      <el-form :inline="true" :model="searchForm" class="search-form">
        <el-form-item label="关键词">
          <el-input v-model="searchForm.keyword" placeholder="手机号 / 邮箱 / 昵称" clearable style="width:200px" @keyup.enter="fetchList" />
        </el-form-item>
        <el-form-item label="状态">
          <el-select v-model="searchForm.status" placeholder="全部" clearable style="width:120px">
            <el-option label="正常" :value="1" />
            <el-option label="禁用" :value="0" />
          </el-select>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="fetchList">搜索</el-button>
          <el-button @click="resetSearch">重置</el-button>
        </el-form-item>
      </el-form>
    </el-card>

    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="card-header">
          <span>会员列表（共 {{ total }} 人）</span>
          <span class="hd-tip">下单即开通；「无密码」的号是历史订单自动建的，用户自己登录失败时在这里给个密码即可</span>
        </div>
      </template>
      <el-table :data="list" v-loading="loading" stripe>
        <el-table-column prop="id" label="ID" width="64" />
        <el-table-column label="会员" min-width="150">
          <template #default="{row}">
            <div class="u">
              <el-avatar :src="row.avatar" size="small">{{ (row.nickname || 'U').charAt(0) }}</el-avatar>
              <div class="u__t">
                <b>{{ row.nickname || '会员' + row.id }}</b>
                <span>{{ (row.created_at || '').slice(0, 10) }} 注册</span>
              </div>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="账号" min-width="170">
          <template #default="{row}">
            <div class="acc">
              <span v-if="row.mobile">{{ row.mobile }}</span>
              <span v-if="row.email" class="acc__mail">{{ row.email }}</span>
              <span v-if="!row.mobile && !row.email" class="acc__none">—</span>
            </div>
          </template>
        </el-table-column>
        <el-table-column label="密码" width="92" align="center">
          <template #default="{row}">
            <el-tag size="small" :type="Number(row.password_set) === 1 ? 'success' : 'danger'" effect="plain">
              {{ Number(row.password_set) === 1 ? '可登录' : '无密码' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="等级" width="96">
          <template #default="{row}"><el-tag size="small">{{ row.level_name || '普通会员' }}</el-tag></template>
        </el-table-column>
        <el-table-column label="余额 / 积分" width="120" align="right">
          <template #default="{row}">
            <div class="num">¥{{ Number(row.balance || 0).toFixed(2) }}</div>
            <div class="num num--sub">{{ row.points || 0 }} 分</div>
          </template>
        </el-table-column>
        <el-table-column label="累计消费" width="100" align="right">
          <template #default="{row}">¥{{ Number(row.total_consumption || 0).toFixed(2) }}</template>
        </el-table-column>
        <el-table-column label="最后登录" width="150">
          <template #default="{row}">
            <span class="dim">{{ row.last_login_at ? row.last_login_at.slice(0, 16) : '从未登录' }}</span>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="80" align="center">
          <template #default="{row}">
            <el-switch v-model="row.status" :active-value="1" :inactive-value="0" @change="handleToggleStatus(row)" />
          </template>
        </el-table-column>
        <el-table-column label="操作" width="150" fixed="right">
          <template #default="{row}">
            <el-button size="small" @click="handleEdit(row)">编辑</el-button>
            <el-button size="small" type="primary" plain @click="handleResetPwd(row)">设密码</el-button>
          </template>
        </el-table-column>
      </el-table>
      <div class="pagination">
        <el-pagination v-model:current-page="page" v-model:page-size="limit" :page-sizes="[10,20,50]" :total="total" layout="total, sizes, prev, pager, next, jumper" @size-change="fetchList" @current-change="fetchList" />
      </div>
    </el-card>

    <el-dialog v-model="dialogVisible" title="编辑会员" width="520px">
      <el-form :model="form" label-width="100px">
        <el-form-item label="昵称"><el-input v-model="form.nickname" /></el-form-item>
        <el-form-item label="手机号"><el-input v-model="form.mobile" placeholder="登录名之一" /></el-form-item>
        <el-form-item label="邮箱">
          <el-input v-model="form.email" placeholder="登录名之一，也是找回密码通道" />
        </el-form-item>
        <el-form-item label="余额"><el-input-number v-model="form.balance" :min="0" :precision="2" /></el-form-item>
        <el-form-item label="积分"><el-input-number v-model="form.points" :min="0" /></el-form-item>
        <el-form-item label="状态">
          <el-switch v-model="form.status" :active-value="1" :inactive-value="0" />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialogVisible = false">取消</el-button>
        <el-button type="primary" @click="handleSubmit">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="pwdVisible" title="给会员设置登录密码" width="440px">
      <p class="pwd-tip">
        会员：<b>{{ pwdRow.nickname || '会员' + pwdRow.id }}</b>
        <span v-if="pwdRow.mobile"> · {{ pwdRow.mobile }}</span>
        <span v-if="pwdRow.email"> · {{ pwdRow.email }}</span>
      </p>
      <el-form label-width="90px">
        <el-form-item label="新密码">
          <el-input v-model="pwdValue" placeholder="6-64 位，告诉会员后让他自己改" show-password />
        </el-form-item>
      </el-form>
      <p class="pwd-note">设置后这个账号立刻能登录，旧登录状态全部失效。</p>
      <template #footer>
        <el-button @click="pwdVisible = false">取消</el-button>
        <el-button type="primary" :loading="pwdSaving" @click="submitPwd">确定</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getUserList, updateUser } from '@/api/user'

const list = ref([])
const total = ref(0)
const loading = ref(false)
const page = ref(1)
const limit = ref(20)
const searchForm = reactive({ keyword: '', status: null })
const dialogVisible = ref(false)
const form = ref({ id: null, nickname: '', mobile: '', email: '', balance: 0, points: 0, status: 1 })

const fetchList = async () => {
  loading.value = true
  try {
    const res = await getUserList({ page: page.value, limit: limit.value, ...searchForm })
    list.value = res.data.list || []
    total.value = res.data.total || 0
  } finally {
    loading.value = false
  }
}

const resetSearch = () => {
  searchForm.keyword = ''
  searchForm.status = null
  page.value = 1
  fetchList()
}

const handleEdit = (row) => {
  form.value = {
    id: row.id,
    nickname: row.nickname || '',
    mobile: row.mobile || '',
    email: row.email || '',
    balance: Number(row.balance || 0),
    points: Number(row.points || 0),
    status: Number(row.status ?? 1),
  }
  dialogVisible.value = true
}

const handleSubmit = async () => {
  await updateUser(form.value.id, form.value)
  ElMessage.success('保存成功')
  dialogVisible.value = false
  fetchList()
}

const handleToggleStatus = async (row) => {
  await updateUser(row.id, { status: row.status })
  ElMessage.success('状态更新成功')
}

/* ---- 给会员设密码 ---- */
const pwdVisible = ref(false)
const pwdSaving = ref(false)
const pwdRow = ref({})
const pwdValue = ref('')

const handleResetPwd = (row) => {
  pwdRow.value = row
  pwdValue.value = ''
  pwdVisible.value = true
}

const submitPwd = async () => {
  const v = String(pwdValue.value || '').trim()
  if (v.length < 6 || v.length > 64) {
    ElMessage.warning('密码 6-64 位')
    return
  }
  pwdSaving.value = true
  try {
    await updateUser(pwdRow.value.id, { password: v })
    ElMessage.success('密码已设置，告诉会员用这个密码登录即可')
    pwdVisible.value = false
    fetchList()
  } finally {
    pwdSaving.value = false
  }
}

onMounted(fetchList)
</script>

<style scoped>
.search-form { margin-bottom: 0; }
.card-header { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
.hd-tip { font-size: 12px; color: #909399; font-weight: 400; }
.pagination { margin-top: 16px; display: flex; justify-content: flex-end; }
.u { display: flex; align-items: center; gap: 8px; }
.u__t { display: flex; flex-direction: column; line-height: 1.35; }
.u__t b { font-size: 13px; font-weight: 600; }
.u__t span { font-size: 11px; color: #a8a29a; }
.acc { display: flex; flex-direction: column; line-height: 1.45; font-size: 13px; }
.acc__mail { font-size: 12px; color: #6b7280; }
.acc__none { color: #c0c4cc; }
.num { font-size: 13px; }
.num--sub { font-size: 11px; color: #909399; }
.dim { font-size: 12px; color: #909399; }
.pwd-tip { margin: 0 0 12px; font-size: 13px; color: #303133; }
.pwd-note { margin: 0; font-size: 12px; color: #909399; }
</style>
