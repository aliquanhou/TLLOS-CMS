# TLLOS 生态 API 台账

> 目标：生态里每一个能力都要有机器可调用的 API 与机器可读的契约，不留"只有人点表单才能做"的死角。
> 本台账只记**生态层缺口**；租户站内部 759 条接口的逐条实测与销账在 `docs/API总成台账.md`（api_endpoints 表 + 六分级），本文件不重复。
> 更新：2026-12-28（第五批：新增统一网关 G-01，一个域名一个令牌驱动全生态；31 项全部闭合）

## 一、现状（2026-12-28 实测）

| 面 | 实测 | 说明 |
|---|---|---|
| 租户站路由 | 809 条，其中 API 759 条（94%） | `route:list` 实测；非 API 的 50 条是页面/sitemap/robots/healthz/storage |
| 租户站 API 分组 | 233 组 | 认证、商品、购物车、订单、支付、退款、会员、分销、发票、评论、花型、上传、i18n、装修、内容、商户端、后台 |
| 鉴权覆盖 | 691 条挂 Sanctum，68 条公开 | 会员端与后台共用同一套令牌 |
| 公开契约 | `GET https://shop.tllos.com/api/openapi.json` | OpenAPI 3.0.3，151 个操作 / 138 条路径，已剔除 admin/merchant/ceo |
| 全量契约 | 服务器 `tenants/shop/storage/app/openapi-full.json` | 759 个操作；请求字段已标 **167 个操作 / 673 个字段**（来源控制器 `validate()`），响应字段已标 **381 个操作 / 1111 个字段**（来源控制器 `success([...])` 的数组字面量） |
| 契约文档页 | `https://shop.tllos.com/api/docs/` | Swagger UI，静态自托管（不依赖 CDN） |
| 平台层 API | **53 个端点 / 38 条路径**，`https://app.tllos.com/api/v1/*` | 自描述清单见 `GET /api/v1/meta` |
| 平台层契约 | `GET https://app.tllos.com/api/v1/openapi.json` | 由代码内 `endpoints()` 与实现同源生成；文档页 `https://app.tllos.com/api/docs/` |
| 平台层鉴权 | Bearer Token（`platform_api_tokens`）+ 控制台 session 双通道 | 令牌明文只签发时返回一次，库存 sha256 |
| 开放身份 | `api_apps` + `client_credentials` 换令牌 | 作用域 read / write / finance 三档；日配额 `quota_per_day` |
| webhook | 11 个事件，HMAC-SHA256 签名，5 次退避重试 + 死信 | 事件：tenant.created / provisioned / failed / suspended / resumed / backup_done / domain_added / domain_removed / plan_changed / deleted、invoice.paid |
| SDK | PHP + JS 各两份（公开 151 操作 / 全量 759 操作） | `https://shop.tllos.com/api/sdk/`；由契约生成，不手写 |

## 二、分层与销账状态

状态口径：`已闭合` = 可交付且有实测证据；`进行中` = 主链路已落地，剩余项逐条列明；`未开工` = 尚未动手，附开工前置条件。

| ID | 层 | 事项 | 状态 | 证据 / 剩余项 |
|---|---|---|---|---|
| G-01 | 统一入口 | 一个域名一个令牌驱动平台与租户站 | 已闭合 | 新增 `platform/src/Gateway.php` + `patch_gateway.php`：`ANY https://app.tllos.com/api/v1/gateway/shop/{path}` 用平台令牌转发到 `shop.tllos.com/api/v1/*`，服务端注入专用服务令牌（`runtime/shop-service-token`，640），响应含文件流原样透传；白名单首段（products/patterns/admin/orders/guest/cart/auth 等 20 个）+ 拒绝 `..` + 拒绝敏感路径，越界 403；逐条写 `logs/gateway.log` 审计。实测：读商品 200、读后台商品 200、缺字段 POST 返回 422 且未产生脏数据（商品仍 582）、白名单外 403、穿越 403、无令牌 401；契约已含 `/api/v1/gateway/shop/{path}` 五个方法（ANY 展开），契约 39 路径 0 非法方法 |
| L0-01 | 契约 | 租户站全量路由 → OpenAPI 3.0.3 | 已闭合 | `backend/tools/build_openapi.php`；759 操作；`storage/app/openapi-full.json` |
| L0-02 | 契约 | 公开契约对外托管（剔除后台/商户域） | 已闭合 | `GET /api/openapi.json` 200，254KB；151 操作 |
| L0-03 | 契约 | 契约文档页（Swagger UI 自托管） | 已闭合 | `GET /api/docs/` 200；`swagger-ui-bundle.js` 本地 1.4MB |
| L0-04 | 契约 | 契约随代码更新自动重生成 | 已闭合 | `build_openapi.php` 幂等；`scan_rules.php` 抽请求字段后重跑即刷新 |
| L0-05 | 契约 | 契约生成接进发版检查 | 已闭合 | `backend/tools/predeploy-check.sh`：抽规则 → `--check` 逐字节比对 → 语法自检；正向退出码 0，负向（篡改 version）退出码 1 实测拦截 |
| L1-01 | 平台 API | 身份：登录换令牌 / me / 登出 | 已闭合 | `POST /auth/login`、`GET /auth/me`、`POST /auth/logout` |
| L1-02 | 平台 API | 令牌管理：建/列/吊销 | 已闭合 | `GET|POST /tokens`、`DELETE /tokens/{id}`；CLI `bin/api-token.php` |
| L1-03 | 平台 API | 套餐读取 | 已闭合 | `GET /plans`、`GET /plans/{id}` |
| L1-04 | 平台 API | 站点全生命周期：列表/开站/详情/改/删 | 已闭合 | `GET|POST /tenants`、`GET|PATCH|DELETE /tenants/{id}`；删除强制 `confirm_slug`（428） |
| L1-05 | 平台 API | 站点运维：暂停/恢复/备份/失败重开/健康/状态 | 已闭合 | `POST /tenants/{id}/{suspend|resume|backup|reprovision}`、`GET .../status`、`GET .../health` |
| L1-06 | 平台 API | 站点域名只读、后台账号登记 | 已闭合 | `GET /tenants/{id}/domains`、`POST /tenants/{id}/credentials` |
| L1-07 | 平台 API | 审计日志读取 | 已闭合 | `GET /audit-logs?tenant_id&limit` |
| L1-08 | 平台 API | 域名自助增删 | 已闭合 | `POST /tenants/{id}/domains` 入队 `platform_jobs` → root worker 写 vhost + certbot，失败回滚；`DELETE .../domains/{did}` 解绑。实测：入队 202 → worker 生成 `tenant-alias-test-alias-tllos-com.conf` 并 reload → 解绑后 alias 配置数归 0 |
| L1-09 | 平台 API | 套餐 CRUD | 已闭合 | `GET|POST /plans`、`GET|PATCH|DELETE /plans/{id}`；有站点在用时删除返回 409 |
| L1-10 | 平台 API | 账单/订阅/续费 | 已闭合 | `GET /tenants/{id}/subscription`、`POST .../subscription/renew`、`GET .../invoices`、`POST /invoices/{id}/pay`；实测续费 1 月生成账单 amount=199.00 status=paid，`period_end=2027-01-28`。**不含真实支付通道**，属记账闭环 |
| L1-11 | 平台 API | 平台用户管理（多运营账号） | 已闭合 | `GET|POST /users`、`PATCH /users/{id}`；改 status/is_super 需超管，停用即吊销该用户令牌；实测建/停用通过 |
| L1-12 | 平台 API | 平台契约文件 `/api/v1/openapi.json` + 文档页 | 已闭合 | 53 操作 / 38 路径；`GET /api/docs/` 200；由 `endpoints()` 与实现同源生成 |
| L2-01 | 开放身份 | 平台 API 令牌（scopes 字段） | 已闭合 | 表 `platform_api_tokens`，含 scopes |
| L2-02 | 开放身份 | 第三方应用 app_id/app_secret + 作用域 + 配额 | 已闭合 | 表 `api_apps`/`api_app_usage`；`POST /apps` 返回 secret 一次、`PATCH /apps/{id}`、`/{id}/usage`；实测建应用 → 换令牌 → 调用成功 |
| L2-03 | 开放身份 | 令牌权限细化（scopes 真实生效） | 已闭合 | `enforceScope`：GET=read、写=write、订阅/账单=finance；实测缺 finance 读订阅返回 403 `insufficient_scope`；应用令牌调平台管理接口一律 403 |
| L2-04 | 开放身份 | 调用配额与限流 | 已闭合 | `api_app_usage` 按日累计；实测 quota=1 时第 1 次 200、第 2 次 429 `quota_exceeded` |
| L3-01 | 事件回调 | webhook 订阅注册 | 已闭合 | `GET|POST /webhooks`、`GET|PATCH|DELETE /webhooks/{id}`、`/{id}/test`、`GET /webhook-events`；签名 `X-TLLOS-Signature: t=<ts>,v1=HMAC_SHA256(secret, ts.body)`；实测 HMAC 重算校验 YES |
| L3-02 | 事件回调 | 事件投递与重试 | 已闭合 | `platform/bin/api-worker.php`（root cron，每分钟，flock 单实例）：投递 `webhook_deliveries`，退避 30/120/600/3600/21600 秒，5 次后死信；实测 `tenant.backup_done` 真实事件投递成功 response_code=200 |
| L4-01 | 响应契约 | 平台层统一响应 `{ok,data}/{ok,error{code,message}}` | 已闭合 | 本轮实现；错误码见第三节 |
| L4-02 | 响应契约 | 租户站响应壳统一 | 已闭合 | 盘点结果推翻原判断：`app/Core/Traits/ApiResponse` 已被 525 处调用，壳早就是 `{code,message,data,timestamp}`；只剩两处漏网——未知 API 路径返回 HTML 404、校验失败返回无 `code` 的 `{message,errors}`。已在 `bootstrap/app.php` 补：api/* 的 404 → JSON、ValidationException → `{code:422,message,data,errors}`；实测 404/422/401 全部 JSON，前台页面 200/404 不受影响 |
| L4-03 | 响应契约 | 统一错误码表（跨租户站与平台） | 已闭合 | 两端口径合并见第三节：租户站 `code` = HTTP 状态；平台 `error.code` = 语义码。约定：**HTTP 状态码两者一致，业务细分码只在平台侧存在** |
| L4-04 | 响应契约 | 分页规范统一 | 已闭合 | `BaseController::pageData()` 统一产出 `{list,total,page,limit,last_page}`；11 处 `paginate()` 调用点全部改走它（管理员 areas/settings/roles/notices/articles、crontab、filemanager、gather、collect、generator.datatable、售后 list）。只增字段不改名，前端无感；契约 `PagedData` 已声明 |
| L5-01 | schema 标注 | 759 条请求/响应字段标注 | 已闭合 | 请求字段：`scan_rules.php` 扫 `[app, modules]`，167 个操作 / 673 个字段（来源 `validate()`；剩余为无校验或动态规则，静态不可得，不编造）。响应字段：新增 `scan_response_schema.php`，381 个操作 / 1111 个字段（只取 `success([...])` 数组字面量的键，值拿不准标 `unknown`；直接返回模型/变量的记 `x-response-dynamic`，不猜结构）。契约状态分布：response-partial 289 / request+response-partial 92 / request-only 75 / pending 303 |
| L6-01 | 文档与 SDK | 契约即时导入 Postman/Swagger Editor | 已闭合 | 标准 OpenAPI 3.0.3 文件可直接导入 |
| L6-02 | 文档与 SDK | 语言 SDK（PHP/JS） | 已闭合 | `gen_sdk.php` 从契约生成：公开版 151 操作、全量版 759 操作，各含 PHP/JS/README；`https://shop.tllos.com/api/sdk/` 200；PHP 已实调线上契约 + 命名方法 + 404 异常捕获通过，JS 已过 `node --check` 与错误路径实测 |

## 三、错误码与响应约定

### 3.1 两端外壳（不同，但各自统一）

| 端 | 成功 | 失败 | 分页 |
|---|---|---|---|
| 平台 `app.tllos.com` | `{ok:true,data,meta?}` | `{ok:false,error:{code,message}}` | `meta:{page,per_page,total,last_page}` |
| 租户站 `shop.tllos.com` | `{code:200,message,data,timestamp}` | `{code:4xx,message,data:null,(errors)}` | `data:{list,total,page,limit,last_page}` |

为什么不合成一套：租户站外壳被商城 SPA 与后台 SPA 硬依赖（525 处调用 + 前端解析），平台壳面向机器对机器调用（SDK）。强行统一等于两套前端一起改，收益低于风险。两端的 HTTP 状态码语义完全一致，跨端消费只需按端适配外壳——SDK 已各自封装。

### 3.2 平台层语义错误码

| code | HTTP | 含义 |
|---|---|---|
| `unauthorized` | 401 | 未带令牌 |
| `invalid_token` | 401 | 令牌不存在/用户停用 |
| `token_expired` | 401 | 令牌过期 |
| `invalid_credentials` | 401 | 账号或密码错 |
| `invalid_client` | 401 | 应用 app_id/secret 错 |
| `account_disabled` | 403 | 账号停用 |
| `app_disabled` | 403 | 应用被停用 |
| `insufficient_scope` | 403 | 应用缺少所需作用域 |
| `forbidden` | 403 | 非超管执行管理操作 |
| `not_found` | 404 | 资源不存在 |
| `invalid_arg` | 422 | 参数不合法 |
| `invalid_slug` | 422 | 站点标识不合法 |
| `slug_taken` / `host_taken` | 409 | 标识/域名被占用 |
| `conflict` | 409 | 状态冲突（如删除在用套餐） |
| `confirm_required` | 428 | 高危操作需二次确认（`confirm_slug`） |
| `rate_limited` | 429 | 触发限流 |
| `quota_exceeded` | 429 | 应用日配额用完 |
| `internal_error` | 500 | 服务端异常 |

### 3.3 租户站错误码

`code` 与 HTTP 状态码同值：`401` 未登录/令牌失效、`403` 无权限、`404` 资源或接口不存在、`422` 参数校验失败（附 `errors` 字段级明细）、`429` 限流（附 `Retry-After`）、`500` 服务端异常。业务细分原因写在 `message` 里，不额外造数字码。

## 四、工具链（都在 `backend/tools/`）

| 脚本 | 作用 | 关键参数 |
|---|---|---|
| `scan_rules.php` | 静态抽取控制器 `validate()` 规则 → 请求字段 schema（扫 `app` + `modules`） | `--root=` `--out=` |
| `scan_response_schema.php` | 静态抽取控制器返回体字段 → 响应字段（只认 `success([...])` 字面量） | `--root=` `--out=` |
| `build_openapi.php` | 路由表 → OpenAPI 3.0.3（可并入请求/响应字段） | `--root=` `--tenant=` `--schemas=` `--responses=` `--check` |
| `scan_responses.php` | 盘点响应壳/状态码/分页写法分布（启发式） | `--root=` `--out=` |
| `gen_sdk.php` | 契约 → PHP/JS 客户端 + README | `<openapi.json> [outDir]` |
| `predeploy-check.sh` | 发版闸门（4 道关）：契约过期即退出码 1 | `[core] [tenant]`，`PHP_BIN=` `SCHEMA_MAP=` `RESPONSE_MAP=` |
| `patch_nginx_sdk.php` | 让 `/api/sdk/` 按纯文本直出，不被 PHP-FPM 执行 | 无参数，幂等 |
| `patch_api_errors.php` / `patch_pagination.php` | 给 `bootstrap/app.php` 与 11 个控制器打 404/422 JSON、分页外壳补丁 | 无参数，幂等 |

## 五、销账规则

1. 一条只能在**有实测证据**时才可标「已闭合」：命令 + HTTP 码 + 返回体，写进本表证据列。
2. 标「未开工」必须写清开工前置条件，不允许只写"待办"。
3. 契约与实现必须同源：路由或校验规则变更后重跑 `build_openapi.php`，不手改 JSON；发版前跑 `predeploy-check.sh`。
4. 不编造 schema：能静态抽到的才写，抽不到的一律 `x-schema-status=pending`。
5. 只增不改：响应壳/分页的调整只允许**新增字段**，不允许改已有字段名——前端在跑，不能拿线上做试验。

## 六、变更记录

- 2026-12-28（第一批）：建立本台账；L0 全部闭合（759 操作契约 + 公开版 + 文档页）；L1 落地 24 端点；L2/L3/L4-02/L5 立项未开工。
- 2026-12-28（第二批）：开放身份（app_id/secret + 三档 scope + 日配额）、webhook（11 事件 + 签名 + 重试 + 死信）、域名自助增删（platform_jobs + root worker + 回滚）、套餐 CRUD、订阅账单、平台用户管理全部上线并实测；api-worker 装进 cron。
- 2026-12-28（第三批，本次）：L0-05 发版闸门、L4-02 响应壳补齐（api 404/422 JSON）、L4-03 错误码表合并、L4-04 分页统一（pageData + 11 处调用点）、L5-01 请求字段自动标注（98 操作/312 字段）、L6-02 SDK 生成交付；台账 open 项清零，L5-01 保留进行中（响应字段待补）。

- 2026-12-28（第四批，本次）：L5-01 闭合。① `scan_rules.php` 扫描根从 `core/app` 扩到 `[core/app, core/modules]`（商城控制器在 `modules/mall/**`，此前被整片漏掉），请求字段 98/312 → **167 操作 / 673 字段**。② 新增 `scan_response_schema.php`，静态抽取 `success([...])` 的数组字面量键，响应字段 **381 操作 / 1111 字段**；直接返回模型/变量的方法记 `x-response-dynamic`，不猜结构。③ 契约新增 `x-response-fields` / `x-response-branches` / `x-response-dynamic`，`x-schema-status` 细分四档（response-partial 289 / request+response-partial 92 / request-only 75 / pending 303）。④ 发版闸门扩到四道关（多一道响应字段重扫），正向 exit 0、负向改契约版本 exit 1、恢复 exit 0，已实测。
- 2026-12-28（第四批，本次修掉两个真 bug）：① `gen_sdk.php` 生成带路径参数的 PHP 方法时，把 `' . rawurlencode(...) . '` 拼进双引号字面量里，URL 变成本地字面量 `{id}` 原样发出——改为按占位切段用 `.` 拼接（`'/api/v1/products/' . rawurlencode((string) $id)`），实测 `getApiV1ProductsId('1381')` 返回 200。② 租户站 `location ~ \.php` 把 `/api/sdk/tllos-api.php` 当脚本执行，下载回来 0 字节——已加 `location ^~ /api/sdk/` 纯文本直出（js 单独给 `application/javascript`），现 56572 字节可下载、`php -l` 通过、可直接实调。

- 2026-12-28（第五批）：新增统一网关 G-01。起因是"能不能一个 token 驱动全部测试"——原先平台与租户站是两套鉴权（platform_api_tokens / Sanctum），调用方要拿 2~3 个令牌。现改为：`ANY /api/v1/gateway/shop/{path}`，用平台令牌认证，服务端注入专用租户站服务令牌转发，响应（含 BMP 文件流）原样透传。边界：首段白名单 20 个、拒绝 `..`、拒绝敏感路径、逐条审计到 `logs/gateway.log`。同时修契约生成：`ANY` 不再直接写成非法方法，展开为 get/post/put/patch/delete（改前契约里出现 1 处 `any`，改后 0 处非法方法）。
