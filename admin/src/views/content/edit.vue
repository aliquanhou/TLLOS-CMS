<template>
  <div v-loading="loading">
    <el-page-header :content="isEdit ? '编辑' + typeLabel : '新建' + typeLabel" @back="back" />

    <el-row :gutter="16" style="margin-top:16px">
      <el-col :xs="24" :md="17">
        <el-card shadow="never">
          <el-form :model="form" label-position="top">
            <el-form-item label="标题" required>
              <el-input v-model="form.title" placeholder="请输入标题" maxlength="200" show-word-limit />
            </el-form-item>

            <el-form-item label="别名（URL 访问路径）">
              <el-input v-model="form.slug" placeholder="留空自动生成" />
              <div class="hint">
                访问地址：
                <a
                  :href="`/${form.post_type}/${form.slug || 'auto-generated'}`"
                  target="_blank"
                  rel="noopener"
                >/{{ form.post_type }}/{{ form.slug || 'auto-generated' }}</a>
                <span v-if="form.status !== 1">（仅已发布对外可见）</span>
              </div>
            </el-form-item>

            <el-form-item label="摘要">
              <el-input v-model="form.summary" type="textarea" :rows="2" maxlength="500" show-word-limit />
            </el-form-item>

            <el-form-item label="正文">
              <div style="width:100%">
                <div class="editor-bar">
                  <el-radio-group v-model="editorMode" size="small">
                    <el-radio-button label="blocks">内容块</el-radio-button>
                    <el-radio-button label="html">经典 HTML</el-radio-button>
                  </el-radio-group>
                  <span class="dim">
                    {{ editorMode === 'blocks' ? `共 ${form.blocks.length} 个块 · 网页与 PDF 同一份结构` : 'HTML 仍被旧前台/检索读取' }}
                  </span>
                  <span style="flex:1" />
                  <el-button
                    v-if="editorMode === 'html' && form.content"
                    link
                    type="primary"
                    @click="convertToBlocks"
                  >把现有 HTML 转成块</el-button>
                  <el-button v-if="isEdit" link type="primary" :loading="pdfLoading" @click="exportPdf">导出 PDF</el-button>
                </div>

                <BlockEditor v-if="editorMode === 'blocks'" ref="blockEditor" v-model="form.blocks" />
                <el-input
                  v-else
                  v-model="form.content"
                  type="textarea"
                  :rows="20"
                  placeholder="支持 HTML；切到「内容块」可用结构化编辑"
                />
              </div>
            </el-form-item>
            <template v-if="fieldDefs.length">
              <el-divider content-position="left">自定义字段</el-divider>
              <el-row :gutter="16">
                <el-col v-for="f in fieldDefs" :key="f.key" :xs="24" :sm="f.type === 'textarea' ? 24 : 12">
                  <el-form-item :label="f.label" :required="!!f.required">
                    <el-input v-if="f.type === 'text'" v-model="fieldValues[f.key]" />
                    <el-input
                      v-else-if="f.type === 'textarea'"
                      v-model="fieldValues[f.key]"
                      type="textarea"
                      :rows="3"
                    />
                    <div v-else-if="f.type === 'number'" class="num-wrap">
                      <el-input v-model="fieldValues[f.key]" type="number" />
                      <span v-if="f.options && f.options.unit" class="unit">{{ f.options.unit }}</span>
                    </div>
                    <div v-else-if="f.type === 'computed'" class="calc-wrap">
                      <b>{{ fmtComputed(f, fieldValues[f.key]) }}</b>
                      <span class="calc-tag">自动计算</span>
                    </div>
                    <select v-else-if="f.type === 'select'" v-model="fieldValues[f.key]" class="native-select">
                      <option value="">不填</option>
                      <option v-for="o in f.options || []" :key="o.value" :value="o.value">
                        {{ o.label || o.value }}
                      </option>
                    </select>
                    <input
                      v-else-if="f.type === 'date'"
                      v-model="fieldValues[f.key]"
                      type="date"
                      class="native-input"
                    />
                    <el-switch
                      v-else-if="f.type === 'bool'"
                      v-model="fieldValues[f.key]"
                      :active-value="1"
                      :inactive-value="0"
                    />
                  </el-form-item>
                </el-col>
              </el-row>
              <div class="hint">
                这些字段由内容类型的定义生成；标「自动计算」的不用填，保存时按公式算。
              </div>
            </template>
          </el-form>
        </el-card>
      </el-col>

      <el-col :xs="24" :md="7">
        <el-card shadow="never" class="side">
          <el-form :model="form" label-position="top">
            <el-form-item label="状态">
              <el-select v-model="form.status" style="width:100%">
                <el-option label="草稿" :value="0" />
                <el-option label="已发布" :value="1" />
                <el-option label="待审核" :value="2" />
                <el-option label="定时发布" :value="4" />
                <el-option label="私有" :value="5" />
              </el-select>
              <div v-if="form.status === 5" class="hint">私有内容不出现在前台列表、sitemap 与搜索</div>
            </el-form-item>

            <el-form-item v-if="form.status === 4" label="发布时间" required>
              <el-date-picker
                v-model="form.published_at"
                type="datetime"
                value-format="YYYY-MM-DD HH:mm:ss"
                placeholder="选择未来的发布时间"
                style="width:100%"
              />
              <div class="hint">到点后由后台调度器每分钟自动转为已发布</div>
            </el-form-item>

            <el-form-item label="访问密码">
              <el-input
                v-model="form.password"
                :placeholder="hasPassword ? '已设密码，留空则不修改' : '留空 = 公开；填了 = 需密码才能看正文'"
                show-password
              />
              <el-checkbox v-if="hasPassword" v-model="clearPassword" style="margin-top:6px">清除密码（改为公开）</el-checkbox>
              <div class="hint">
                <template v-if="hasPassword && !clearPassword">已设密码，不回显。填写新密码可替换。</template>
                <template v-else-if="clearPassword">保存后该内容变回公开。</template>
                <template v-else>设密码后，未解锁的访客只看到标题和密码框，正文、摘要、meta 描述都不会输出。</template>
              </div>
            </el-form-item>

            <el-form-item v-if="hasCategory && catTerms.length" label="分类">
              <el-select
                v-model="catIds"
                multiple
                filterable
                allow-create
                default-first-option
                collapse-tags
                collapse-tags-tooltip
                placeholder="选择或输入新建分类"
                style="width:100%"
              >
                <el-option v-for="t in catTerms" :key="t.id" :label="t.name" :value="t.id" />
              </el-select>
            </el-form-item>

            <template v-if="hasTag">
              <el-divider content-position="left" style="margin:12px 0 10px">
                标签
                <span class="dim" style="margin-left:6px">{{ tagTerms.length }} 个可用</span>
              </el-divider>

              <el-form-item>
                <el-select
                  v-model="tagIds"
                  multiple
                  filterable
                  allow-create
                  default-first-option
                  collapse-tags
                  collapse-tags-tooltip
                  placeholder="搜索标签，或输入文字新建"
                  style="width:100%"
                >
                  <el-option-group v-for="g in tagGroups" :key="g.key" :label="g.label">
                    <el-option v-for="t in g.items" :key="t.id" :label="t.name" :value="t.id">
                      <span class="opt-name">{{ t.name }}</span>
                      <span v-if="t.count" class="opt-count">{{ t.count }}</span>
                    </el-option>
                  </el-option-group>
                </el-select>
                <div class="hint">
                  已选 {{ tagIds.length }} 个。标签只服务文章聚合与标签页，不会变成商城目录。
                </div>
              </el-form-item>

              <div v-if="tagIds.length" class="chips">
                <el-tag
                  v-for="t in selectedTags"
                  :key="t.id"
                  size="small"
                  closable
                  class="chip"
                  @close="removeTag(t.id)"
                >{{ t.name }}</el-tag>
              </div>

              <div v-if="recentTags.length" class="recent">
                <div class="hint">常用（按引用数）：</div>
                <el-tag
                  v-for="t in recentTags"
                  :key="t.id"
                  size="small"
                  class="chip chip--add"
                  @click="toggleTag(t.id)"
                >+ {{ t.name }}</el-tag>
              </div>
            </template>

            <el-form-item v-if="isPage" label="父级页面">
              <el-select v-model="form.parent_id" clearable placeholder="顶级页面" style="width:100%">
                <el-option
                  v-for="p in parentOptions"
                  :key="p.id"
                  :label="p.title"
                  :value="p.id"
                />
              </el-select>
            </el-form-item>

            <el-form-item label="排序权重">
              <el-input-number v-model="form.sort" :min="0" style="width:100%" />
            </el-form-item>

            <el-form-item label="置顶">
              <el-switch v-model="form.is_top" :active-value="1" :inactive-value="0" />
            </el-form-item>
          </el-form>


          <div class="actions">
            <el-button type="primary" :loading="saving" @click="save">保存</el-button>
            <el-button @click="back">返回</el-button>
          </div>
        </el-card>

        <el-card v-if="isEdit" shadow="never" class="side">
          <template #header>
            <div class="card-head">
              <span>版本历史</span>
              <el-button link type="primary" @click="openRevisions">查看（{{ revisions.length }}）</el-button>
            </div>
          </template>
          <div v-if="!revisions.length" class="dim">尚无历史版本</div>
          <div v-for="r in revisions.slice(0, 3)" :key="r.id" class="rev-line">
            <span class="rev-no">r{{ r.revision_no }}</span>
            <span class="rev-title">{{ r.title || '（无标题）' }}</span>
            <span class="rev-time">{{ r.created_at }}</span>
          </div>
        </el-card>

        <el-card shadow="never" class="side">
          <el-collapse>
            <el-collapse-item title="SEO 设置" name="seo">
              <el-form :model="form" label-position="top">
                <el-form-item label="SEO 标题">
                  <el-input v-model="form.seo_title" maxlength="255" />
                </el-form-item>
                <el-form-item label="关键词">
                  <el-input v-model="form.seo_keywords" maxlength="255" />
                </el-form-item>
                <el-form-item label="描述">
                  <el-input v-model="form.seo_description" type="textarea" :rows="3" maxlength="500" />
                </el-form-item>
              </el-form>
            </el-collapse-item>
          </el-collapse>
        </el-card>
      </el-col>
    </el-row>

    <!-- 版本历史抽屉 -->
    <el-drawer v-model="revDrawer" title="版本历史" size="640px">
      <div v-if="!revisions.length" class="dim">尚无历史版本，保存一次后即可看到变化前的快照</div>
      <el-table v-else :data="revisions" size="small">
        <el-table-column label="版本" width="70">
          <template #default="{ row }">r{{ row.revision_no }}</template>
        </el-table-column>
        <el-table-column prop="title" label="标题" min-width="140" show-overflow-tooltip />
        <el-table-column prop="note" label="说明" width="120" show-overflow-tooltip />
        <el-table-column prop="created_at" label="时间" width="150" />
        <el-table-column label="操作" width="180" align="right">
          <template #default="{ row }">
            <el-button link type="primary" @click="previewRevision(row)">查看</el-button>
            <el-button link type="primary" @click="diffRevision(row)">对比</el-button>
            <el-button link type="warning" @click="rollback(row)">回滚</el-button>
          </template>
        </el-table-column>
      </el-table>

      <div v-if="revDiff" class="preview">
        <div class="preview-head">
          对比 {{ revDiff.from }} → {{ revDiff.to }}（{{ revDiff.diff.changed }} 处变化）
          <el-button link @click="revDiff = null">收起</el-button>
        </div>
        <div v-if="revDiff.diff.changed === 0" class="dim">这一版与当前内容完全一致。</div>
        <div v-for="f in revDiff.diff.fields.filter(x => x.changed)" :key="f.field" class="diff-field">
          <div class="diff-label">
            {{ f.label }}
            <span class="dim">新增 {{ f.added }} 行 · 删除 {{ f.removed }} 行</span>
          </div>
          <div class="diff-body">
            <div v-for="(l, i) in f.lines" :key="i" :class="['diff-line', 'diff-line--' + (l.op === '+' ? 'add' : l.op === '-' ? 'del' : 'ctx')]">
              <span class="diff-no">{{ l.op === '+' ? (l.right || '') : (l.left || '') }}</span>
              <span class="diff-op">{{ l.op === ' ' ? '' : l.op }}</span>
              <span class="diff-text">{{ l.text }}</span>
            </div>
            <div v-if="f.truncated" class="dim">内容过长，只显示前 400 行。</div>
          </div>
        </div>
      </div>

      <div v-if="preview" class="preview">
        <div class="preview-head">
          r{{ preview.revision_no }} · {{ preview.title }}
          <el-button link @click="preview = null">收起</el-button>
        </div>
        <pre class="preview-body">{{ preview.content || '（空）' }}</pre>
      </div>
    </el-drawer>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessage, ElMessageBox } from 'element-plus'
import BlockEditor from './components/BlockEditor.vue'
import {
  getPostDetail,
  getPostList,
  createPost,
  updatePost,
  getPostTypes,
  getTerms,
  createTerm,
  getRevisions,
  getRevision,
  getRevisionDiff,
  restoreRevision,
  downloadPostPdf,
  getFieldDefs,
  getPostFieldValues,
  savePostFieldValues
} from '@/api/content'

const route = useRoute()
const router = useRouter()

const loading = ref(false)
const saving = ref(false)
const postTypes = ref({})
const catTerms = ref([])
const tagTerms = ref([])
const parentOptions = ref([])

// 分类与标签分开维护，保存时合并成一个 term_ids（后端 syncTerms 不区分 taxonomy）
const catIds = ref([])
const tagIds = ref([])
const orphanIds = ref([])      // 归不到这两类的历史关系，保存时原样带回，避免丢挂载
const pendingTermIds = ref([])  // 详情里拿到的原始 term_ids，等 terms 载入后再拆分

const revisions = ref([])
const revDrawer = ref(false)
const preview = ref(null)
const editorMode = ref('blocks')
const pdfLoading = ref(false)
const blockEditor = ref(null)

const postId = computed(() => Number(route.query.id) || 0)
const isEdit = computed(() => postId.value > 0)

const form = ref({
  post_type: 'post',
  title: '',
  slug: '',
  summary: '',
  content: '',
  blocks: [],
  status: 0,
  published_at: '',
  sort: 0,
  is_top: 0,
  parent_id: 0,
  term_ids: [],
  seo_title: '',
  seo_keywords: '',
  seo_description: '',
  password: ''
})

// C-09：编辑时后端只回 has_password，不回哈希。留空 = 不改，勾「清除密码」= 取消
const hasPassword = ref(false)
const clearPassword = ref(false)

const currentType = computed(() => postTypes.value[form.value.post_type] || {})
const typeLabel = computed(() => currentType.value.label || '内容')
const taxonomies = computed(() => currentType.value.taxonomies || [])
const categoryTaxonomy = computed(() => taxonomies.value[0] || '')
const hasCategory = computed(() => !!categoryTaxonomy.value)
const hasTag = computed(() => taxonomies.value.includes('post_tag'))
const isPage = computed(() => form.value.post_type === 'page')

/** id → taxonomy，用来把后端回来的一串 term_ids 拆回分类与标签 */
const termTaxMap = computed(() => {
  const m = {}
  catTerms.value.forEach(t => { m[t.id] = t.taxonomy })
  tagTerms.value.forEach(t => { m[t.id] = t.taxonomy })
  return m
})

/** 标签按父级维度分组：品牌 / 型号 / 供货商 / 提货商 … */
const tagGroups = computed(() => {
  const nameById = new Map(tagTerms.value.map(t => [t.id, t.name]))
  const buckets = new Map()
  tagTerms.value.forEach(t => {
    const p = Number(t.parent_id) || 0
    if (!buckets.has(p)) buckets.set(p, [])
    buckets.get(p).push(t)
  })
  const groups = []
  buckets.forEach((items, p) => {
    groups.push({
      key: p,
      label: p ? (nameById.get(p) || `维度 #${p}`) : '未归维度',
      items: items.sort((a, b) => (b.count || 0) - (a.count || 0) || a.name.localeCompare(b.name))
    })
  })
  // 顶级组在前，其余按词条数降序
  groups.sort((a, b) => (a.key === 0 ? -1 : b.key === 0 ? 1 : b.items.length - a.items.length))
  return groups
})

/** 已选标签对象（用于 chips 展示） */
const selectedTags = computed(() => {
  const map = new Map(tagTerms.value.map(t => [t.id, t]))
  return tagIds.value
    .map(id => map.get(id))
    .filter(Boolean)
})

/** 常用标签：有引用数的取前 8 个 */
const recentTags = computed(() =>
  tagTerms.value
    .filter(t => (t.count || 0) > 0 && !tagIds.value.includes(t.id))
    .sort((a, b) => b.count - a.count)
    .slice(0, 8)
)

const toggleTag = id => {
  tagIds.value = tagIds.value.includes(id)
    ? tagIds.value.filter(x => x !== id)
    : [...tagIds.value, id]
}

const removeTag = id => {
  tagIds.value = tagIds.value.filter(x => x !== id)
}

/** 把原始 term_ids 拆成 分类 / 标签 / 其他 */
const splitTermIds = () => {
  const raw = pendingTermIds.value || []
  if (!raw.length) {
    catIds.value = []
    tagIds.value = []
    orphanIds.value = []
    return
  }
  const m = termTaxMap.value
  if (!Object.keys(m).length) return // terms 还没载入，等 loadTerms 之后再来一次
  catIds.value = raw.filter(id => m[id] === 'post_category' || m[id] === 'product_cat')
  tagIds.value = raw.filter(id => m[id] === 'post_tag')
  orphanIds.value = raw.filter(id => !m[id])
}

const back = () => router.push({ path: '/content/posts' })

const loadTypes = async () => {
  const res = await getPostTypes()
  postTypes.value = res.data || {}
}

const loadTerms = async () => {
  const cat = categoryTaxonomy.value
  const tasks = []
  if (cat) {
    tasks.push(getTerms({ taxonomy: cat }).then(r => { catTerms.value = r.data || [] }))
  }
  if (hasTag.value) {
    tasks.push(getTerms({ taxonomy: 'post_tag' }).then(r => { tagTerms.value = r.data || [] }))
  }
  await Promise.all(tasks)
  splitTermIds()
}

const loadParents = async () => {
  if (!isPage.value) return
  const res = await getPostList({ type: 'page', page_size: 100 })
  parentOptions.value = (res.data.list || []).filter(p => p.id !== postId.value)
}

/* ---------- 自定义字段：按当前内容类型动态出表单 ---------- */
const fieldDefs = ref([])
const fieldValues = ref({})

const loadFields = async () => {
  if (!form.value.post_type) return
  try {
    const res = await getFieldDefs(form.value.post_type)
    fieldDefs.value = res.data.defs || []
  } catch (e) {
    fieldDefs.value = []
  }
  if (!fieldDefs.value.length) return

  const vals = {}
  fieldDefs.value.forEach(f => {
    vals[f.key] = f.type === 'bool' ? 0 : ''
  })

  if (isEdit.value && postId.value) {
    try {
      const res = await getPostFieldValues(postId.value)
      Object.entries(res.data.values || {}).forEach(([k, v]) => {
        if (v !== null && v !== undefined) vals[k] = v
      })
    } catch (e) {
      /* 新内容还没有字段值，忽略 */
    }
  }
  fieldValues.value = vals
}

/** 保存字段值（主表单存完后调用） */
const persistFields = async id => {
  if (!fieldDefs.value.length || !id) return
  try {
    const res = await savePostFieldValues(id, fieldValues.value)
    Object.entries(res.data.values || {}).forEach(([k, v]) => {
      fieldValues.value[k] = v
    })
  } catch (e) {
    ElMessage.warning('字段值没存上（内容本身已保存，可在字段页检查字段定义）')
  }
}

/** 计算字段显示：去掉浮点尾巴，最多 6 位小数 */
const fmtComputed = (f, v) => {
  if (v === null || v === undefined || v === '') return '—'
  const n = Number(v)
  if (!Number.isFinite(n)) return String(v)
  return String(Math.round(n * 1000000) / 1000000)
}

const loadDetail = async () => {
  if (!isEdit.value) return
  const res = await getPostDetail(postId.value)
  const d = res.data || {}
  form.value = {
    post_type: d.post_type || 'page',
    title: d.title || '',
    slug: d.slug || '',
    summary: d.summary || '',
    content: d.content || '',
    blocks: (d.blocks || []).map((b, i) => ({ __k: b.id || `k${i}`, type: b.type, data: b.data || {} })),
    status: Number(d.status) || 0,
    published_at: d.published_at || '',
    sort: Number(d.sort) || 0,
    is_top: Number(d.is_top) || 0,
    parent_id: Number(d.parent_id) || 0,
    term_ids: d.term_ids || [],
    seo_title: d.seo_title || '',
    seo_keywords: d.seo_keywords || '',
    seo_description: d.seo_description || '',
    password: ''
  }
  hasPassword.value = !!d.has_password
  clearPassword.value = false
  // 分类与标签分开回填：先存原始 id，等 terms 载入后按 taxonomy 拆开
  pendingTermIds.value = d.term_ids || []
  splitTermIds()
  // 没有结构化正文的老内容默认落在经典 HTML 视图，避免一进来就是空块面板
  editorMode.value = form.value.blocks.length ? 'blocks' : 'html'
}

/** 把现有 HTML 正文包成一个段落块，作为结构化的起点 */
const convertToBlocks = () => {
  const html = (form.value.content || '').trim()
  if (!html) return
  form.value.blocks = [
    { __k: 'k0', type: 'paragraph', data: { text: html } }
  ]
  editorMode.value = 'blocks'
  ElMessage.success('已转为 1 个文本块，可继续插入参数表、机台兼容等块')
}

const loadRevisions = async () => {
  if (!isEdit.value) return
  const res = await getRevisions(postId.value)
  revisions.value = res.data || []
}

/** 字符串项 = 刚敲进去的新名字：按所属分类法先建 term，再换成 id */
const resolveIds = async (ids, taxonomy, bucket) => {
  const out = []
  for (const item of ids) {
    if (typeof item === 'number') { out.push(item); continue }
    const name = String(item).trim()
    if (!name) continue
    try {
      const res = await createTerm({ name, taxonomy })
      if (res.data && res.data.id) {
        out.push(res.data.id)
        if (bucket) {
          bucket.value = [
            ...bucket.value,
            { id: res.data.id, name, slug: res.data.slug, taxonomy, parent_id: 0, count: 0 }
          ]
        }
      }
    } catch (e) {
      ElMessage.warning(`「${name}」没建成（可能同名已存在），已跳过`)
    }
  }
  return out
}

const resolveCreatedTerms = async () => {
  if (hasCategory.value && catIds.value.some(x => typeof x !== 'number')) {
    catIds.value = await resolveIds(catIds.value, categoryTaxonomy.value, catTerms)
  }
  if (hasTag.value && tagIds.value.some(x => typeof x !== 'number')) {
    tagIds.value = await resolveIds(tagIds.value, 'post_tag', tagTerms)
  }
  const merged = [
    ...catIds.value.filter(x => typeof x === 'number'),
    ...tagIds.value.filter(x => typeof x === 'number'),
    ...orphanIds.value
  ]
  form.value.term_ids = merged
  return merged
}

const save = async () => {
  if (!form.value.title.trim()) {
    ElMessage.warning('标题必填')
    return
  }
  if (form.value.status === 4 && !form.value.published_at) {
    ElMessage.warning('定时发布需要填写发布时间')
    return
  }

  saving.value = true
  try {
    await resolveCreatedTerms()
    const payload = { ...form.value }
    delete payload.blocks

    // C-09：密码语义收口——空串=不改（已有密码时）/公开（本来没密码）；勾清除=真的清
    if (clearPassword.value) {
      payload.password = ''
    } else if (!String(payload.password || '').trim()) {
      payload.password = hasPassword.value ? '__keep__' : ''
    }

    // 编辑视图即权威：块模式提交 blocks（content 由服务端渲染回写），HTML 模式提交 content 并清空结构化正文
    if (editorMode.value === 'blocks') {
      payload.blocks = form.value.blocks.map(b => ({
        ...(b.id ? { id: b.id } : {}),
        type: b.type,
        data: b.data || {}
      }))
      delete payload.content
    } else {
      payload.blocks = []
    }

    if (isEdit.value) {
      await updatePost(postId.value, payload)
      await persistFields(postId.value)
      ElMessage.success('已保存')
      await loadRevisions()
      await loadDetail()
      await loadFields()
    } else {
      const res = await createPost(payload)
      if (res.data && res.data.id) {
        await persistFields(res.data.id)
      }
      ElMessage.success('已创建')
      if (res.data && res.data.id) {
        // postId 是 computed，跳转后由 route.query 驱动，不再手工赋值
        router.replace({ path: '/content/edit', query: { id: res.data.id, type: payload.post_type } })
      }
    }
    loadTerms()
  } finally {
    saving.value = false
  }
}

/** 导出 PDF（打样单/报价单）：与网页同一份内容块 */
const exportPdf = async () => {
  if (!isEdit.value) {
    ElMessage.warning('请先保存内容再导出')
    return
  }
  pdfLoading.value = true
  try {
    const blob = await downloadPostPdf(postId.value, { doc_name: `${typeLabel.value}资料` })
    const url = URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.download = `${form.value.title || 'document'}.pdf`
    a.click()
    URL.revokeObjectURL(url)
    ElMessage.success('PDF 已导出')
  } catch (e) {
    ElMessage.error('PDF 导出失败')
  } finally {
    pdfLoading.value = false
  }
}

// 切到经典 HTML 会以 HTML 为正文权威，保存时清空内容块，这里明确告知一次
watch(editorMode, (mode, old) => {
  if (mode === 'html' && old === 'blocks' && form.value.blocks.length) {
    ElMessage.warning('经典 HTML 模式下保存会清空内容块，正文以 HTML 为准')
  }
})

const openRevisions = async () => {
  await loadRevisions()
  revDrawer.value = true
}

const previewRevision = async row => {
  const res = await getRevision(postId.value, row.id)
  preview.value = res.data
}

// C-04：和当前内容比（默认），左侧旧版右侧当前
const revDiff = ref(null)
const diffLoading = ref(false)
const diffRevision = async row => {
  diffLoading.value = true
  preview.value = null
  try {
    const res = await getRevisionDiff(postId.value, row.id, 'current')
    revDiff.value = res.data
  } finally {
    diffLoading.value = false
  }
}

const rollback = async row => {
  try {
    await ElMessageBox.confirm(
      `回滚到 r${row.revision_no}（${row.created_at}）？当前内容会先自动存为一个新版本，可再回滚回来。`,
      '回滚版本',
      { type: 'warning' }
    )
  } catch (e) {
    return
  }
  await restoreRevision(postId.value, row.id)
  ElMessage.success('已回滚')
  await loadDetail()
  await loadRevisions()
  preview.value = null
}

onMounted(async () => {
  loading.value = true
  try {
    await loadTypes()
    if (!isEdit.value) {
      form.value.post_type = route.query.type || 'post'
    }
    await loadDetail()
    if (isEdit.value) {
      form.value.post_type = route.query.type || form.value.post_type
      await loadRevisions()
    }
    await Promise.all([loadTerms(), loadParents()])
    await loadFields()
  } finally {
    loading.value = false
  }
})
</script>

<style scoped>
.side { margin-bottom: 16px; }
.actions { display: flex; gap: 8px; }
.hint { color: #a8abb2; font-size: 12px; margin-top: 4px; line-height: 1.5; }
.dim { color: #a8abb2; font-size: 12px; margin-left: 10px; }
.editor-bar { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; }
.card-head { display: flex; align-items: center; justify-content: space-between; }
.rev-line { display: flex; gap: 8px; align-items: baseline; font-size: 13px; padding: 4px 0; border-bottom: 1px dashed #f0f0f0; }
.rev-no { color: #409eff; font-weight: 600; }
.rev-title { flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rev-time { color: #b0b3b8; font-size: 12px; }
.preview { margin-top: 16px; border-top: 1px solid #eee; padding-top: 12px; }
.preview-head { display: flex; justify-content: space-between; align-items: center; font-weight: 600; font-size: 13px; }
.preview-body { background: #f7f8fa; padding: 10px; border-radius: 4px; max-height: 320px; overflow: auto; font-size: 12px; white-space: pre-wrap; }
.diff-field { margin-top: 14px; }
.diff-label { font-size: 13px; font-weight: 600; margin-bottom: 6px; display: flex; gap: 10px; align-items: baseline; }
.diff-body { border: 1px solid #ebeef5; border-radius: 4px; max-height: 300px; overflow: auto; font-size: 12px; }
.diff-line { display: flex; gap: 6px; padding: 1px 8px; white-space: pre-wrap; word-break: break-all; }
.diff-line--add { background: #eaf7ea; }
.diff-line--del { background: #fdecec; }
.diff-line--ctx { color: #7a8699; }
.diff-no { width: 34px; text-align: right; color: #a8b0bd; flex: none; }
.diff-op { width: 10px; flex: none; }
.diff-text { flex: 1; }
.field-form { padding-bottom: 4px; }
.num-wrap { display: flex; align-items: center; gap: 8px; width: 100%; }
.num-wrap .unit { color: #a8abb2; font-size: 12px; white-space: nowrap; }
.calc-wrap { display: flex; align-items: center; gap: 10px; height: 32px; }
.calc-wrap b { font-size: 15px; color: #303133; }
.calc-tag {
  font-size: 11px; color: #4b5bd6; background: #eef2ff; border-radius: 4px; padding: 1px 7px;
}
.native-select, .native-input {
  width: 100%; height: 32px; box-sizing: border-box; padding: 0 10px;
  border: 1px solid #dcdfe6; border-radius: 4px; font-size: 13px; background: #fff; color: #303133;
}
.native-select:focus, .native-input:focus { outline: none; border-color: #409eff; }
.opt-name { float: left; }
.opt-count { float: right; color: #a8abb2; font-size: 12px; margin-left: 12px; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; margin: 2px 0 6px; }
.chip { max-width: 100%; }
.chip--add { cursor: pointer; border-style: dashed; }
.recent { margin-top: 8px; }
</style>
