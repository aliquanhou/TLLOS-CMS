import request from '@/utils/request'
import axios from 'axios'

const BASE = import.meta.env.VITE_API_BASE || '/api/v1'

// 收银台板块（模块化接口，前缀 /api/v1/admin/cashier）
export function getCashierOverview() {
  return request({ url: '/admin/cashier/overview', method: 'get' })
}
export function getCashierPayments(params) {
  return request({ url: '/admin/cashier/payments', method: 'get', params })
}
export function getCashierDaily(params) {
  return request({ url: '/admin/cashier/daily', method: 'get', params })
}
export function getCashierByChannel(params) {
  return request({ url: '/admin/cashier/by-channel', method: 'get', params })
}
export function getCashierChannels() {
  return request({ url: '/admin/cashier/channels', method: 'get' })
}
export function updateCashierChannel(code, data) {
  return request({ url: `/admin/cashier/channels/${code}`, method: 'put', data })
}

/**
 * 导出支付流水 CSV
 *
 * 走裸 axios 拿 Blob：统一 request 实例的拦截器按 { code, data } 解析，
 * 二进制流会被判成失败。
 */
export async function exportCashierPayments(params) {
  const res = await axios.get(`${BASE}/admin/cashier/payments/export`, {
    params,
    responseType: 'blob',
    timeout: 60000,
    headers: { Authorization: `Bearer ${localStorage.getItem('tllos_admin_token') || ''}` }
  })
  return res.data
}
