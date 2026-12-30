import request from '@/utils/request'

// 下载凭证台账：在线下载是本商城对外的唯一交付方式，每次下载生成一条凭证
export const getDownloadLogs = params => request({ url: '/admin/download-logs', method: 'get', params })

// 导出走同源鉴权请求（responseType=blob），不能直接 window.open——那样带不上 token
export const exportDownloadLogs = params =>
  request({ url: '/admin/download-logs/export', method: 'get', params, responseType: 'blob' })
