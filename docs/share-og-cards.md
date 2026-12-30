# 分享链路：OG 卡片 + 真实跳转 + 多币种标价

面向海外销售时，分享要解决三件事，缺一件效果就打折：

1. 点分享图标要真的跳出去（不是只复制）
2. 链接贴到 WhatsApp / Facebook / X 里要有这件花型的卡片
3. 英文界面上的名字、规格、价格要是英文和美元

本文件记录这三件事怎么落地、怎么回滚、哪些还没做。

---

## 一、社媒预览卡（OG card）

### 问题

商城前台是 Vue SPA，社媒抓取器不跑 JS，只读 HTML。之前 `/shop/pattern/1930` 在
WhatsApp 里展开是 `index.html` 那套全局中文 og 标签——不管分享哪件花型，都是同一张
「TLLOS 花型库」卡片，没有图、没有名字、没有价格。

### 做法

分享链接统一是短链 `/s/{code}`（`code = p + base62(id)`）。抓取器访问短链时，
`ShortLinkController` 不 302，直接吐一份带该花型 og 标签的 HTML。

| 位置 | 作用 |
|---|---|
| `app/Http/Controllers/ShortLinkController.php` | UA 命中抓取器 → 渲染卡片视图；普通浏览器仍 302 |
| `app/Services/ShareCardService.php` | 取商品、组装文案、合成 1200×630 图片并缓存 |
| `app/Http/Controllers/ShareCardController.php` | `GET /s/{code}/card` 输出合成图 |
| `resources/views/share/card.blade.php` | 卡片 HTML（og / twitter / product 价格标签 + 人看的落地页） |

### 路由

```
GET /s/{code}        → 抓取器：200 卡片 HTML；普通浏览器：302 到 /shop/pattern/{id}
?s?preview=1  → 真人也能看卡片本身（核对「发出去到底什么样」）
GET /s/{code}/card   → image/jpeg，1200×630，Cache-Control 7 天
```

> 图片路由**不能带 `.jpg` 后缀**：nginx 对 `\.jpg$` 走静态文件分支，请求不会进 PHP。
> 这也是最初 `/s/pv8/card.jpg` 一直 404 的原因。

### 抓取器 UA

`facebookexternalhit`、`facebookcatalog`、`whatsapp`、`twitterbot`、`telegrambot`、
`slackbot`、`discordbot`、`linkedinbot`、`embedly`、`pinterest`、`redditbot`、
`skypeuripreview`、`vkshare`、`line-poker`、`iframely`、`googlebot`、`bingbot`、`applebot`。

### 卡片图怎么出

- 底图优选：`-tile.jpg`（纯花型无缝单元）→ `-t.jpg` → 封面 → 内核 `og-default.jpg`
  - 封面 `gallery/p{id}.jpg` 是整张营销卡（左边写品牌价卖点，右边一小块花型），
    直接铺满画布会把文字复制九遍，所以必须优先用 `-tile`。
- 合成：420px 宽平铺铺满 1200×630，底部压一条渐变（平台叠白字时不糊）。
- 缓存：`storage/app/share-cards/p{id}-{hash}.jpg`，hash 取 `updated_at + 底图字节数`，
  商品或图一改自动换文件名，绕开平台侧图片缓存。
- 图上不放文字：服务器没有中文字体，GD 画中文出方块；标题/规格/价格交给 og 文本字段。

### 语言与币种

判定顺序：`?lang=` → `Accept-Language` → 默认英文。抓取器多数不带中文头，
所以默认落到英文，与「主要做国外销售」一致。

| lang | 标题 | 价格 |
|---|---|---|
| zh | 中文名 | `¥1`（人民币原价） |
| en | `name_en`，缺失退回中文名 | `$0.14`（按 7.2 换算，两位小数） |
| ja | 同 en（字库原因） | 同 en |

汇率在同一处定义两遍，改要一起改：

- 后端 `ShareCardService::USD_RATE`
- 前端 `vite.config.js` 的 `__USD_RATE__`（默认 '7.2'，可用 `VITE_USD_RATE` 覆盖）

---

## 二、分享按钮：真跳转

`pc/src/components/ShareSheet.vue`

| 环境 | 点图标行为 |
|---|---|
| 手机浏览器（非微信） | 有官方分享地址的渠道直达 App：WhatsApp `wa.me`、Telegram `t.me/share`、X `intent`、Facebook `sharer`、Pinterest `pin/create` |
| 微信 / 朋友圈 / QQ / QQ空间（普通浏览器） | `navigator.share` 调系统面板挑 App |
| 微信内置浏览器 | JS 调不起转发面板（需公众号 JS-SDK），文案复制 + 提示「点右上角 ··· 转发」 |
| 面板顶部 | 显示对方看到的 1200×630 预览卡缩略图，点开看大图；支持带图分享的浏览器会把图一并塞进系统面板 |
| 以上都不可用 | 复制文案兜底 |

渠道按界面语言分组：中文界面是微信/朋友圈/QQ/QQ空间，其它语言是
WhatsApp/Telegram/X/Facebook/Pinterest。

**Instagram / TikTok 没有网页分享接口**，只能通过系统分享面板进，这是平台限制，
不是待办项。

---

## 三、多币种标价

`pc/src/utils/pattern.js`

- `priceText(v)`：中文界面人民币（整数不带小数），其它语言按 `__USD_RATE__` 换算，两位小数
- `currencySymbol()`：`¥` / `$`；`money(v)` = 符号 + 数字
- 已切换：首页 hero、花型卡片、详情页（三处）、花型库统一价、关于页、我的图案页、
  分享文案（三语言）

**刻意没切换**：`checkout`、`order`、`pay`、`coupon`、钱包、下载页仍是 `¥`——这些是
真实人民币结算金额（当前只有微信/支付宝通道），改成 `$` 会让客户看到美元却按人民币扣款。
等 PayPal USD 直连单接上再统一。

---

## 四、部署与回滚

### 后端（本次）

```
app/Services/ShareCardService.php
app/Http/Controllers/ShareCardController.php
app/Http/Controllers/ShortLinkController.php   （改）
routes/web.php                                  （加 1 条路由）
resources/views/share/card.blade.php
```

部署后必须清：`bootstrap/cache/routes-*.php`、`bootstrap/cache/config.php`、
租户 `storage/framework/views/*.php`。

备份：`/root/backups/share-og-20261230-202223.tgz`（ShortLinkController + web.php 原件）。

### 前端

构建产物走版本目录 + 软链切换：

```
core/public/shop → shop-20261230-202656      （本次）
                    旧：shop-20261229-144918  （回滚目标）
```

回滚：`ln -sfn /var/www/tllos/_saas/core/public/shop-20261229-144918 /var/www/tllos/_saas/core/public/shop`

---

## 五、已知未做

1. **长链没有卡片**：`/shop/pattern/{id}` 由 nginx 直接出 SPA 的 index.html，抓取器
   仍看到通用中文 og。要覆盖得在 nginx 层把爬虫请求转给 Laravel，或前端改成短链即规范。
   当前分享面板给的链接一律是短链，主路径已覆盖。
2. **结账/订单仍是人民币显示**，见第三节说明。
3. **微信内不能直接调起转发**，需要公众号 JS-SDK（认证服务号 + JS 接口安全域名 + 后端签名）。
4. **同款商品价格 1 元**（id 1930 / 1931）是库里的测试价，卡片上会显示 `$0.14`，
   改价后卡片自动重新生成（hash 含 `updated_at`）。
