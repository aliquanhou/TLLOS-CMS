import request from '@/utils/request'
export const login = data => request({ url: '/auth/login', method: 'post', data })
// 免注册商城的正牌登录：手机号 + 任意一笔自己的订单号
export const loginByOrder = data => request({ url: '/auth/login-by-order', method: 'post', data })
export const register = data => request({ url: '/auth/register', method: 'post', data })
export const sendSmsCode = data => request({ url: '/auth/sms-code', method: 'post', data })
// 短信通道是否已开通（未开通时前台不显示验证码方式或置灰）
export const getSmsStatus = () => request({ url: '/auth/sms-status', method: 'get' })
// 忘记密码（短信验证码）：先取码，再凭码改密
export const resetPasswordBySms = data => request({ url: '/auth/reset-password-by-sms', method: 'post', data })
export const getProfile = () => request({ url: '/auth/profile', method: 'get' })
export const updateProfile = data => request({ url: '/auth/profile', method: 'put', data })
export const logout = () => request({ url: '/auth/logout', method: 'post' })
export const changePassword = data => request({ url: '/auth/change-password', method: 'post', data })
// 邮箱注册的会员绑定手机号，凭该手机号名下的一笔订单号自证
export const bindMobile = data => request({ url: '/auth/bind-mobile', method: 'post', data })
// 登录态绑定邮箱（以后可用邮箱登录、找回密码）
export const bindEmail = data => request({ url: '/auth/bind-email', method: 'post', data })
// 忘记密码自助重置：账号 + 本人任一订单号 + 新密码
export const resetPasswordByOrder = data => request({ url: '/auth/reset-password-by-order', method: 'post', data })
// 忘记密码（邮箱验证码）：先取码，再凭码改密
export const sendEmailCode = data => request({ url: '/auth/email-code', method: 'post', data })
export const resetPasswordByEmail = data => request({ url: '/auth/reset-password-by-email', method: 'post', data })
// 会员等级与升级进度（当前等级、下一级、还差多少积分）
export const getLevelProgress = () => request({ url: '/user/level-progress', method: 'get' })
