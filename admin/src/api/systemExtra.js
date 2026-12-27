import request from '@/utils/request'
export const getDeliveryTypeList = () => request({ url: '/admin/delivery-type', method: 'get' })
export const createDeliveryType = data => request({ url: '/admin/delivery-type', method: 'post', data })
export const updateDeliveryType = (id, data) => request({ url: `/admin/delivery-type/${id}`, method: 'put', data })
export const deleteDeliveryType = id => request({ url: `/admin/delivery-type/${id}`, method: 'delete' })
export const getOrderSetting = () => request({ url: '/admin/order-setting', method: 'get' })
export const saveOrderSetting = data => request({ url: '/admin/order-setting', method: 'post', data })
export const getPtOpenList = params => request({ url: '/admin/pt-open', method: 'get', params })
export const getShopMenuList = () => request({ url: '/admin/shop-menu', method: 'get' })
export const createShopMenu = data => request({ url: '/admin/shop-menu', method: 'post', data })
export const updateShopMenu = (id, data) => request({ url: `/admin/shop-menu/${id}`, method: 'put', data })
export const deleteShopMenu = id => request({ url: `/admin/shop-menu/${id}`, method: 'delete' })
export const getNoticeSettingList = () => request({ url: '/admin/notice-setting', method: 'get' })
export const updateNoticeSetting = (id, data) => request({ url: `/admin/notice-setting/${id}`, method: 'put', data })
export const getSmsConfig = () => request({ url: '/admin/sms-config', method: 'get' })
export const saveSmsConfig = data => request({ url: '/admin/sms-config', method: 'post', data })
export const getSmsStatus = () => request({ url: '/admin/sms-config/status', method: 'get' })
export const testSms = data => request({ url: '/admin/sms-config/test', method: 'post', data })
export const getSmsLogs = params => request({ url: '/admin/sms-config/logs', method: 'get', params })
export const getStorageConfig = () => request({ url: '/admin/storage', method: 'get' })
export const saveStorageConfig = data => request({ url: '/admin/storage', method: 'post', data })
export const clearCache = () => request({ url: '/admin/cache/clear', method: 'post' })
export const getTransactionSetting = () => request({ url: '/admin/transaction-setting', method: 'get' })
export const saveTransactionSetting = data => request({ url: '/admin/transaction-setting', method: 'post', data })
export const getUserSetting = () => request({ url: '/admin/user-setting', method: 'get' })
export const saveUserSetting = data => request({ url: '/admin/user-setting', method: 'post', data })
export const getWebSetting = type => request({ url: `/admin/web-setting/${type}`, method: 'get' })
export const saveWebSetting = (type, data) => request({ url: `/admin/web-setting/${type}`, method: 'post', data })
// 站点语言（默认语言 / 启用语言）
export const getI18nSetting = () => request({ url: '/admin/i18n-setting', method: 'get' })
export const saveI18nSetting = data => request({ url: '/admin/i18n-setting', method: 'post', data })

// 业务包（bundle）：商城等可整体启停的模块集合
export const getModuleBundles = () => request({ url: '/admin/modules/bundles', method: 'get' })
export const toggleModuleBundle = (name, enabled) => request({ url: `/admin/modules/bundles/${name}/toggle`, method: 'put', data: { enabled } })
export const getModules = () => request({ url: '/admin/modules', method: 'get' })
export const toggleModule = (key, enabled) => request({ url: `/admin/modules/${key}/toggle`, method: 'put', data: { enabled } })

// 模块在线安装（E-03）：先预检，通过再落地
export const preflightModule = file => {
  const fd = new FormData(); fd.append('file', file)
  return request({ url: '/admin/modules/preflight', method: 'post', data: fd, headers: { 'Content-Type': 'multipart/form-data' } })
}
export const uploadModule = file => {
  const fd = new FormData(); fd.append('file', file)
  return request({ url: '/admin/modules/upload', method: 'post', data: fd, headers: { 'Content-Type': 'multipart/form-data' } })
}
export const uninstallModule = key => request({ url: `/admin/modules/${key}`, method: 'delete' })
export const getModuleInstalls = () => request({ url: '/admin/modules/installs', method: 'get' })

// 业务包整包装卸：一个 zip = 若干模块 + 迁移 + 静态产物（商城就是这么装的）
export const getModulePackages = () => request({ url: '/admin/modules/packages', method: 'get' })
export const preflightModulePackage = file => {
  const fd = new FormData(); fd.append('file', file)
  return request({ url: '/admin/modules/packages/preflight', method: 'post', data: fd, headers: { 'Content-Type': 'multipart/form-data' }, timeout: 120000 })
}
export const uploadModulePackage = file => {
  const fd = new FormData(); fd.append('file', file)
  return request({ url: '/admin/modules/packages/upload', method: 'post', data: fd, headers: { 'Content-Type': 'multipart/form-data' }, timeout: 300000 })
}
export const uninstallModulePackage = key => request({ url: `/admin/modules/packages/${key}`, method: 'delete', timeout: 120000 })

// 模块市场（E-04）：拉清单、按 key 从市场装包
export const getModuleMarket = () => request({ url: '/admin/modules/market', method: 'get', timeout: 30000 })
export const installMarketModule = key => request({ url: '/admin/modules/market/install', method: 'post', data: { key }, timeout: 120000 })

// 更新检查（E-05）：只比对版本，不装
export const checkSystemUpdate = () => request({ url: '/admin/system/update/check', method: 'get', timeout: 30000 })

// 媒体库
export const getMediaList = params => request({ url: '/admin/media', method: 'get', params })
export const getMediaStats = () => request({ url: '/admin/media/stats', method: 'get' })
export const deleteMedia = (id, force = false) => request({ url: `/admin/media/${id}`, method: 'delete', params: force ? { force: 1 } : {} })
