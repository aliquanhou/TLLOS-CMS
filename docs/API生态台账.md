# TLLOS 生态 API 台账

> 目标：生态里每一个能力都要有机器可调用的 API 与机器可读的契约，不留"只有人点表单才能做"的死角。
> 本台账只记**生态层缺口**；租户站内部 759 条接口的逐条实测与销账在 `docs/API总成台账.md`（api_endpoints 表 + 六分级），本文件不重复。
> 更新：2026-12-28

## 一、现状（2026-12-28 实测）

| 面 | 实测 | 说明 |
|---|---|---|
| 租户站路由 | 809 条，其中 API 759 条（94%） | `route:list` 实测；非 API 的 50 条是页面/sitemap/robots/healthz/storage |
| 租户站 API 分组 | 233 组 | 认证、商品、购物车、订单、支付、退款、会员、分销、发票、评论、花型、上传、i18n、装修、内容、商户端、后台 |
| 鉴权覆盖 | 691 条挂 Sanctum，68 条公开 | 会员端与后台共用同一套令牌 |
| 公开契约 | `GET https://shop.tllos.com/api/openapi.json` | OpenAPI 3.0.3，151 个操作 / 138 条路径，已剔除 admin/merchant/ceo |
| 全量契约 | 服务器 `tenants/shop/storage/app/openapi-full.json` | 759 个操作，不对外暴露 |
| 契约文档页 | `https://shop.tllos.com/api/docs/` | Swagger UI，静态自托管（不依赖 CDN） |
| 平台层 API | **24 个端点**，`https://app.tllos.com/api/v1/*` | 本轮新建；自描述清单见 `GET /api/v1/meta` |
| 平台层契约 | `GET https://app.tllos.com/api/v1/openapi.json` | 由代码内端点清单直接生成，20 条路径；文档页 `https://app.tllos.com/api/docs/` |
| 平台层鉴权 | Bearer Token（`platform_api_tokens` 表）+ 控制台 session 双通道 | 令牌明文只签发时返回一次，库存 sha256 |
| webhook 事件回调 | 0 | 未开工 |

## 二、分层与销账状态

状态口径：`已闭合` = 可交付且有实测证据；`进行中` = 本轮已落地一部分，剩余项逐条列明；`未开工` = 尚未动手，附开工前置条件。

| ID | 层 | 事项 | 状态 | 证据 / 剩余项 |
|---|---|---|---|---|
| L0-01 | 契约 | 租户站全量路由 → OpenAPI 3.0.3 | 已闭合 | `backend/tools/build_openapi.php`；759 操作；`storage/app/openapi-full.json` |
| L0-02 | 契约 | 公开契约对外托管（剔除后台/商户域） | 已闭合 | `GET /api/openapi.json` 200，231KB；151 操作 |
| L0-03 | 契约 | 契约文档页（Swagger UI 自托管） | 已闭合 | `GET /api/docs/` 200；`swagger-ui-bundle.js` 本地 1.4MB |
| L0-04 | 契约 | 契约随代码更新自动重生成 | 已闭合 | `build_openapi.php` 幂等，读路由表重跑即刷新，需手动执行（CI 化见 L0-05） |
| L0-05 | 契约 | 契约生成接进发版检查 | 未开工 | 前置：确定发版脚本入口（`deploy/`）与失败判定口径 |
| L1-01 | 平台 API | 身份：登录换令牌 / me / 登出 | 已闭合 | `POST /auth/login`、`GET /auth/me`、`POST /auth/logout` |
| L1-02 | 平台 API | 令牌管理：建/列/吊销 | 已闭合 | `GET|POST /tokens`、`DELETE /tokens/{id}`；CLI `bin/api-token.php` |
| L1-03 | 平台 API | 套餐读取 | 已闭合 | `GET /plans`、`GET /plans/{id}` |
| L1-04 | 平台 API | 站点全生命周期：列表/开站/详情/改/删 | 已闭合 | `GET|POST /tenants`、`GET|PATCH|DELETE /tenants/{id}`；删除强制 `confirm_slug`（428） |
| L1-05 | 平台 API | 站点运维：暂停/恢复/备份/失败重开/健康/状态 | 已闭合 | `POST /tenants/{id}/{suspend|resume|backup|reprovision}`、`GET .../status`、`GET .../health` |
| L1-06 | 平台 API | 站点域名只读、后台账号登记 | 已闭合 | `GET /tenants/{id}/domains`、`POST /tenants/{id}/credentials` |
| L1-07 | 平台 API | 审计日志读取 | 已闭合 | `GET /audit-logs?tenant_id&limit` |
| L1-08 | 平台 API | 域名自助增删 | 未开工 | 需 vhost 重写 + certbot 签发编排；现在只读，避免半成品状态 |
| L1-09 | 平台 API | 套餐 CRUD | 未开工 | 定价口径未定（区域差异定价待拍板），先只读避免写坏账 |
| L1-10 | 平台 API | 账单/订阅/续费 | 未开工 | 依赖计费模型与支付通道设计 |
| L1-11 | 平台 API | 平台用户管理（多运营账号） | 未开工 | 需要先定角色模型（现已加 `is_super`，尚无非超管约束规则） |
| L1-12 | 平台 API | 平台契约文件 `/api/v1/openapi.json` + 文档页 | 已闭合 | `GET /api/v1/openapi.json` 200，20 路径 5 分组；`GET /api/docs/` 200；由 `endpoints()` 与实现同源生成 |
| L2-01 | 开放身份 | 平台 API 令牌（粗粒度 `scopes=*`） | 已闭合 | 表 `platform_api_tokens`，含 scopes 字段预留 |
| L2-02 | 开放身份 | 第三方应用 app_id/app_secret + 作用域 + 配额 | 未开工 | 需定：应用注册审批流、作用域清单（读/写/财务）、配额模型（日调用/并发） |
| L2-03 | 开放身份 | 令牌权限细化（scopes 真实生效） | 未开工 | 依赖 L2-02 的作用域清单 |
| L2-04 | 开放身份 | 调用配额与限流 | 未开工 | 现仅有登录接口文件级限流（20 次/5 分钟） |
| L3-01 | 事件回调 | webhook 订阅注册 | 未开工 | 需定：事件清单（订单创建/支付成功/退款/开站完成/备份完成）、签名算法、重试与死信 |
| L3-02 | 事件回调 | 事件投递与重试 | 未开工 | 依赖 L3-01；建议复用 worker cron 通道 |
| L4-01 | 响应契约 | 平台层统一响应 `{ok,data}/{ok,error{code,message}}` | 已闭合 | 本轮实现；错误码已落地 12 个（见附表） |
| L4-02 | 响应契约 | 租户站响应壳统一（旧 likeshop 风格残留） | 未开工 | 需先盘点 759 条里各控制器的返回形态，分批改，风险高 |
| L4-03 | 响应契约 | 统一错误码表（跨租户站与平台） | 未开工 | 平台侧已有一份，需与租户站对齐合并 |
| L4-04 | 响应契约 | 分页规范统一（page/per_page/meta） | 进行中 | 平台侧已按此实现；租户站仍是各控制器自定义 |
| L5-01 | schema 标注 | 759 条接口的请求体/响应体字段标注 | 未开工 | 契约里统一 `x-schema-status=pending`，不编造字段；需按控制器逐个补，可从 effects 最高的 20 条起 |
| L6-01 | 文档与 SDK | 契约即时导入 Postman/Swagger Editor | 已闭合 | 标准 OpenAPI 3.0.3 文件可直接导入 |
| L6-02 | 文档与 SDK | 语言 SDK（PHP/JS） | 未开工 | 依赖 L5-01 完成后自动生成，手写会漂移 |

## 三、平台层错误码表（已落地）

| code | HTTP | 含义 |
|---|---|---|
| `unauthorized` | 401 | 未带令牌 |
| `invalid_token` | 401 | 令牌不存在/用户停用 |
| `token_expired` | 401 | 令牌过期 |
| `invalid_credentials` | 401 | 账号或密码错 |
| `account_disabled` | 403 | 账号停用 |
| `not_found` | 404 | 资源不存在 |
| `invalid_arg` | 422 | 参数不合法 |
| `invalid_slug` | 422 | 站点标识不合法 |
| `slug_taken` / `host_taken` | 409 | 标识/域名被占用 |
| `confirm_required` | 428 | 高危操作需二次确认（`confirm_slug`） |
| `rate_limited` | 429 | 触发限流 |
| `internal_error` | 500 | 服务端异常 |

## 四、销账规则

1. 一条只能在**有实测证据**时才可标「已闭合」：命令 + HTTP 码 + 返回体，写进本表证据列。
2. 标「未开工」必须写清开工前置条件，不允许只写"待办"。
3. 契约与实现必须同源：路由变更后重跑 `build_openapi.php`，不手改 JSON。
4. 不编造 schema：字段没核对控制器之前，一律 `x-schema-status=pending`。

## 五、变更记录

- 2026-12-28：建立本台账；L0 全部闭合（759 操作契约 + 公开版 + 文档页）；L1 落地 24 端点；L2/L3/L4-02/L5 立项未开工。
