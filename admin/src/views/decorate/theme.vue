<template>
  <div v-loading="loading">
    <el-alert
      type="info"
      :closable="false"
      show-icon
      style="margin-bottom:16px"
      title="主题决定前台的样子：服务端渲染的文章 / 页面 / 归档页版式，以及全站配色（导航、按钮、卡片）。内容、商品、订单数据与主题无关，换主题不动数据。"
    />

    <el-card shadow="never" style="margin-bottom:16px">
      <template #header>
        <div class="cz-head">
          <b>站点定制</b>
          <span>这些项存在站点设置里，换主题不会丢；清空某一项就回到主题默认。</span>
        </div>
      </template>

      <el-form label-width="132px" label-position="left">
        <template v-for="g in groups" :key="g.key">
          <el-divider content-position="left">{{ g.title }}</el-divider>
          <el-row :gutter="16">
            <el-col v-for="f in g.fields" :key="f.key" :xs="24" :md="12">
              <el-form-item :label="f.label">
                <el-switch v-if="f.type === 'bool'" v-model="form[f.key]" />
                <el-input-number
                  v-else-if="f.type === 'int'"
                  v-model="form[f.key]"
                  :min="1"
                  :max="4000"
                  controls-position="right"
                  style="width:100%"
                />
                <el-input
                  v-else-if="f.type === 'textarea'"
                  v-model="form[f.key]"
                  type="textarea"
                  :rows="2"
                />
                <div v-else-if="f.type === 'color'" class="cz-color">
                  <el-color-picker v-model="form[f.key]" />
                  <el-input v-model="form[f.key]" style="width:130px" />
                </div>
                <el-input v-else v-model="form[f.key]" />
              </el-form-item>
            </el-col>
          </el-row>
        </template>

        <div class="cz-actions">
          <el-button :loading="savingOpts" type="primary" @click="saveOptions">保存定制</el-button>
          <el-button @click="loadOptions">重新读取</el-button>
          <span class="cz-tip">前台刷新即可看到；整页缓存会在保存时自动失效。</span>
        </div>
      </el-form>
    </el-card>

    <el-card shadow="never" style="margin-bottom:16px">
      <div class="toolbar">
        <div class="toolbar__text">
          <b>安装主题</b>
          <span>上传主题包（.zip），包内顶层要有 <code>theme.json</code>。装好不会自动启用，先看配色再切。</span>
        </div>
        <div class="toolbar__act">
          <input ref="fileInput" type="file" accept=".zip" style="display:none" @change="onPick" />
          <el-button v-if="rollbackKey" :loading="rolling" @click="rollback">
            退回「{{ titleOf(rollbackKey) }}」
          </el-button>
          <el-button type="primary" :loading="uploading" @click="pick">选择主题包</el-button>
        </div>
      </div>
    </el-card>

    <el-row :gutter="16">
      <el-col v-for="t in themes" :key="t.key" :xs="24" :sm="12" :md="8">
        <el-card shadow="never" class="theme-card" :class="{ 'is-active': t.active }">
          <!-- 配色预览：拿 theme.json 的 colors 直接铺，所见即所得 -->
          <div class="theme-preview" :style="{ background: color(t, 'background') || '#ffffff' }">
            <div class="pv-bar" :style="{ background: color(t, 'primary') || '#c8102e' }">
              <span>{{ t.title }}</span>
            </div>
            <div class="pv-body">
              <div class="pv-title" :style="{ color: color(t, 'text') || '#111827' }">标题文字</div>
              <div class="pv-line" :style="{ background: color(t, 'text') || '#111827' }"></div>
              <div class="pv-line short" :style="{ background: color(t, 'text') || '#111827' }"></div>
              <div class="pv-btns">
                <span class="pv-btn" :style="{ background: color(t, 'primary') || '#c8102e' }">按钮</span>
                <span class="pv-btn ghost" :style="{ borderColor: color(t, 'accent') || '#1f2937', color: color(t, 'accent') || '#1f2937' }">次按钮</span>
              </div>
            </div>
          </div>

          <div class="theme-head">
            <div class="theme-name">
              {{ t.title }}
              <el-tag v-if="t.active" type="success" size="small" effect="dark">使用中</el-tag>
            </div>
            <span class="theme-ver">v{{ t.version || '1.0.0' }}</span>
          </div>

          <div class="theme-desc">{{ t.description || '未填写描述' }}</div>

          <div class="theme-meta">
            <span class="dot" :style="{ background: color(t, 'primary') }"></span>
            <code>{{ color(t, 'primary') }}</code>
            <span class="dot" :style="{ background: color(t, 'accent') }"></span>
            <code>{{ color(t, 'accent') }}</code>
            <el-tag v-if="t.has_views" size="small" type="warning" effect="plain">覆盖版式</el-tag>
            <el-tag v-if="t.parent" size="small" effect="plain">继承 {{ titleOf(t.parent) }}</el-tag>
            <template v-if="t.supports_declared">
              <el-tag v-for="s in t.supports_list.slice(0, 3)" :key="s" size="small" effect="plain">{{ s }}</el-tag>
              <el-tag v-if="t.supports_list.length > 3" size="small" effect="plain">+{{ t.supports_list.length - 3 }}</el-tag>
            </template>
            <el-tooltip v-else content="这个主题没有在 theme.json 里声明 supports，装上前无法判断它是否支持菜单、小工具、模板片段等能力（T-08）" placement="top">
              <el-tag size="small" type="danger" effect="plain">未声明兼容</el-tag>
            </el-tooltip>
          </div>

          <div class="theme-foot">
            <el-button
              v-if="!t.active"
              type="primary"
              size="small"
              :loading="busy === t.key"
              @click="activate(t)"
            >启用此主题</el-button>
            <span v-else class="active-tip">当前生效</span>
            <div class="theme-ops">
              <span class="theme-author">{{ t.author || 'tllos' }}</span>
              <el-button
                v-if="!t.active && !t.builtin"
                link
                type="danger"
                size="small"
                @click="remove(t)"
              >卸载</el-button>
            </div>
          </div>
        </el-card>
      </el-col>
    </el-row>

    <el-card shadow="never" style="margin-top:16px">
      <div class="tips">
        <b>怎么加主题：</b>在服务器 <code>backend/themes/</code> 下新建目录，放一份 <code>theme.json</code>
        （key / title / colors.primary / colors.accent / colors.background / colors.text），
        需要改版式时再加 <code>views/</code> 目录覆盖同名视图。<b>刷新本页即可看到新主题</b>，无需重启。
      </div>
    </el-card>
  </div>
</template>

<script setup>
import { ref, onMounted, computed } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { getThemes, setActiveTheme, installTheme, removeTheme, rollbackTheme, getThemeOptions, saveThemeOptions } from '@/api/decorate'

const loading = ref(false)
const busy = ref('')
const themes = ref([])
const uploading = ref(false)
const rolling = ref(false)
const rollbackKey = ref('')
const fileInput = ref(null)

// ---- 站点定制（T-06）----
const schema = ref({})
const form = ref({})
const savingOpts = ref(false)

const GROUP_TITLES = { brand: '品牌与标识', color: '配色', home: '首页', footer: '页脚', layout: '版式' }

const groups = computed(() => {
  const out = []
  const order = ['brand', 'color', 'home', 'footer', 'layout']
  order.forEach(key => {
    const fields = Object.entries(schema.value)
      .filter(([, def]) => (def.group || 'brand') === key)
      .map(([k, def]) => ({ key: k, ...def }))
    if (fields.length) out.push({ key, title: GROUP_TITLES[key] || key, fields })
  })
  return out
})

const loadOptions = async () => {
  const res = await getThemeOptions()
  const d = res.data || {}
  schema.value = d.schema || {}
  form.value = { ...(d.values || {}) }
}

const saveOptions = async () => {
  savingOpts.value = true
  try {
    const res = await saveThemeOptions(form.value)
    const d = res.data || {}
    if (d.skipped && d.skipped.length) {
      ElMessage.warning(`已保存 ${d.saved.length} 项，忽略 ${d.skipped.length} 项不认识的字段`)
    } else {
      ElMessage.success('定制已保存，前台刷新即可看到')
    }
    if (d.values) form.value = { ...d.values }
  } finally {
    savingOpts.value = false
  }
}

const color = (t, k) => (t.colors && t.colors[k]) || ''
const titleOf = k => themes.value.find(t => t.key === k)?.title || k

const load = async () => {
  loading.value = true
  try {
    const res = await getData()
    themes.value = res.list || []
    rollbackKey.value = res.rollback || ''
    await loadOptions()
  } finally {
    loading.value = false
  }
}

// 列表接口多带一个 rollback 字段（上一个主题），用于顶部"退回"按钮
const getData = async () => {
  const res = await getThemes()
  return res.data || {}
}

const rollback = async () => {
  rolling.value = true
  try {
    await rollbackTheme()
    ElMessage.success('已退回上一个主题')
    await load()
  } finally {
    rolling.value = false
  }
}

const activate = async (t) => {
  await ElMessageBox.confirm(
    `启用「${t.title}」后，前台文章 / 页面 / 归档页会立即换成这套版式与配色。随时可以切回来。`,
    '确认切换主题',
    { type: 'info', confirmButtonText: '启用' }
  )

  busy.value = t.key
  try {
    await setActiveTheme(t.key)
    ElMessage.success(`已切换到「${t.title}」`)
    await load()
  } finally {
    busy.value = ''
  }
}

onMounted(load)

const pick = () => fileInput.value && fileInput.value.click()

const onPick = async (e) => {
  const file = e.target.files && e.target.files[0]
  e.target.value = ''
  if (!file) return
  if (!/\.zip$/i.test(file.name)) {
    ElMessage.warning('主题包必须是 .zip')
    return
  }
  uploading.value = true
  try {
    const res = await installTheme(file)
    const d = res.data || {}
    ElMessage.success(res.message || `已安装「${d.title || d.key}」`)
    if (d.warnings && d.warnings.length) {
      ElMessageBox.alert(
        `<div style="max-height:260px;overflow:auto;font-size:12px;line-height:1.8">${d.warnings.map(w => `· ${w}`).join('<br>')}</div>`,
        '安装提示（不影响使用，建议过一眼）',
        { dangerouslyUseHTMLString: true, confirmButtonText: '知道了' }
      ).catch(() => {})
    }
    await load()
  } finally {
    uploading.value = false
  }
}

const remove = async (t) => {
  await ElMessageBox.confirm(
    `卸载「${t.title}」后它不再出现在主题列表，前台文件移到服务器回收目录，需要时可以人工取回。`,
    '确认卸载主题',
    { type: 'warning', confirmButtonText: '卸载' }
  )
  await removeTheme(t.key)
  ElMessage.success('已卸载')
  await load()
}
</script>

<style scoped>
.theme-card { margin-bottom: 16px; }
.theme-card.is-active { border-color: var(--el-color-success); }
.theme-preview { border-radius: 6px; overflow: hidden; border: 1px solid #ebeef5; margin-bottom: 12px; }
.pv-bar { height: 26px; display: flex; align-items: center; padding: 0 10px; color: #fff; font-size: 12px; letter-spacing: .5px; }
.pv-body { padding: 12px 10px 14px; }
.pv-title { font-size: 13px; font-weight: 600; margin-bottom: 8px; }
.pv-line { height: 4px; border-radius: 2px; opacity: .18; margin-bottom: 6px; }
.pv-line.short { width: 60%; }
.pv-btns { display: flex; gap: 6px; margin-top: 10px; }
.pv-btn { font-size: 11px; color: #fff; padding: 3px 9px; border-radius: 4px; }
.pv-btn.ghost { background: transparent; border: 1px solid; }
.theme-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px; }
.theme-name { font-size: 15px; font-weight: 600; display: flex; align-items: center; gap: 6px; }
.theme-ver { font-size: 12px; color: #909399; }
.theme-desc { font-size: 12px; color: #606266; line-height: 1.6; min-height: 38px; margin-bottom: 8px; }
.theme-meta { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 12px; color: #909399; margin-bottom: 10px; }
.theme-meta code { font-size: 11px; color: #606266; background: #f5f7fa; padding: 1px 5px; border-radius: 3px; }
.dot { width: 12px; height: 12px; border-radius: 3px; display: inline-block; border: 1px solid rgba(0, 0, 0, .06); }
.theme-foot { display: flex; align-items: center; justify-content: space-between; }
.active-tip { font-size: 12px; color: var(--el-color-success); }
.theme-author { font-size: 12px; color: #c0c4cc; }
.theme-ops { display: flex; align-items: center; gap: 8px; }
.toolbar { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
.toolbar__text { font-size: 12px; color: #606266; line-height: 1.8; }
.toolbar__text b { font-size: 13px; color: #303133; display: block; margin-bottom: 2px; }
.toolbar__text code { background: #f5f7fa; padding: 1px 5px; border-radius: 3px; color: #c7254e; }
.tips { font-size: 12px; color: #606266; line-height: 1.8; }
.tips code { background: #f5f7fa; padding: 1px 5px; border-radius: 3px; color: #c7254e; }
.cz-head { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; }
.cz-head b { font-size: 14px; }
.cz-head span { font-size: 12px; color: #909399; }
.cz-color { display: flex; align-items: center; gap: 8px; }
.cz-actions { display: flex; align-items: center; gap: 10px; margin-top: 4px; }
.cz-tip { font-size: 12px; color: #909399; }
</style>
