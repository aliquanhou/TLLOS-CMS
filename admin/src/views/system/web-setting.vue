<template>
  <el-card shadow="never">
    <template #header><span>网站设置</span></template>
    <el-tabs v-model="activeTab">
      <el-tab-pane label="基本信息" name="website">
        <el-form :model="websiteForm" label-width="120px" style="max-width:700px">
          <el-form-item label="网站名称"><el-input v-model="websiteForm.website_name" /></el-form-item>
          <el-form-item label="网站LOGO"><el-input v-model="websiteForm.website_logo" /></el-form-item>
          <el-form-item label="备案号"><el-input v-model="websiteForm.website_icp" /></el-form-item>
          <el-form-item label="版权信息"><el-input v-model="websiteForm.copyright" /></el-form-item>
          <el-form-item><el-button type="primary" @click="handleSave('website')">保存</el-button></el-form-item>
        </el-form>
      </el-tab-pane>
      <el-tab-pane label="语言" name="i18n">
        <el-form :model="i18nForm" label-width="120px" style="max-width:700px">
          <el-form-item label="站点默认语言">
            <el-select v-model="i18nForm.default_locale" style="width:240px">
              <el-option
                v-for="l in i18nForm.supported"
                :key="l.locale"
                :label="l.native"
                :value="l.locale"
                :disabled="!l.enabled"
              />
            </el-select>
            <div style="color:#909399;font-size:12px;line-height:1.6;margin-top:4px">
              访客直接打开域名时看到的语言；其它语言带前缀访问，如 /en/
            </div>
          </el-form-item>
          <el-form-item label="启用语言">
            <el-checkbox-group v-model="i18nForm.enabled_locales">
              <el-checkbox v-for="l in i18nForm.supported" :key="l.locale" :value="l.locale">
                {{ l.native }}
              </el-checkbox>
            </el-checkbox-group>
            <div style="color:#909399;font-size:12px;line-height:1.6;margin-top:4px">
              简体中文为兜底语言，始终启用；未启用的语言访问会直接 404，不会被搜索引擎收录
            </div>
          </el-form-item>
          <el-form-item><el-button type="primary" @click="handleSaveI18n">保存</el-button></el-form-item>
        </el-form>
      </el-tab-pane>
      <el-tab-pane label="协议政策" name="agreement">
        <el-form :model="agreementForm" label-width="120px" style="max-width:700px">
          <el-form-item label="用户协议"><el-input v-model="agreementForm.user_agreement" type="textarea" :rows="6" /></el-form-item>
          <el-form-item label="隐私政策"><el-input v-model="agreementForm.privacy_policy" type="textarea" :rows="6" /></el-form-item>
          <el-form-item><el-button type="primary" @click="handleSave('agreement')">保存</el-button></el-form-item>
        </el-form>
      </el-tab-pane>
    </el-tabs>
  </el-card>
</template>
<script setup>
import { ref, onMounted } from 'vue'
import { ElMessage } from 'element-plus'
import { getWebSetting, saveWebSetting, getI18nSetting, saveI18nSetting } from '@/api/systemExtra'
const activeTab = ref('website')
const websiteForm = ref({}); const agreementForm = ref({})
const i18nForm = ref({ default_locale: '', enabled_locales: [], supported: [] })
const fetchConfig = async () => { const w = await getWebSetting('website'); websiteForm.value = w.data||{}; const a = await getWebSetting('agreement'); agreementForm.value = a.data||{} }
const handleSave = async type => { const form = type==='website'?websiteForm.value:agreementForm.value; await saveWebSetting(type,form); ElMessage.success('保存成功') }
const fetchI18n = async () => {
  const r = await getI18nSetting()
  const d = r.data || {}
  i18nForm.value = {
    default_locale: d.default_locale || '',
    enabled_locales: Array.isArray(d.enabled_locales) ? [...d.enabled_locales] : [],
    supported: Array.isArray(d.supported) ? d.supported : []
  }
}
const handleSaveI18n = async () => {
  const { default_locale, enabled_locales } = i18nForm.value
  if (!enabled_locales.length) { ElMessage.warning('至少要启用一种语言'); return }
  const r = await saveI18nSetting({ default_locale, enabled_locales })
  const d = r.data || {}
  i18nForm.value = {
    default_locale: d.default_locale || default_locale,
    enabled_locales: Array.isArray(d.enabled_locales) ? [...d.enabled_locales] : enabled_locales,
    supported: Array.isArray(d.supported) ? d.supported : i18nForm.value.supported
  }
  ElMessage.success('保存成功')
}
onMounted(() => { fetchConfig(); fetchI18n() })
</script>
