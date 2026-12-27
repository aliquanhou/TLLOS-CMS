import request from '@/utils/request'
import axios from 'axios'

const BASE = import.meta.env.VITE_API_BASE || '/api/v1'

// 会员板块（模块化接口，前缀 /api/v1/admin/members）
export function getMemberList(params) {
  return request({ url: '/admin/members', method: 'get', params })
}
export function getMemberStats() {
  return request({ url: '/admin/members/stats', method: 'get' })
}
export function getMemberTrend(params) {
  return request({ url: '/admin/members/trend', method: 'get', params })
}
export function getMemberDetail(id) {
  return request({ url: `/admin/members/${id}`, method: 'get' })
}
export function updateMember(id, data) {
  return request({ url: `/admin/members/${id}`, method: 'put', data })
}
export function changeMemberStatus(id, action) {
  return request({ url: `/admin/members/${id}/status`, method: 'post', data: { action } })
}
export function resetMemberPassword(id, password) {
  return request({ url: `/admin/members/${id}/reset-password`, method: 'post', data: { password } })
}
export function getMemberLogins(id, params) {
  return request({ url: `/admin/members/${id}/logins`, method: 'get', params })
}
// 全局登录日志 + 风控汇总（跨会员）
export function getMemberLoginLogs(params) {
  return request({ url: '/admin/members/login-logs', method: 'get', params })
}
// 给会员发站内消息（user_ids 优先；all=1 时复用列表筛选条件群发）
export function notifyMembers(data) {
  return request({ url: '/admin/members/notify', method: 'post', data })
}
// 某会员的站内通知记录（送达 / 已读）
export function getMemberNotifications(id, params) {
  return request({ url: `/admin/members/${id}/notifications`, method: 'get', params })
}

/**
 * 导出会员 CSV
 *
 * 不能用统一的 request 实例：那个拦截器按 JSON 的 { code, data } 解析，
 * 二进制流会被当成解析失败。这里走裸 axios 拿 Blob。
 */
export async function exportMembers(params) {
  const res = await axios.get(`${BASE}/admin/members/export`, {
    params,
    responseType: 'blob',
    timeout: 60000,
    headers: { Authorization: `Bearer ${localStorage.getItem('tllos_admin_token') || ''}` }
  })
  return res.data
}
