/**
 * 业务包自带的后台页面
 *
 * 商城这类可整包装卸的业务，后台页面跟着包走，不进主仓：
 *   admin/module-src/mall/views/**    页面组件（git 忽略，真源在购物包仓库）
 *   admin/module-src/mall/routes.json 路由清单（path / name / title / file）
 *
 * 放在 admin 工程内而不是 backend/modules 里，是为了让页面能正常解析
 * element-plus 等依赖（Node 从页面所在目录向上找 node_modules）。
 *
 * 所以：
 *   · 装了包 —— 页面被收进按需加载的分包（首屏不加载）；
 *   · 没装包 —— glob 扫不到目录，mallRoutes 就是空数组，路由表里没有任何商城入口，
 *               主应用里也一行商城页面代码都不会被打进去。
 *
 * 页面里的 `@/api/...`、`@/components/...` 仍然走主应用的别名，因为构建时是在同一个
 * Vite 工程里解析的——包只提供页面，公共能力复用主应用。
 */

const viewLoaders = import.meta.glob('../../module-src/mall/views/**/*.vue')

const routeDefs = import.meta.glob('../../module-src/mall/routes.json', {
  eager: true,
  import: 'default',
})

const defs = Object.values(routeDefs)[0] || []

const loaderOf = file => {
  const suffix = '/views/' + file
  const key = Object.keys(viewLoaders).find(k => k.endsWith(suffix))
  return key ? viewLoaders[key] : null
}

const routes = defs
  .map(d => {
    const component = loaderOf(d.file)
    if (!component) {
      // 清单里写了页面但文件不在，跳过而不是整页崩掉
      if (import.meta.env.DEV) {
        console.warn('[tllos] 模块页面缺失：', d.file)
      }
      return null
    }
    return {
      path: d.path,
      name: d.name,
      component,
      meta: { title: d.title, bundle: d.bundle || 'mall' },
    }
  })
  .filter(Boolean)

export default routes
