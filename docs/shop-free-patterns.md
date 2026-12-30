# 免费花型库（shop 侧）

线上： https://shop.tllos.com/shop/free ｜ https://shop.tllos.com/en/shop/free

## 定位（别越界）
花型**分解成上机工艺**是核心技术，跑在独立 CAD 站，独立运行，shop 不碰、不代理、不改它的数据。
shop 只负责它自己那一层：把已经能上机的 8bit 索引 BMP **源文件**白给同行，免注册、免下单。

两边的关系是"链接/接口"，不是"合并"：shop 页面上写清"要分解请去独立 CAD 站"，把人往那边送。

## 行为
- `GET /shop/free`、`GET /en/shop/free`：服务端直出的成品页，不套商城主题、不走 SPA 壳
  （路由必须注册在 `/shop/{any}` 之前，否则会被 SPA 吃掉）
- 列表口径：`status=1` + 未删除 + `is_virtual=1` + `download_file` 非空 + `pattern_files.cad_ready=1`
- 筛选：`q` 品名（中英都搜）、`size`=s/m/l/xl、`colors`≤N、`page`，每页 24
- `GET /shop/free/{id}/download`：免登录下载原件
  - 三道校验：商品在架且为虚拟商品且有文件；文件 `realpath` 必须落在 `storage/app/private/patterns` 之内（挡 `../`）；文件真实存在。任一不满足一律 404，不解释原因
  - 记账：`download_logs` 写 `source=free`、`user_id=0`、`account=guest`，记 IP/UA/字节数；记账失败只写 warning，不挡交付
  - 文件名：`{品名}-{针数}x{行数}.bmp`。中文走 RFC 5987 `filename*`，老客户端回落到 `pattern-{id}-{w}x{h}.bmp`
  - 限流 `throttle:30,1`
- 发现：`/shop/free`、`/en/shop/free` 已进 sitemap（daily, 0.8）；页面带 hreflang、OG、JSON-LD ItemList（`numberOfItems` = 当前总件数）

## 开关
`config/shop.php` → `free_patterns` ← `SHOP_FREE_PATTERNS`（默认 `true`）。
置 `false` 后页面与下载一起 404，不用改代码、不用回滚。

## 验收
`D:\tllos-hmi-test\test5.php`（39 项）：页面与双语、筛选与分页、免登录下载与文件名、`source=free` 记账、
下架/实体商品/路径越界/不存在 id 四类 404、开关关掉即 404、sitemap 收录。
回归：`test.php` 44/44、`test4.php` 44/44（确认 `routes/site.php` 的改动没吃掉商城路由）。

## 线上实测（2026-12-30）
653 件全部可下；`/shop/free/1630/download` 返回 26678 字节、
`PC bitmap, Windows 3.x format, 160 x 160 x 8`，文件名 `万里城垣-160x160.bmp`；
`size=s` 179 件、`size=xl` 10 件、`q=豹` 2 件；部署后无新错误日志。
备份：`/root/backups/core-shop-free-*.tgz`。
