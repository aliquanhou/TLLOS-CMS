# 花型定价与上架（shop 侧）

日期：2026-12-30　｜　仓：`E:\TLLOS-CMS`（提交 `83f9a8a`）

## 口径（这条先立住，别再搞错）
- **花型是货，要卖钱**。全库花型按工艺价值定价，全部上架（`status=1`）。
- **CAD 分解是给用户免费用的**，跑在独立站，独立运行，shop 不碰、不代理、不改它的数据，只用链接/接口通信。
- 此前那版"免登录白拿源文件"的免费花型库**已下线**（2026-12-30）。路由已删，`/shop/free` 与 `/shop/free/{id}/download`
  现在落回商城 SPA 的 404 视图，不再吐任何文件；sitemap 里的两条也已移除。
  控制器 `FreePatternController` 与视图 `content.free-patterns.blade.php` 保留在库里，将来若要做"限量免费样张"，
  把路由挂回来并**加数量上限**，不许整库白给。

## 定价规则
针数档（取 `pattern_files.width`）：

| 针数 | 基准价 |
|---|---|
| ≤192 | 19 元 |
| 193–300 | 39 元 |
| 301–600 | 69 元 |
| ≥601 | 99 元 |

色数系数（取 `pattern_files.colors_used`）：≤3 色 ×0.90 ｜ 4–5 色 ×1.00 ｜ ≥6 色 ×1.15
落价：化整到 x9 尾数（29 / 39 / 59 / 69 / 89 这种）。兜底 19–199 元。

## 命令
```
php artisan shop:pricing                    # 试算，打价格分布表，不写库
php artisan shop:pricing --apply            # 写库：改 price、status=1，先把旧价备份成 CSV
php artisan shop:pricing --only-empty       # 只补 price<=1 的，已有价不动
php artisan shop:pricing --apply --strike   # 同时写划线价 market_price（1.5 倍并化整到 x9）
```
改规则就改 `ShopPricingCommand::TIERS` 与色数系数，然后重跑 `--apply`；可反复执行、幂等。

## 上线实况（2026-12-30 15:39）
- 703 件虚拟商品全部定价并上架：19 元 184 件 ／ 39 元 369 ／ 59 元 105 ／ 69 元 35 ／ 89 元 10，标价合计 27,387 元。
- 旧价备份：`/var/www/tllos/_saas/tenants/shop/storage/app/price-backup-20261230-153950.csv`（旧价全是 1.00）。
- 前台抽查：`/shop/pattern/1630` → `"price":"19.00"`；`/shop/pattern/1550` → 39.00，与档位一致。
- 泄露核对：`download_logs` 里 `source=free` 只有 2 行，IP 都是 1.117.221.61（自家服务器，测试所致），
  **没有外部用户拿走源文件**。

## 待办
- 后台批量改价页面（现在只有命令）；单件改价可走商品编辑。
- 是否给英文站设美元价（当前同一价，未做汇率换算）。
