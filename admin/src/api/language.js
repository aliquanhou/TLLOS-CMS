import request from '@/utils/request'

// 多语言相关接口。
// 这里直接用 fetch 走同源 /api/v1，而不是复用 axios 实例：
// 语言页与翻译工作台都在后台「设置」下，返回体统一是 { code, message, data }，
// 自己解一层 data 更直观，也避免拦截器在不同调用链上多包一层时读不到 payload。
const api = async (url, { method = 'GET', body, query } = {}) => {
  let full = '/api/v1' + url
  if (query && Object.keys(query).length) {
    const qs = new URLSearchParams(
      Object.entries(query).filter(([, v]) => v !== undefined && v !== null && v !== '')
    ).toString()
    if (qs) full += (full.includes('?') ? '&' : '?') + qs
  }

  const token = localStorage.getItem('tllos_admin_token')
  const res = await fetch(full, {
    method,
    headers: {
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {})
    },
    body: body ? JSON.stringify(body) : undefined,
    signal: AbortSignal.timeout(20000)
  })

  const json = await res.json().catch(() => ({}))

  if (res.status === 401 || json.code === 401) {
    localStorage.removeItem('tllos_admin_token')
    throw new Error('登录已过期，请重新登录')
  }
  if (json.code !== 200 && json.code !== 0) {
    throw new Error(json.message || `请求失败（HTTP ${res.status}）`)
  }

  return json.data || {}
}

// 语言注册表
export const getLanguages = () => api('/admin/languages')
export const createLanguage = data => api('/admin/languages', { method: 'POST', body: data })
export const updateLanguage = (locale, data) => api(`/admin/languages/${locale}`, { method: 'PUT', body: data })
export const deleteLanguage = locale => api(`/admin/languages/${locale}`, { method: 'DELETE' })
export const compileLanguagePack = () => api('/admin/language-pack/compile', { method: 'POST' })

// 缺词导出：.po 文件下载（二进制，仍走 axios 的 blob 通道）
export const downloadMissing = (locale, domain = 'site') =>
  request({ url: `/admin/languages/${locale}/missing/${domain}`, method: 'get', params: { download: 1 }, responseType: 'blob' })

// 内容译文：商品/分类/文章/会员等级共用，按 (type,id,locale,field) 定位
export const getTranslationFields = () => api('/admin/translations/fields')
export const getPendingTranslations = (type, params) => api(`/admin/translations/${type}/pending`, { query: params })
export const getTranslation = (type, id) => api(`/admin/translations/${type}/${id}`)
export const saveTranslation = (type, id, data) => api(`/admin/translations/${type}/${id}`, { method: 'POST', body: data })
export const bulkSaveTranslations = data => api('/admin/translations/bulk', { method: 'POST', body: data })
