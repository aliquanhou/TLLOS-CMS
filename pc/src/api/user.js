import request from '@/utils/request'

// 收货地址
export const getAddressList = () => request({ url: '/user/addresses', method: 'get' })
export const getAddressDetail = id => request({ url: `/user/addresses/${id}`, method: 'get' })
export const addAddress = data => request({ url: '/user/addresses', method: 'post', data })
export const updateAddress = (id, data) => request({ url: `/user/addresses/${id}`, method: 'put', data })
export const deleteAddress = id => request({ url: `/user/addresses/${id}`, method: 'delete' })
export const setDefaultAddress = id => request({ url: `/user/addresses/${id}/default`, method: 'put' })
export const getDefaultAddress = () => request({ url: '/user/addresses/default', method: 'get' })

// 我的收藏
export const getCollectList = params => request({ url: '/user/collects', method: 'get', params })
export const addCollect = data => request({ url: '/user/collects', method: 'post', data })
export const cancelCollect = data => request({ url: '/user/collects/cancel', method: 'post', data })
export const deleteCollect = id => request({ url: `/user/collects/${id}`, method: 'delete' })

// 我的优惠券
export const getCouponList = params => request({ url: '/user/coupons', method: 'get', params })
export const getAvailableCoupons = () => request({ url: '/user/coupons/available', method: 'get' })
export const receiveCoupon = data => request({ url: '/user/coupons/receive', method: 'post', data })

// 消息通知
export const getMessageList = params => request({ url: '/notices', method: 'get', params })
export const getMessageDetail = id => request({ url: `/notices/${id}`, method: 'get' })

// 会员站内通知（升级、积分到账、支付成功等，带未读数）
export const getNotifications = params => request({ url: '/user/notifications', method: 'get', params })
export const readNotification = id => request({ url: `/user/notifications/${id}/read`, method: 'put' })
export const readAllNotifications = () => request({ url: '/user/notifications/read-all', method: 'post' })

// 钱包（余额）
export const getBalance = () => request({ url: '/user/balance', method: 'get' })
// 会员中心顶部概览：图案数 / 订单数 / 余额 / 累计消费 / 未读消息，一次拿全
export const getSummary = () => request({ url: '/user/summary', method: 'get' })
export const getBalanceLogs = params => request({ url: '/user/balance/logs', method: 'get', params })
export const createRecharge = data => request({ url: '/user/recharges', method: 'post', data })
export const mockPayRecharge = id => request({ url: `/user/recharges/${id}/mock-pay`, method: 'post' })
export const getRecharges = params => request({ url: '/user/recharges', method: 'get', params })
