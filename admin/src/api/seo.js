import request from '@/utils/request'

// ---------- 全局默认 ----------
export function getSeoSettings() {
  return request({ url: '/admin/seo/settings', method: 'get' })
}

export function saveSeoSettings(data) {
  return request({ url: '/admin/seo/settings', method: 'post', data })
}

// ---------- 页面级配置 ----------
export function getSeoPages(params) {
  return request({ url: '/admin/seo/pages', method: 'get', params })
}

export function saveSeoPage(data) {
  return request({ url: '/admin/seo/pages', method: 'post', data })
}

export function deleteSeoPage(id) {
  return request({ url: `/admin/seo/pages/${id}`, method: 'delete' })
}

// 预览：后台看到的最终 head 值与线上同一套合并逻辑
export function resolveSeo(params) {
  return request({ url: '/admin/seo/resolve', method: 'get', params })
}

// 批量导入 CSV（path,title,description,robots,canonical）
export function importSeoPages(csv) {
  return request({ url: '/admin/seo/import', method: 'post', data: { csv } })
}

// 全站体检
export function getSeoAudit() {
  return request({ url: '/admin/seo/audit', method: 'get' })
}

// ---------- 301 / 302 ----------
export function getSeoRedirects(params) {
  return request({ url: '/admin/seo/redirects', method: 'get', params })
}

export function saveSeoRedirect(data) {
  return request({ url: '/admin/seo/redirects', method: 'post', data })
}

export function deleteSeoRedirect(id) {
  return request({ url: `/admin/seo/redirects/${id}`, method: 'delete' })
}
