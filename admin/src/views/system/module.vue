<template>
  <div v-loading="loading">
    <el-alert
      type="info"
      :closable="false"
      show-icon
      style="margin-bottom:16px"
      title="业务包是可整体摘除的功能集合。停用后相关模块的接口全部卸载，平台的内容、页面、导航、会员不受影响。"
    />

    <el-row :gutter="16" style="margin-bottom:16px">
      <el-col :xs="24" :md="14">
        <el-card shadow="never">
          <template #header>
            <div class="table-head">
              <span>模块市场</span>
              <div>
                <el-button size="small" :loading="marketLoading" @click="loadMarket">刷新</el-button>
              </div>
            </div>
          </template>

          <el-alert
            v-if="market.status === 'unconfigured'"
            type="warning"
            :closable="false"
            show-icon
            title="还没配置模块市场地址"
            description="在站点设置里填 module_market_url（一个 https 清单 JSON 地址）。清单格式：{ items: [ { key, title, version, url, description } ] }。装包仍走和上传安装同一套闸门：路径穿越检测、危险函数扫描、逐文件语法检查。"
          />
          <el-alert
            v-else-if="market.status === 'error'"
            type="error"
            :closable="false"
            show-icon
            :title="market.error || '市场清单拉取失败'"
          />
          <template v-else>
            <el-table :data="market.items" size="small" border>
              <el-table-column prop="title" label="模块" min-width="120" />
              <el-table-column prop="version" label="版本" width="90" />
              <el-table-column label="状态" width="110">
                <template #default="{ row }">
                  <el-tag v-if="!row.installed" size="small" type="info">未安装</el-tag>
                  <el-tag v-else-if="row.can_upgrade" size="small" type="warning">可升级</el-tag>
                  <el-tag v-else size="small" type="success">已最新</el-tag>
                </template>
              </el-table-column>
              <el-table-column label="操作" width="110" align="center">
                <template #default="{ row }">
                  <el-button
                    v-if="!row.installed || row.can_upgrade"
                    size="small"
                    type="primary"
                    :loading="marketInstalling === row.key"
                    @click="installFromMarket(row)"
                  >{{ row.installed ? '升级' : '安装' }}</el-button>
                  <span v-else class="protected">—</span>
                </template>
              </el-table-column>
            </el-table>
            <div v-if="!market.items || !market.items.length" class="empty-tip">
              市场清单是空的，或还没配置清单地址。
            </div>
          </template>
        </el-card>
      </el-col>

      <el-col :xs="24" :md="10">
        <el-card shadow="never">
          <template #header>
            <div class="table-head">
              <span>版本与更新</span>
              <el-button size="small" :loading="updateChecking" @click="checkUpdate">检查更新</el-button>
            </div>
          </template>

          <div class="ver-line">
            当前版本 <b>{{ update.current || '未知' }}</b>
            <el-tag v-if="update.status === 'new'" size="small" type="warning">有新版本 {{ update.latest }}</el-tag>
            <el-tag v-else-if="update.status === 'latest'" size="small" type="success">已是最新</el-tag>
            <el-tag v-else-if="update.status === 'unconfigured'" size="small" type="info">未配置清单</el-tag>
          </div>

          <div v-if="update.notes" class="ver-notes">{{ update.notes }}</div>
          <div v-if="update.error" class="ver-error">{{ update.error }}</div>
          <div class="ver-tip">
            这里只做比对，不会自动覆盖核心代码。真升级走服务器上的 <code>php artisan tllos:update</code>，
            升级前先 <code>tllos:backup</code>。
          </div>
        </el-card>
      </el-col>
    </el-row>

    <el-row :gutter="16">
      <el-col v-for="b in bundles" :key="b.name || 'platform'" :xs="24" :sm="12" :md="8">
        <el-card shadow="never" class="bundle-card" :class="{ 'is-off': !b.active }">
          <div class="bundle-head">
            <span class="bundle-name">{{ b.label }}</span>
            <el-tag :type="b.active ? 'success' : 'info'" size="small">
              {{ b.active ? '运行中' : '已停用' }}
            </el-tag>
          </div>

          <div class="bundle-count">
            <b>{{ b.active_count }}</b> / {{ b.count }} 个模块生效
          </div>

          <div class="bundle-desc">
            <template v-if="b.name === 'mall'">
              商品 · 订单 · 购物车 · 支付 · 退款 · 售后 · 库存 · 营销 · 分销 · 商户 · 店铺 · 财务
            </template>
            <template v-else>
              内容 · 首页 · 会员 · 权限 · 系统 · 装修 · 渠道 · 工具（基础功能，不可整体停用）
            </template>
          </div>

          <el-switch
            v-if="b.toggleable"
            :model-value="b.active"
            :loading="busy === b.name"
            active-text="启用"
            inactive-text="停用"
            @change="v => confirmToggle(b, v)"
          />
          <div v-else class="bundle-lock">受保护，不可整体停用</div>
        </el-card>
      </el-col>
    </el-row>

    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="table-head">
          <div>
            <span>业务包整包</span>
            <span class="sub" style="margin-left:8px">一个 zip = 若干模块 + 迁移 + 静态产物</span>
          </div>
          <div>
            <el-button size="small" :loading="loading" @click="load">刷新</el-button>
            <el-button size="small" type="primary" @click="pkgUploader = !pkgUploader">
              {{ pkgUploader ? '收起上传' : '上传整包' }}
            </el-button>
          </div>
        </div>
      </template>

      <el-table :data="packages" size="small" border>
        <el-table-column prop="title" label="业务包" min-width="110" />
        <el-table-column label="标识 / 版本" width="160">
          <template #default="{ row }">
            {{ row.key }} <em class="pkg-ver">v{{ row.version || '—' }}</em>
          </template>
        </el-table-column>
        <el-table-column label="模块" width="80" align="center">
          <template #default="{ row }">{{ (row.modules || []).length }}</template>
        </el-table-column>
        <el-table-column label="静态产物" min-width="170">
          <template #default="{ row }">
            <span v-if="!(row.bundle && (row.bundle.public || []).length)" class="protected">无</span>
            <el-tag v-else :type="row.public_ready ? 'success' : 'warning'" size="small">
              {{ row.bundle.public.join('、') }} {{ row.public_ready ? '就位' : '缺失' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="状态" width="90" align="center">
          <template #default="{ row }">
            <el-tag :type="row.active ? 'success' : 'info'" size="small">{{ row.active ? '运行中' : '已停用' }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column label="装入时间" width="150">
          <template #default="{ row }">{{ row.installed_at || '—' }}</template>
        </el-table-column>
        <el-table-column label="操作" width="110" align="center">
          <template #default="{ row }">
            <el-button
              v-if="row.uninstallable"
              link type="danger" size="small"
              :loading="pkgBusy === row.key"
              @click="removePackage(row)"
            >整包卸载</el-button>
            <span v-else class="protected">受保护</span>
          </template>
        </el-table-column>
      </el-table>
      <div v-if="!packages.length" class="empty-tip">还没有装业务包。上传一个 zip，站点就多一套功能；卸掉回到纯内容站。</div>

      <div v-if="pkgUploader" class="pkg-upload">
        <el-alert type="info" :closable="false" show-icon style="margin-bottom:12px">
          整包会带上模块、迁移和静态产物（如 <code>public/shop</code>）。预检检查包结构、模块清单、依赖、静态目录白名单与危险函数；
          任何一项不过，服务器一行代码都不会变。已应用的迁移只复制不重建，存量站点不会撞表。
        </el-alert>
        <div class="upload-row">
          <input ref="pkgFileInput" type="file" accept=".zip" style="display:none" @change="onPickPkg" />
          <el-button @click="pkgFileInput.click()">选择整包 zip</el-button>
          <span class="picked">{{ pkgFile ? pkgFile.name + '（' + (pkgFile.size/1048576).toFixed(2) + ' MB）' : '未选择文件' }}</span>
          <el-button type="primary" :disabled="!pkgFile" :loading="pkgChecking" @click="runPkgPreflight">预检</el-button>
          <el-button type="success" :disabled="!pkgCheck || !pkgCheck.ok" :loading="pkgInstalling" @click="runPkgInstall">安装并启用</el-button>
        </div>

        <div v-if="pkgCheck" class="check-result">
          <el-descriptions :column="3" border size="small" style="margin-bottom:12px">
            <el-descriptions-item label="业务包">{{ (pkgCheck.bundle && pkgCheck.bundle.title) || '—' }}</el-descriptions-item>
            <el-descriptions-item label="标识">{{ (pkgCheck.bundle && pkgCheck.bundle.key) || '—' }}</el-descriptions-item>
            <el-descriptions-item label="版本">{{ (pkgCheck.bundle && pkgCheck.bundle.version) || '—' }}</el-descriptions-item>
            <el-descriptions-item label="模块数">{{ (pkgCheck.modules || []).length }}</el-descriptions-item>
            <el-descriptions-item label="迁移">{{ pkgCheck.migrations }}</el-descriptions-item>
            <el-descriptions-item label="文件 / 体积">{{ pkgCheck.files }} 个 / {{ (pkgCheck.size/1048576).toFixed(2) }} MB</el-descriptions-item>
          </el-descriptions>
          <div class="pkg-mods">
            模块：{{ (pkgCheck.modules || []).join('、') || '—' }}
          </div>
          <el-alert v-if="pkgCheck.ok" type="success" :closable="false" show-icon title="预检通过，可以安装" style="margin-top:8px" />
          <el-alert v-for="(e, i) in (pkgCheck.errors || [])" :key="'pe'+i" type="error" :closable="false" show-icon :title="e" style="margin-top:6px" />
          <el-alert v-for="(w, i) in (pkgCheck.warnings || [])" :key="'pw'+i" type="warning" :closable="false" show-icon :title="w" style="margin-top:6px" />
        </div>
      </div>
    </el-card>

    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="table-head">
          <span>模块明细</span>
          <el-radio-group v-model="filter" size="small">
            <el-radio-button label="">全部</el-radio-button>
            <el-radio-button
              v-for="b in bundles"
              :key="b.name || 'platform'"
              :label="b.name || 'platform'"
            >{{ b.label }}</el-radio-button>
          </el-radio-group>
        </div>
      </template>

      <el-table :data="filteredModules" size="small" border>
        <el-table-column prop="title" label="模块" width="150" />
        <el-table-column prop="key" label="标识" width="140" />
        <el-table-column label="归属" width="110">
          <template #default="{ row }">{{ bundleLabel(row) }}</template>
        </el-table-column>
        <el-table-column label="依赖" width="170">
          <template #default="{ row }">{{ (row.requires || []).join('、') || '—' }}</template>
        </el-table-column>
        <el-table-column label="状态" width="100" align="center">
          <template #default="{ row }">
            <el-tag :type="row.active ? 'success' : 'info'" size="small">
              {{ row.active ? '生效' : '未生效' }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column label="单个开关" width="120" align="center">
          <template #default="{ row }">
            <span v-if="row.protected" class="protected">受保护</span>
            <el-switch
              v-else
              :model-value="row.enabled"
              size="small"
              :loading="busy === row.key"
              @change="v => toggleOne(row, v)"
            />
          </template>
        </el-table-column>
        <el-table-column label="来源" width="140">
          <template #default="{ row }">
            <span v-if="installOf(row.key)" class="src">
              {{ installOf(row.key).source === 'upload' ? '上传安装' : installOf(row.key).source }}
              <em>v{{ installOf(row.key).version || '—' }}</em>
            </span>
            <span v-else class="src builtin">内置</span>
          </template>
        </el-table-column>
        <el-table-column label="操作" width="90" align="center">
          <template #default="{ row }">
            <el-button
              v-if="installOf(row.key) && !row.protected"
              link type="danger" size="small"
              @click="removeModule(row)"
            >卸载</el-button>
            <span v-else class="protected">—</span>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-card shadow="never" style="margin-top:16px">
      <template #header>
        <div class="table-head">
          <span>安装模块</span>
          <span class="sub">上传 zip → 先预检 → 通过后才落地</span>
        </div>
      </template>

      <el-alert type="info" :closable="false" show-icon style="margin-bottom:12px">
        预检会读出 module.json、检查依赖、扫描危险函数（exec/eval/system/反引号等直接拒装）、逐文件做 PHP 语法自检。
        任何一项不过，服务器上的代码一行都不会变。
      </el-alert>

      <div class="upload-row">
        <input ref="fileInput" type="file" accept=".zip" style="display:none" @change="onPick" />
        <el-button @click="fileInput.click()">选择 zip 包</el-button>
        <span class="picked">{{ file ? file.name + '（' + (file.size/1024).toFixed(1) + ' KB）' : '未选择文件' }}</span>
        <el-button type="primary" :disabled="!file" :loading="checking" @click="runPreflight">预检</el-button>
        <el-button type="success" :disabled="!check || !check.ok" :loading="installing" @click="runInstall">安装并启用</el-button>
      </div>

      <div v-if="check" class="check-result">
        <el-descriptions :column="2" border size="small" style="margin-bottom:12px">
          <el-descriptions-item label="模块标识">{{ check.manifest.key || '—' }}</el-descriptions-item>
          <el-descriptions-item label="名称">{{ check.manifest.title || '—' }}</el-descriptions-item>
          <el-descriptions-item label="版本">{{ check.manifest.version || '—' }}</el-descriptions-item>
          <el-descriptions-item label="依赖">{{ (check.manifest.requires || []).join('、') || '无' }}</el-descriptions-item>
          <el-descriptions-item label="文件数">{{ check.files }}</el-descriptions-item>
          <el-descriptions-item label="sha256"><code class="sha">{{ (check.checksum || '').slice(0, 16) }}…</code></el-descriptions-item>
        </el-descriptions>

        <el-alert v-if="check.ok" type="success" :closable="false" show-icon title="预检通过，可以安装" style="margin-bottom:8px" />
        <el-alert v-for="(e, i) in check.errors" :key="'e'+i" type="error" :closable="false" show-icon :title="e" style="margin-bottom:6px" />
        <el-alert v-for="(w, i) in check.warnings" :key="'w'+i" type="warning" :closable="false" show-icon :title="w" style="margin-bottom:6px" />
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
  getModuleBundles, toggleModuleBundle, getModules, toggleModule,
  preflightModule, uploadModule, uninstallModule, getModuleInstalls,
  getModuleMarket, installMarketModule, checkSystemUpdate,
  getModulePackages, preflightModulePackage, uploadModulePackage, uninstallModulePackage,
} from '@/api/systemExtra'

const loading = ref(false)
const busy = ref('')
const bundles = ref([])
const modules = ref([])
const installs = ref([])
const filter = ref('')
const fileInput = ref(null)
const file = ref(null)
const check = ref(null)
const checking = ref(false)
const installing = ref(false)

// 业务包整包
const packages = ref([])
const pkgBusy = ref('')
const pkgUploader = ref(false)
const pkgFileInput = ref(null)
const pkgFile = ref(null)
const pkgCheck = ref(null)
const pkgChecking = ref(false)
const pkgInstalling = ref(false)

// 模块市场（E-04）
const market = ref({ status: '', items: [] })
const marketLoading = ref(false)
const marketInstalling = ref('')
// 更新检查（E-05）
const update = ref({ status: '', current: '', latest: '', notes: '', error: '' })
const updateChecking = ref(false)

const loadMarket = async () => {
  marketLoading.value = true
  try {
    const res = await getModuleMarket()
    const d = res.data || {}
    // 后端字段叫 modules，页面上统一按 items 渲染
    market.value = { status: d.status || '', error: d.message || '', items: d.items || d.modules || [] }
  } catch (e) {
    market.value = { status: 'error', items: [], error: e?.response?.data?.message || '市场清单拉取失败' }
  } finally {
    marketLoading.value = false
  }
}

const installFromMarket = async row => {
  await ElMessageBox.confirm(
    `从市场安装「${row.title}」v${row.version}？会先校验 sha256 再走本地安装闸门；装好默认是启用状态。`,
    '确认安装', { type: 'info', confirmButtonText: '安装' }
  )
  installing.value = row.key
  marketInstalling.value = row.key
  try {
    const res = await installMarketModule(row.key)
    ElMessage.success(`已安装 ${res.data.key}（${res.data.files} 个文件）`)
    await loadMarket()
    await load()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '安装失败')
  } finally {
    installing.value = false
    marketInstalling.value = ''
  }
}

const checkUpdate = async () => {
  updateChecking.value = true
  try {
    const res = await checkSystemUpdate()
    const d = res.data || {}
    update.value = {
      status: d.status || '',
      current: d.current && d.current.version ? d.current.version : (d.current || ''),
      latest: d.latest && d.latest.version ? d.latest.version : (d.latest || ''),
      notes: d.notes || (d.latest && d.latest.notes) || '',
      error: d.message || '',
    }
    if (update.value.status === 'new') ElMessage.warning(`发现新版本 ${update.value.latest}`)
    else if (update.value.status === 'latest') ElMessage.success('已是最新版本')
  } catch (e) {
    update.value = { status: 'error', current: update.value.current, error: e?.response?.data?.message || '检查失败' }
  } finally {
    updateChecking.value = false
  }
}

const installOf = key => installs.value.find(x => x.key === key) || null

const onPick = e => {
  file.value = e.target.files?.[0] || null
  check.value = null
}

const runPreflight = async () => {
  if (!file.value) return
  checking.value = true
  try {
    const res = await preflightModule(file.value)
    check.value = res.data
    if (!res.data.ok) ElMessage.warning('预检未通过，见下方原因')
  } catch (e) {
    check.value = { ok: false, errors: [e?.response?.data?.message || '预检请求失败'], manifest: {}, warnings: [] }
  } finally {
    checking.value = false
  }
}

const runInstall = async () => {
  installing.value = true
  try {
    const res = await uploadModule(file.value)
    ElMessage.success(`已安装 ${res.data.key}（${res.data.files} 个文件、${res.data.migrations} 个迁移）`)
    file.value = null
    check.value = null
    if (fileInput.value) fileInput.value.value = ''
    await load()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '安装失败')
  } finally {
    installing.value = false
  }
}

const removeModule = async row => {
  await ElMessageBox.confirm(
    `卸载「${row.title}」？会删除 app/Modules 下的模块目录与它的迁移副本，模块的数据库表不会自动删除。`,
    '确认卸载', { type: 'warning', confirmButtonText: '卸载' }
  )
  try {
    const res = await uninstallModule(row.key)
    ElMessage.success(`已卸载，清理迁移副本 ${res.data.migrations_removed} 个`)
    await load()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '卸载失败')
  }
}

// ---- 业务包整包：上传 → 预检 → 安装 / 整包卸载 ----
const loadPackages = async () => {
  try {
    const res = await getModulePackages()
    packages.value = res.data.packages || []
    if ((res.data.conflicts || []).length) {
      ElMessage.warning(`有 ${res.data.conflicts.length} 个模块标识冲突（内置优先），见模块明细分页`)
    }
  } catch (e) {
    packages.value = []
  }
}

const onPickPkg = e => {
  pkgFile.value = e.target.files?.[0] || null
  pkgCheck.value = null
}

const runPkgPreflight = async () => {
  if (!pkgFile.value) return
  pkgChecking.value = true
  try {
    const res = await preflightModulePackage(pkgFile.value)
    pkgCheck.value = res.data
    if (!res.data.ok) ElMessage.warning('预检未通过，见下方原因')
  } catch (e) {
    pkgCheck.value = { ok: false, errors: [e?.response?.data?.message || '预检请求失败'], warnings: [] }
  } finally {
    pkgChecking.value = false
  }
}

const runPkgInstall = async () => {
  pkgInstalling.value = true
  try {
    const res = await uploadModulePackage(pkgFile.value)
    const d = res.data || {}
    ElMessage.success(`已安装 ${d.key}：${(d.modules || []).length} 个模块、${d.migrations || 0} 个迁移`)
    pkgFile.value = null
    pkgCheck.value = null
    pkgUploader.value = false
    if (pkgFileInput.value) pkgFileInput.value.value = ''
    await load()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '整包安装失败')
  } finally {
    pkgInstalling.value = false
  }
}

const removePackage = async row => {
  await ElMessageBox.confirm(
    `整包卸载「${row.title}」？会删除磁盘上的模块目录、迁移副本与静态产物。数据库表和数据不会被删除。`,
    '确认卸载整包', { type: 'warning', confirmButtonText: '卸载' }
  )
  pkgBusy.value = row.key
  try {
    await uninstallModulePackage(row.key)
    ElMessage.success(`已卸载 ${row.key}，站点回到无此业务包的状态`)
    await load()
  } catch (e) {
    ElMessage.error(e?.response?.data?.message || '整包卸载失败')
  } finally {
    pkgBusy.value = ''
  }
}

const filteredModules = computed(() => {
  if (!filter.value) return modules.value
  const b = bundles.value.find(x => (x.name || 'platform') === filter.value)
  return b ? b.modules : []
})

const bundleLabel = row => {
  const b = bundles.value.find(x => (x.modules || []).some(m => m.key === row.key))
  return b ? b.label : '—'
}

const load = async () => {
  loading.value = true
  try {
    const res = await getModuleBundles()
    bundles.value = res.data.bundles || []
    try {
      const r2 = await getModules()
      modules.value = r2.data.list || []
    } catch (e) {
      modules.value = []
    }
    try {
      const r3 = await getModuleInstalls()
      installs.value = r3.data.list || []
    } catch (e) {
      installs.value = []
    }
    await loadPackages()
  } finally {
    loading.value = false
  }
}

const confirmToggle = async (b, val) => {
  const on = !!val
  const tip = on
    ? `启用「${b.label}」？${b.count} 个模块的接口与后台菜单会重新挂载。`
    : `停用「${b.label}」？${b.count} 个模块的接口会立即卸载，前台相关请求返回 404。平台的内容、页面、导航、会员不受影响。`

  await ElMessageBox.confirm(tip, on ? '确认启用' : '确认停用', {
    type: on ? 'info' : 'warning',
    confirmButtonText: on ? '启用' : '停用',
  })

  busy.value = b.name
  try {
    await toggleModuleBundle(b.name, on)
    ElMessage.success(on ? '已启用' : '已停用')
    await load()
  } finally {
    busy.value = ''
  }
}

const toggleOne = async (row, val) => {
  busy.value = row.key
  try {
    await toggleModule(row.key, !!val)
    ElMessage.success('已更新')
    await load()
  } finally {
    busy.value = ''
  }
}

onMounted(() => {
  load()
  loadMarket()
  checkUpdate()
})
</script>

<style scoped>
.bundle-card { margin-bottom: 16px; }
.bundle-card.is-off { opacity: .72; }
.empty-tip { font-size: 12px; color: #909399; padding: 10px 0 2px; }
.ver-line { font-size: 13px; display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
.ver-notes { font-size: 12px; color: #606266; line-height: 1.7; white-space: pre-wrap; margin-bottom: 8px; }
.ver-error { font-size: 12px; color: #f56c6c; line-height: 1.7; margin-bottom: 8px; }
.ver-tip { font-size: 12px; color: #909399; line-height: 1.8; }
.ver-tip code { background: #f5f7fa; padding: 1px 5px; border-radius: 3px; color: #c7254e; }
.bundle-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
.bundle-name { font-size: 16px; font-weight: 600; }
.bundle-count { font-size: 13px; color: #606266; margin-bottom: 6px; }
.bundle-count b { font-size: 18px; color: #303133; }
.bundle-desc { font-size: 12px; color: #909399; line-height: 1.6; margin-bottom: 12px; }
.bundle-lock { font-size: 12px; color: #c0c4cc; }
.table-head { display: flex; align-items: center; justify-content: space-between; }
.protected { color: #c0c4cc; font-size: 12px; }
.sub { font-size: 12px; color: #909399; }
.upload-row { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
.picked { font-size: 13px; color: #606266; }
.check-result { margin-top: 14px; }
.sha { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12px; }
.src { font-size: 12px; color: #606266; }
.src em { font-style: normal; color: #909399; margin-left: 4px; }
.src.builtin { color: #c0c4cc; }
.pkg-ver { font-style: normal; color: #909399; font-size: 12px; }
.pkg-upload { margin-top: 14px; padding-top: 14px; border-top: 1px dashed #ebeef5; }
.pkg-mods { font-size: 12px; color: #606266; line-height: 1.8; word-break: break-all; }
</style>
