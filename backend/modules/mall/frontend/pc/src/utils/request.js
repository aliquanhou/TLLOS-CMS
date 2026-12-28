import axios from 'axios'

const request = axios.create({
  baseURL: import.meta.env.VITE_API_BASE || '/api/v1',
  timeout: 30000
})

request.interceptors.request.use(config => {
  const token = localStorage.getItem('tllos_pc_token')
  if (token) config.headers.Authorization = `Bearer ${token}`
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
