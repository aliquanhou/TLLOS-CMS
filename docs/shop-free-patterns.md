# 花型定价与折扣（shop 侧）

日期：2026-12-30　｜　仓：`E:\TLLOS-CMS`

## 口径（这条先立住，别再搞错）
- **花型是货，要卖钱**。全库花型按工艺量定价，全部上架（`status=1`）。
- **CAD 分解是给用户免费用的**，跑在独立站，独立运行，shop 不碰、不代理、不改它的数据，只用链接/接口通信。
- 那版"免登录白拿源文件"的免费花型库**已下线**（路由已删、sitemap 已移除）。控制器与视图保留在库里，
  将来若要做"限量免费样张"，把路由挂回来并**加数量上限**，不许整库白给。

## 后台入口
`/admin` → 商品 → **定价与折扣**（`/admin/product/pricing`）

- 左边改针数档与色数加减，右边改折扣、划线价、上下限；
- **算一遍**：只试算，出价格分布和抽样，不写库；
- **落价**：按当前规则重算全库并直接改价，落库前自动把旧价备份成 CSV
  （`storage/app/price-backup-YYYYmmdd-His.csv`）；
- 页面顶部会提示"折扣生效中／未打折"，避免自己都搞不清现在卖的是哪个价。

## 定价规则（算法只有一份）
实现：`backend/modules/mall/Product/Services/PatternPricing.php`
后台接口 `PricingController` 与命令 `shop:pricing` 调的是同一个服务，不存在两套算法。

**针数档**（按花宽 `pattern_files.width`）

| 花宽 ≤ | 基准价 |
|---|---|
| 192 | 19 元 |
| 300 | 39 元 |
| 600 | 69 元 |
| 5000（超出按此档） | 99 元 |

**色数加减（元）**：≤3 色 −10 ｜ 4–5 色 0 ｜ ≥6 色 +10。
为什么用加减不用乘系数：10 元一档的"×0.9 / ×1.15"会被取整吞掉（39×1.15=44.85 又被压回 39），
色差和白算一样；改成加减，色数差马上看得见。

**折扣**：`price = 原价 × 折扣率`，可设生效时段（留空=常开）。不在时段内时按原价算。

**化整**：四舍五入到 1 元，正落在整十就退一（40→39）。

**划线价**（可选）：`原价 × 倍数`（1.5–2 常用），写进 `products.market_price`；
`products.original_price` 一律写原价，留给前台做划线展示。

## 命令（等价入口）
```
php artisan shop:pricing                   # 试算，打分布，不写库
php artisan shop:pricing --apply           # 落价（先备份旧价）
php artisan shop:pricing --only-empty      # 只补 price<=1 的
php artisan shop:pricing --apply --strike  # 顺带写划线价
php artisan shop:pricing --show            # 打印当前生效规则 JSON
```

## 规则存哪
`settings` 表，`group_name=shop_pricing`、`name=shop_pricing.rules`，值是 JSON。
读写都走 `App\Core\Setting\SettingManager`，写完即时刷缓存，前台不用重启。

## 验收
`D:\tllos-hmi-test\test6.php`：30 项全过。
覆盖价尾化整（31.2→31、39.6→40 退 39、1→兜底 19、9999→封顶 199）、四档针数、色数加减、
折扣开关与时段（时段内/已结束/未开始）、划线价、脏输入兜底（空档位回退出厂规则、系数夹 ±500、
折扣率夹 0.1–1、坏日期清空）、preview 不改库。

## 上线实况（2026-12-30）
- 后台产物：`core/public/admin`（本地 `admin/dist` 构建，`npm run build` 2m27s）。
  `/admin/product/pricing` 200、`pricing-D7fQQYph.js` 200。
- 菜单：`admin_menus` id=230，parent 139（商品），path `/product/pricing`，sort 15。
- 落价：753 件全部上架，19 元 199 件 ／ 29 元 175 ／ 39 元 229 ／ 59 元 105 ／ 69 元 35 ／ 89 元 10。
- 规则已写入 settings（`shop_pricing.rules`）。
- 备份：`/root/backups/admin-dist-*.tgz`、`product-module-*.tgz`；旧价 CSV 在租户 `storage/app/`。

## 待办
- 折扣目前是"落价那一刻算进去"，时段到期不会自动回原价——要真自动，得挂每小时一次的
  `shop:pricing --apply` 定时任务（或改成运行时算价，动到商城取数口径，风险更大，未做）。
- 英文站未设独立定价（同一价，未做汇率换算）。
- 划线价前台是否显示，取决于商城 SPA 有没有读 `original_price`，目前详情页只吐 `price`。
