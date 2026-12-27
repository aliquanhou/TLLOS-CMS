import axios from 'axios'
import request from '@/utils/request'
export const getOrderList = params => request({ url: '/orders', method: 'get', params })
export const getOrderDetail = id => request({ url: `/orders/${id}`, method: 'get' })
export const createOrder = data => request({ url: '/orders', method: 'post', data })
export const previewOrder = data => request({ url: '/orders/preview', method: 'post', data })
export const cancelOrder = id => request({ url: `/orders/${id}/cancel`, method: 'post' })
export const confirmOrder = id => request({ url: `/orders/${id}/confirm`, method: 'post' })
export const payOrder = data => request({ url: '/payment/pay', method: 'post', data })

// 数字商品（花型 BMP）下载：二进制响应，绕开统一 JSON 拦截器
const blobClient = axios.create({
  baseURL: import.meta.env.VITE_API_BASE || '/api/v1',
  timeout: 60000
})
export const downloadPattern = (productId, orderNo) => {
  const token = localStorage.getItem('tllos_pc_token')
  return blobClient.get(`/patterns/${productId}/download`, {
    params: orderNo ? { order_no: orderNo } : {},
    headers: token ? { Authorization: `Bearer ${token}` } : {},
    responseType: 'blob'
  })
}
