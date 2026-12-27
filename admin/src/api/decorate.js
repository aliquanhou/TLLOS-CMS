import request from '@/utils/request'
export const getPageList = () => request({ url: '/admin/decorate/pages', method: 'get' })
export const savePage = (id, data) => request({ url: `/admin/decorate/pages/${id}`, method: 'put', data })
export const getTabbarList = () => request({ url: '/admin/decorate/tabbars', method: 'get' })
export const createTabbar = data => request({ url: '/admin/decorate/tabbars', method: 'post', data })
export const updateTabbar = (id, data) => request({ url: `/admin/decorate/tabbars/${id}`, method: 'put', data })
export const deleteTabbar = id => request({ url: `/admin/decorate/tabbars/${id}`, method: 'delete' })
export const getCategoryAdList = () => request({ url: '/admin/decorate/category-ads', method: 'get' })

// 主题（外观 → 主题）：列皮肤、看配色、一键切换、上传安装、卸载
export const getThemes = () => request({ url: '/admin/theme', method: 'get' })
export const setActiveTheme = key => request({ url: '/admin/theme/active', method: 'put', data: { key } })
export const rollbackTheme = () => request({ url: '/admin/theme/rollback', method: 'post' })
export const installTheme = file => {
  const fd = new FormData()
  fd.append('file', file)
  return request({ url: '/admin/theme/install', method: 'post', data: fd, timeout: 120000 })
}
export const removeTheme = key => request({ url: `/admin/theme/${key}`, method: 'delete' })

// 站点定制（T-06）：颜色、品牌、页脚、版式，存 settings，换主题不丢
export const getThemeOptions = () => request({ url: '/admin/theme/options', method: 'get' })
export const saveThemeOptions = data => request({ url: '/admin/theme/options', method: 'put', data })

// 站点菜单（S-01）：导航/菜单项，指向内容、词条、作者、日期、归档、搜索、商城或自定义链接
export const getNavOptions = () => request({ url: '/admin/nav-options', method: 'get' })
export const getNavMenus = () => request({ url: '/admin/nav-menus', method: 'get' })
export const createNavMenu = data => request({ url: '/admin/nav-menus', method: 'post', data })
export const deleteNavMenu = id => request({ url: `/admin/nav-menus/${id}`, method: 'delete' })
export const getNavItems = menuId => request({ url: '/admin/nav-items', method: 'get', params: { menu_id: menuId } })
export const createNavItem = data => request({ url: '/admin/nav-items', method: 'post', data })
export const updateNavItem = (id, data) => request({ url: `/admin/nav-items/${id}`, method: 'put', data })
export const deleteNavItem = id => request({ url: `/admin/nav-items/${id}`, method: 'delete' })
