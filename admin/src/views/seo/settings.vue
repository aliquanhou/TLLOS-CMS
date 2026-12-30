<template>
  <el-card shadow="never">
    <template #header>
      <div class="hd">
        <span>SEO 全局默认</span>
        <el-button type="primary" :loading="saving" @click="save">保存</el-button>
      </div>
    </template>

    <el-alert
      type="info"
      :closable="false"
      show-icon
      title="这里的值是全站兜底。某个页面在「页面 SEO」里单独配过，就以那份为准。"
      description="优先级：页面配置 > 页面自身模板产出 > 这里的全局默认。全部存空则等于没有覆盖，前台按原样输出。"
      style="margin-bottom:16px"
    />

    <el-form :model="f" label-width="150px" style="max-width:820px">
      <el-divider content-position="left">站点与标题模板</el-divider>

      <el-form-item label="站点名">
        <el-input v-model="f.site_name" placeholder="TLLOS" style="width:280px" />
        <div class="tip">用于 {sitename} 占位符，也是 og:site_name 的值</div>
      </el-form-item>

      <el-form-item label="标题模板">
        <el-input v-model="f.title_template" style="width:420px" />
        <div class="tip">{{ help.title_template }}；当前效果：{{ templatePreview }}</div>
      </el-form-item>

      <el-form-item label="默认标题">
        <el-input v-model="f.default_title" />
        <div class="tip">页面自己没有标题时才用它（一般留空，让页面自己出）</div>
      </el-form-item>

      <el-form-item label="默认描述">
        <el-input v-model="f.default_desc" type="textarea" :rows="3" />
        <div class="tip">同上，页面自己有描述就不用这条</div>
      </el-form-item>

      <el-divider content-position="left">索引策略</el-divider>

      <el-form-item label="默认 robots">
        <el-select v-model="f.default_robots" style="width:280px" allow-create filterable>
          <el-option label="index, follow" value="index, follow" />
          <el-option label="index, nofollow" value="index, nofollow" />
          <el-option label="noindex, follow" value="noindex, follow" />
          <el-option label="noindex, nofollow" value="noindex, nofollow" />
        </el-select>
        <div class="tip">{{ help.default_robots }}</div>
      </el-form-item>

      <el-form-item label="输出 hreflang">
        <el-switch v-model="f.hreflang_enabled" active-value="1" inactive-value="0" />
        <div class="tip">{{ help.hreflang_enabled }}</div>
      </el-form-item>

      <el-divider content-position="left">社交分享与图片</el-divider>

      <el-form-item label="默认分享图">
        <el-input v-model="f.default_og_image" placeholder="/og-default.jpg" />
        <div class="tip">页面没有 og:image 时用它；建议 1200×630</div>
      </el-form-item>

      <el-form-item label="Twitter 账号">
        <el-input v-model="f.twitter_site" placeholder="@yourhandle" style="width:280px" />
      </el-form-item>

      <el-form-item label="图片 alt 模板">
        <el-input v-model="f.alt_template" />
        <div class="tip">{{ help.alt_template }}</div>
      </el-form-item>

      <el-divider content-position="left">字数上限（只影响提示与体检，不截断输出）</el-divider>

      <el-form-item label="标题建议上限">
        <el-input-number v-model="f.title_max" :min="20" :max="120" />
        <div class="tip">{{ help.title_max }}</div>
      </el-form-item>

      <el-form-item label="描述建议上限">
        <el-input-number v-model="f.desc_max" :min="60" :max="320" />
        <div class="tip">{{ help.desc_max }}</div>
      </el-form-item>

      <el-form-item>
        <el-button type="primary" :loading="saving" @click="save">保存</el-button>
        <el-button @click="load">重载</el-button>
      </el-form-item>
    </el-form>
  </el-card>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getSeoSettings, saveSeoSettings } from '@/api/seo'

const f = ref({})
const help = ref({})
const saving = ref(false)

const templatePreview = computed(() => {
  const site = f.value.site_name || '站点名'
  return String(f.value.title_template || '{title}')
    .replace('{title}', '示例页面标题')
    .replace('{sitename}', site)
})

const load = async () => {
  const r = await getSeoSettings()
  const v = { ...(r.data?.values || {}) }
  // 存的是字符串，input-number 需要数字
  v.title_max = Number(v.title_max || 60)
  v.desc_max = Number(v.desc_max || 160)
  f.value = v
  help.value = r.data?.help || {}
}

const save = async () => {
  saving.value = true
  try {
    await saveSeoSettings(f.value)
    ElMessage.success('已保存，前台 3~4 秒内生效')
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.hd { display: flex; align-items: center; justify-content: space-between }
.tip { color: #909399; font-size: 12px; line-height: 1.6; margin-top: 4px }
</style>
