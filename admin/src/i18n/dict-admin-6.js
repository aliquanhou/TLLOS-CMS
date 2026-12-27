// 后台词条 · 第六批（说明性长句、装修页）
export default {
  '装修': 'Builder',
  '业务包是可整体摘除的功能集合。停用后相关模块的接口全部卸载，平台的内容、页面、导航、会员不受影响。':
    'A bundle is a self-contained feature set. Disabling it unloads all related module APIs; platform content, pages, navigation and members are unaffected.',
  '市场清单是空的，或还没配置清单地址。': 'The marketplace manifest is empty, or its URL is not configured yet.',
  '这里只做比对，不会自动覆盖核心代码。真升级走服务器上的 php artisan tllos:update， 升级前先 tllos:backup。':
    'This only compares versions — it never overwrites core code. Real upgrades run php artisan tllos:update on the server; run tllos:backup first.',
  '一个 zip = 若干模块 + 迁移 + 静态产物': 'one zip = modules + migrations + static assets',
  '还没有装业务包。上传一个 zip，站点就多一套功能；卸掉回到纯内容站。':
    'No bundle installed yet. Upload a zip to add a full feature set; remove it to return to a plain content site.',
  '预检会读出 module.json、检查依赖、扫描危险函数（exec/eval/system/反引号等直接拒装）、逐文件做 PHP 语法自检。 任何一项不过，服务器上的代码一行都不会变。':
    'Precheck reads module.json, verifies dependencies, scans for dangerous functions (exec / eval / system / backticks are rejected outright) and lints every PHP file. If any check fails, not a single line on the server changes.',
  '管理商城所有页面的装修配置，支持草稿/发布/版本管理':
    'Manage builder configuration for every mall page, with draft, publish and version control.',
  '这里是整站后台：内容、媒体、外观、用户、权限，以及作为模块挂载的商城。下方「站点概览」是整站口径，商城经营数据单独分区展示。':
    'This is the site-wide admin: content, media, appearance, users, permissions, plus the mall mounted as a module. The overview below is site-wide; mall figures are shown in their own section.',
  '整站内容与资源口径，不含商城交易数据': 'Site-wide content and assets, excluding mall transactions',
  'PC响应式 / 小程序 / Flutter APK': 'Responsive PC / Mini Program / Flutter APK',
  '商品 · 订单 · 购物车 · 支付 · 退款 · 售后 · 库存 · 营销 · 分销 · 商户 · 店铺 · 财务':
    'Products · Orders · Cart · Payment · Refunds · After-sales · Inventory · Marketing · Distribution · Merchants · Stores · Finance',
  '内容 · 首页 · 会员 · 权限 · 系统 · 装修 · 渠道 · 工具（基础功能，不可整体停用）':
    'Content · Homepage · Members · Permissions · System · Builder · Channels · Tools (core features, cannot be disabled as a whole)',
}
