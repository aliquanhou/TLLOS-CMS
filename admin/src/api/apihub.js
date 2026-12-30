import request from '@/utils/request'

// API 总成（模块化接口，前缀 /api/v1/admin/apihub）
export function syncApiLedger() {
  return request({ url: '/admin/apihub/sync', method: 'post' })
}
export function getApiLedger(params) {
  return request({ url: '/admin/apihub', method: 'get', params })
}
export function getApiStats() {
  return request({ url: '/admin/apihub/stats', method: 'get' })
}
export function getApiModules() {
  return request({ url: '/admin/apihub/modules', method: 'get' })
}
export function testApi(data) {
  return request({ url: '/admin/apihub/test', method: 'post', data })
}
export function batchTestApi(data) {
  return request({ url: '/admin/apihub/batch', method: 'post', data })
}
export function updateApiLedger(id, data) {
  return request({ url: `/admin/apihub/${id}`, method: 'put', data })
}
export function getApiRuns(params) {
  return request({ url: '/admin/apihub/runs', method: 'get', params })
}
