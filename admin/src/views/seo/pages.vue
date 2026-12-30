<template>
  <el-card shadow="never">
    <template #header>
      <div class="hd">
        <span>页面 SEO 配置</span>
        <div>
          <el-button @click="auditVisible = true; loadAudit()">全站体检</el-button>
          <el-button @click="importVisible = true">批量导入 CSV</el-button>
          <el-button type="primary" @click="openEdit(null)">新增配置</el-button>
        </div>
      </div>
    </template>

    <div class="bar">
      <el-input
        v-model="keyword"
        placeholder="按路径搜索，如 /shop/industries"
        clearable
        style="width:320px"
        @keyup.enter="load"
        @clear="load"
      />
      <el-button @click="load">搜索</el-button>
      <span class="tip">路径支持精确（/shop/pattern/2072）、前缀（/shop/industries/）、通配（/shop/*）；越精确越优先。</span>
    </div>

    <el-table v-loading="loading" :data="list" size="small" border>
      <el-table-column prop="path" label="路径" min-width="240" show-overflow-tooltip />
      <el-table-column label="标题" min-width="220" show-overflow-tooltip>
        <template #default="{ row }">
          <span :style="{ color: stateColor(row._report?.title_state) }">{{ row.title || '（未配置）' }}</span>
        </template>
      </el-table-column>
      <el-table-column label="描述" min-width="220" show-overflow-tooltip>
        <template #default="{ row }">
          <span :style="{ color: stateColor(row._report?.desc_state) }">{{ row.description || '（未配置）' }}</span>
        </template>
      </el-table-column>
      <el-table-column label="robots" width="150">
        <template #default="{ row }">
          <el-tag v-if="row.robots" size="small" :type="row.robots.includes('noindex') ? 'warning' : 'success'">
            {{ row.robots }}
          </el-tag>
          <span v-else class="muted">跟随默认</span>
        </template>
      </el-table-column>
      <el-table-column label="优先级" width="90">
        <template #default="{ row }">
          <el-tag size="small" :type="['success', 'primary', 'info'][row.priority] || 'info'">
            {{ ['精确', '前缀', '通配'][row.priority] || row.priority }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="updated_at" label="更新时间" width="150" />
      <el-table-column label="操作" width="150" fixed="right">
        <template #default="{ row }">
          <el-button link type="primary" @click="openEdit(row)">编辑</el-button>
          <el-button link type="danger" @click="remove(row)">删除</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-pagination
      v-model:current-page="page"
      :page-size="pageSize"
      :total="total"
      layout="total, prev, pager, next"
      style="margin-top:12px;justify-content:flex-end"
      @current-change="load"
    />

    <!-- 编辑抽屉 -->
    <el-drawer v-model="editVisible" :title="form.id ? '编辑页面 SEO' : '新增页面 SEO'" size="720px">
      <el-form :model="form" label-width="110px">
        <el-form-item label="路径" required>
          <el-input v-model="form.path" placeholder="/shop/industries/knitting" @blur="normalize" />
          <div class="tip">以 / 开头；结尾 / 表示该目录下所有页面；结尾 * 表示整个前缀下的全部路径。</div>
        </el-form-item>

        <el-form-item label="标题">
          <el-input v-model="form.title" maxlength="200" show-word-limit />
          <div class="tip">
            建议 ≤ {{ limits.title_max }} 字。留空则沿用页面自身标题（再套全局标题模板）。
            <el-progress
              :percentage="pct(form.title, limits.title_max)"
              :status="pct(form.title, limits.title_max) > 100 ? 'exception' : undefined"
              :stroke-width="4"
              :show-text="false"
              style="margin-top:6px"
            />
          </div>
        </el-form-item>

        <el-form-item label="描述">
          <el-input v-model="form.description" type="textarea" :rows="3" maxlength="400" show-word-limit />
          <div class="tip">
            建议 ≤ {{ limits.desc_max }} 字。
            <el-progress
              :percentage="pct(form.description, limits.desc_max)"
              :status="pct(form.description, limits.desc_max) > 100 ? 'exception' : undefined"
              :stroke-width="4"
              :show-text="false"
              style="margin-top:6px"
            />
          </div>
        </el-form-item>

        <!-- SERP 预览 -->
        <el-form-item label="搜索结果预览">
          <div class="serp">
            <div class="serp-url">https://shop.tllos.com{{ form.path || '/' }}</div>
            <div class="serp-title">{{ serpTitle }}</div>
            <div class="serp-desc">{{ form.description || '（描述为空时 Google 会自己从正文摘一段，通常很丑）' }}</div>
          </div>
        </el-form-item>

        <el-form-item label="关键词">
          <el-input v-model="form.keywords" placeholder="针织提花,花型设计（对 Google 权重几乎无影响，主要给百度）" />
        </el-form-item>

        <el-form-item label="robots">
          <el-select v-model="form.robots" clearable placeholder="跟随全局默认" style="width:280px" allow-create filterable>
            <el-option label="index, follow" value="index, follow" />
            <el-option label="noindex, follow" value="noindex, follow" />
            <el-option label="noindex, nofollow" value="noindex, nofollow" />
          </el-select>
        </el-form-item>

        <el-form-item label="canonical">
          <el-input v-model="form.canonical" placeholder="留空 = 指向自己" />
        </el-form-item>

        <el-divider content-position="left">社交分享</el-divider>

        <el-form-item label="og:title">
          <el-input v-model="form.og_title" placeholder="留空则用上面的标题" />
        </el-form-item>
        <el-form-item label="og:description">
          <el-input v-model="form.og_description" placeholder="留空则用上面的描述" />
        </el-form-item>
        <el-form-item label="og:image">
          <el-input v-model="form.og_image" placeholder="/images/og/xxx.jpg" />
        </el-form-item>

        <el-divider content-position="left">结构化数据</el-divider>

        <el-form-item label="附加 JSON-LD">
          <el-input
            v-model="form.jsonld_extra"
            type="textarea"
            :rows="4"
            placeholder='例如 {"@context":"https://schema.org","@type":"FAQPage"}'
          />
          <div class="tip">会与页面自带的 JSON-LD 合并；JSON 写错会直接拒绝保存，不会带病上线。</div>
        </el-form-item>

        <el-form-item label="备注">
          <el-input v-model="form.note" placeholder="为什么给它单独配（方便以后自己或同事看）" />
        </el-form-item>
      </el-form>

      <template #footer>
        <el-button @click="preview">看合并结果</el-button>
        <el-button @click="editVisible = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="submit">保存</el-button>
      </template>
    </el-drawer>

    <!-- 体检抽屉 -->
    <el-drawer v-model="auditVisible" title="全站 SEO 体检" size="760px">
      <div v-loading="auditLoading">
        <template v-if="audit">
          <el-descriptions :column="3" border size="small" style="margin-bottom:12px">
            <el-descriptions-item label="已配置页面">{{ audit.total_pages }}</el-descriptions-item>
            <el-descriptions-item label="问题条数">{{ audit.total_issues }}</el-descriptions-item>
            <el-descriptions-item label="内容库规模">
              花型 {{ audit.coverage?.products ?? '-' }} / 文章 {{ audit.coverage?.posts ?? '-' }}
            </el-descriptions-item>
          </el-descriptions>

          <el-table :data="auditRows" size="small" border>
            <el-table-column prop="path" label="路径" min-width="200" show-overflow-tooltip />
            <el-table-column label="问题" min-width="260">
              <template #default="{ row }">
                <el-tag v-for="c in row.issues" :key="c" size="small" type="warning" style="margin:2px">
                  {{ labelOf(c) }}
                </el-tag>
              </template>
            </el-table-column>
          </el-table>

          <el-empty v-if="!auditRows.length" description="没有发现问题" />
        </template>
      </div>
    </el-drawer>

    <!-- 导入 CSV -->
    <el-dialog v-model="importVisible" title="批量导入页面 SEO（CSV）" width="640px">
      <el-alert
        type="info"
        :closable="false"
        title="表头必须含 path，其余可选：title, description, keywords, robots, canonical, og_image"
        description="按 path 覆盖已有配置；标题和描述都为空的行动直接跳过并回报。同一份 CSV 重复导入结果不变。"
        style="margin-bottom:12px"
      />
      <el-input v-model="csv" type="textarea" :rows="10" placeholder="path,title,description&#10;/shop/about,关于我们,福多多针织圆机厂自述" />
      <template #footer>
        <el-button @click="importVisible = false">取消</el-button>
        <el-button type="primary" :loading="importing" @click="doImport">导入</el-button>
      </template>
    </el-dialog>
  </el-card>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { getSeoPages, saveSeoPage, deleteSeoPage, resolveSeo, importSeoPages, getSeoAudit, getSeoSettings } from '@/api/seo'

const list = ref([])
const total = ref(0)
const page = ref(1)
const pageSize = 20
const keyword = ref('')
const loading = ref(false)

const editVisible = ref(false)
const saving = ref(false)
const form = ref({})
const limits = ref({ title_max: 60, desc_max: 160 })

const auditVisible = ref(false)
const auditLoading = ref(false)
const audit = ref(null)
const importVisible = ref(false)
const importing = ref(false)
const csv = ref('')

const LABELS = {
  missing_title: '缺标题',
  missing_desc: '缺描述',
  dup_title: '标题重复',
  dup_desc: '描述重复',
  title_short: '标题过短',
  title_long: '标题超长',
  desc_short: '描述过短',
  desc_long: '描述超长',
  noindex_indexable_conflict: 'noindex 却在 sitemap'
}
const labelOf = (c) => LABELS[c] || c

const load = async () => {
  loading.value = true
  try {
    const r = await getSeoPages({ keyword: keyword.value, page: page.value, page_size: pageSize })
    list.value = r.data?.list || []
    total.value = r.data?.total || 0
  } finally {
    loading.value = false
  }
}

const stateColor = (s) => (s === 'empty' ? '#c0c4cc' : s === 'short' || s === 'long' ? '#e6a23c' : '')

const pct = (v, max) => Math.min(100, Math.round(((v || '').length / Math.max(1, Number(max) || 1)) * 100))

const serpTitle = computed(() => {
  const t = form.value.title || form.value.path || ''
  const site = 'TLLOS'
  return t.includes(site) ? t : `${t} | ${site}`
})

const normalize = () => {
  let p = (form.value.path || '').trim()
  if (p && !p.startsWith('/')) p = '/' + p
  form.value.path = p
}

const openEdit = (row) => {
  form.value = row
    ? { ...row }
    : { path: '', title: '', description: '', robots: '', canonical: '', og_image: '', og_title: '', og_description: '', keywords: '', jsonld_extra: '', note: '', priority: 0, status: 1 }
  editVisible.value = true
}

const submit = async () => {
  saving.value = true
  try {
    await saveSeoPage(form.value)
    ElMessage.success('已保存')
    editVisible.value = false
    load()
  } finally {
    saving.value = false
  }
}

const preview = async () => {
  normalize()
  const r = await resolveSeo({ path: form.value.path })
  const d = r.data || {}
  ElMessageBox.alert(
    `<pre style="white-space:pre-wrap;font-size:12px;line-height:1.7">${JSON.stringify(
      { title: d.title, description: d.description, robots: d.robots, canonical: d.canonical, jsonLd: d.jsonLd?.length ?? 0 },
      null,
      2
    )}</pre>`,
    '线上实际会输出的值（预览）',
    { dangerouslyUseHTMLString: true }
  )
}

const remove = async (row) => {
  await ElMessageBox.confirm(`删除 ${row.path} 的配置？前台会退回页面自身标题。`, '确认', { type: 'warning' })
  await deleteSeoPage(row.id)
  ElMessage.success('已删除')
  load()
}

const loadAudit = async () => {
  auditLoading.value = true
  try {
    const r = await getSeoAudit()
    audit.value = r.data || null
  } finally {
    auditLoading.value = false
  }
}

const auditRows = computed(() => (audit.value?.issues || []).filter((i) => (i.issues || []).length))

const doImport = async () => {
  importing.value = true
  try {
    const r = await importSeoPages(csv.value)
    ElMessage.success(`导入完成：写入 ${r.data?.saved ?? 0}，跳过 ${r.data?.skipped ?? 0}`)
    importVisible.value = false
    load()
  } finally {
    importing.value = false
  }
}

onMounted(async () => {
  load()
  const s = await getSeoSettings()
  limits.value = {
    title_max: Number(s.data?.values?.title_max || 60),
    desc_max: Number(s.data?.values?.desc_max || 160)
  }
})
</script>

<style scoped>
.hd { display: flex; align-items: center; justify-content: space-between }
.bar { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; flex-wrap: wrap }
.tip { color: #909399; font-size: 12px; line-height: 1.6; margin-top: 4px }
.muted { color: #c0c4cc }
.serp { border: 1px solid #ebeef5; border-radius: 6px; padding: 12px; background: #fff; width: 100% }
.serp-url { color: #3c4043; font-size: 12px; margin-bottom: 2px }
.serp-title { color: #1a0dab; font-size: 18px; line-height: 1.3; margin-bottom: 2px }
.serp-desc { color: #4d5156; font-size: 13px; line-height: 1.5 }
</style>
