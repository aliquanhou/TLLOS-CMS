# TLLOS API 鉴权矩阵（联调速查）

> 2026-12-28 实测。所有结论均来自线上真实请求，不是设计推断。

## 一、三种令牌

| 令牌 | 用于 | 拿到的方式 |
|---|---|---|
| 平台令牌 `tllos_pat_...` | 平台层全部接口 + 网关（代理租户站公开面与后台面） | `php8.2 platform/bin/api-token.php --user=tllos --name=<用途>` |
| 租户站管理员令牌 `753\|...` | 直连租户站 `/api/v1/admin/**` | `POST https://shop.tllos.com/api/v1/admin/login` |
| 租户站会员令牌 `752\|...` | 直连租户站会员域（订单/购物车/地址/资料） | `POST https://shop.tllos.com/api/v1/auth/login` |

## 二、传令牌只有一条合法通道

只认请求头 `Authorization: Bearer <token>`。

| 传法 | 结果 |
|---|---|
| `Authorization: Bearer <token>` | 正常 |
| `?token=<token>` 查询串 | 401 需登录（服务端不认） |
| `X-Api-Token: <token>` 自定义头 | 401 需登录（服务端不认） |

## 三、错误码区分（都是 401，但 code 不同）

| 情形 | HTTP | code | message |
|---|---|---|---|
| 不带令牌 | 401 | `unauthorized` | 需要登录：请带 Authorization: Bearer <token> |
| 令牌错误/已吊销 | 401 | `invalid_token` | 令牌无效 |
| 会员令牌访问后台 | 403 | — | 需要管理员账号访问 |
| 令牌无该 scope | 403 | `insufficient_scope` | 权限不足 |

## 四、免鉴权清单（设计如此，不是漏洞）

以下端点无令牌即 200，前台商城靠它们渲染，必须公开：

- 平台层：`GET /api/v1/meta`（自描述）、`GET /api/v1/openapi.json`（契约）、`/api/docs/`
- 租户站公开面：`GET /api/v1/products*`、`/categories*`、`/articles*`、`/brands*`、`/patterns/categories`、`/patterns/stats`、`/search`
- 租户站游客域：`/api/v1/guest/**`（游客下单、游客订单查询）、`/api/v1/pay/**`（支付回调，靠签名校验）

**永远不公开**（实测均 401/403）：`/api/v1/admin/**`（读与写）、`/api/v1/orders`、`/api/v1/cart`、`/api/v1/user/**`、`/api/v1/addresses`、平台 `/api/v1/tenants`、`/api/v1/tokens`。

## 五、网关（`/api/v1/gateway/shop/{path}`）的身份边界 —— 最容易踩的坑

网关**固定以租户站管理员身份**转发，调用方身份不透传。后果：

| 调用 | 结果 | 说明 |
|---|---|---|
| `GET /gateway/shop/products` | 200 正常 | 公开面，无差别 |
| `GET /gateway/shop/admin/products` | 200 正常 | 后台面，等同管理员 |
| `POST /gateway/shop/admin/products` | 200 / 422 | 写操作可用，实测 422 时未产生脏数据 |
| `GET /gateway/shop/orders` | **200 但 list 为空** | 查的是"管理员自己的订单"，不是会员的 |
| `GET /gateway/shop/user/profile` | 404 | 该路径本就不在网关白名单语义内 |

所以：**会员域（订单/购物车/地址/资料）不要走网关**，必须直连 `shop.tllos.com` + 会员令牌。走网关得到的空列表不是 bug，是身份不对。

## 六、联调自检一行

```bash
curl -H "Authorization: Bearer <平台令牌>" "https://app.tllos.com/api/v1/gateway/shop/products?limit=1"
```

返回 `{"code":200,...,"list":[...]}` 即通。返回 `{"ok":false,"error":{"code":"unauthorized"}}` 说明没带 Bearer 头（不是令牌失效）。
## 七、日志与痕迹（2026-12-28 起）

平台层每个请求都会落一行到 `platform/logs/access.log`（JSON Lines，含鉴权失败），字段：

| 字段 | 含义 |
|---|---|
| `ts` | 时间（ISO8601，带时区） |
| `ip` / `ua` | 来源 IP 与 UA |
| `method` / `path` | 方法与原样路径 |
| `token` / `uid` | 令牌 id 与用户 id（**不记令牌明文**） |
| `status` / `note` | 最终状态码与失败原因码（`invalid_token`、`unauthorized`、`insufficient_scope` …） |
| `ms` | 耗时毫秒 |

实例：

```
{"ts":"2026-12-28T11:48:24+08:00","ip":"127.0.0.1","ua":"curl/7.81.0","method":"GET","path":"/api/v1/tenants","token":13,"uid":1,"status":200,"ms":3,"note":null}
{"ts":"2026-12-28T11:48:24+08:00","ip":"127.0.0.1","ua":"curl/7.81.0","method":"GET","path":"/api/v1/tenants","token":null,"uid":null,"status":401,"ms":1,"note":"invalid_token"}
```

用途：
- 以前 401 不落任何应用层日志，只能去翻 nginx；现在查联调痕迹直接看这一个文件。
- `path` 是原样路径，脚本把 BASE 写错（如 `/api/v1/api/v1/...`）会原样留在这里，一眼可见。
- 轮转：`/etc/logrotate.d/tllos-platform`，daily / 保留 30 份 / compress。

网关日志与访问日志的分工：`logs/gateway.log` 只记经网关转发到租户站的调用，`logs/access.log` 记平台层所有请求（含网关入口本身）。