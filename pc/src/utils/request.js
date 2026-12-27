import axios from 'axios'
import i18n from '@/locales'

const request = axios.create({
  baseURL: import.meta.env.VITE_API_BASE || '/api/v1',
  timeout: 30000
})

request.interceptors.request.use(config => {
  const token = localStorage.getItem('tllos_pc_token')
  if (token) config.headers.Authorization = `Bearer ${token}`
  // 语言随请求走：后端据此返回对应语言的商品名/分类名
  // 双通道传参（query + header），避免前置代理丢头导致译文不生效
  // 判定依据是「当前界面语言」，不是 URL 前缀 —— 站点默认语言不是中文时，无前缀访问也要带语言
  const cur = String(i18n.global.locale.value || 'zh')
  config.headers['Accept-Language'] = cur === 'zh' ? 'zh-CN' : cur
  if (cur !== 'zh') config.params = { ...(config.params || {}), locale: cur }
  return config
})

// 401 不再强制跳登录：免注册用户凭手机号+订单号也能支付/下载，
// 强制跳转会把这条转化链直接打断。由各页面自行决定是否引导登录。
request.interceptors.response.use(
  response => {
    const res = response.data
    if (res.code !== 200 && res.code !== 0) {
      const err = new Error(res.message || 'Error')
      err.code = res.code
      err.isAuth = res.code === 401
      return Promise.reject(err)
    }
    return res
  },
  error => {
    if (error.response?.status === 401) error.isAuth = true
    return Promise.reject(error)
  }
)

export default request
