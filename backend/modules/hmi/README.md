# HMI 值守台（CMS 模块包）

针织机台的远程值守，做成内容管理系统里的一个模块包，不是一个独立应用。

## 为什么是模块

261《HMI 服务站点 · 后端总需求书》里没有一条真的需要常驻进程：

| 需求里的事 | 常驻进程的做法 | 这里的做法 |
|---|---|---|
| 设备上报 | FastAPI 收 | `POST /api/v1/hmi/push`，普通 PHP 请求 |
| 心跳与离线判定 | 后台循环扫 | 读库时按 `last_seen_at` 算，150 秒 |
| 8899 远程处置 | 长连接池 | 用户点按钮时 `fsockopen` 短连接，用完就断 |
| 快照留存 | 定时任务 | `php artisan schedule` 里的一条命令 |
| 登录/权限/备份/升级 | 自己再造一套 | 直接用 CMS 的 |

所以它就是个模块：开租户即有，停用即消失，备份升级跟着 CMS 走。

## 目录

```
modules/hmi/
├── bundle.json                     整包清单（key=hmi，含 HmiStation）
├── schema/hmi.sql                  建表基线（IF NOT EXISTS，可重复执行）
├── migrations/                     等价迁移（Laravel 路径）
├── tools/verify.php                自检：清单/路由/视图/表一致性，不需要 Laravel
└── HmiStation/
    ├── module.json                 模块清单（key=hmi-station，菜单）
    ├── Routes/web.php              /hmi/*          页面（session 登录）
    ├── Routes/guest.php            /api/v1/hmi/*   设备上报（key 鉴权）
    ├── Controllers/                Auth / Page / Device / Intake
    ├── Http/Middleware/HmiAuth.php session 守卫
    ├── Support/HmiKey.php          key 的 HMAC、令牌加密
    └── resources/views/            7 个 Blade 模板，样式内联，无前端构建
```

## 页面

| 路径 | 内容 |
|---|---|
| `/hmi` | 机台总览：在册/在线/离线、今日报警、未处理、最近报警 |
| `/hmi/alarms` | 报警流，可按机器号筛、只看未处理，每页 50 条 |
| `/hmi/device/{id}` | 单机：状态、凭据、远程通道、报警/心跳/快照/操作记录 |
| `/hmi/devices` | 设备管理：登记、生成 key（只显示一次）、重置 key |
| `/hmi/system` | 站点自检：各表行数、最近上报流水 |
| `/hmi/login` | 登录，用 CMS 的 admins 账号密码 |

## 接口

```
POST /api/v1/hmi/push     统一上报（body.kind = alarm | beat）
POST /api/v1/hmi/alarm    报警别名（老固件只认这个路径时用）
GET  /api/v1/hmi/health   自检：DB 与三张核心表
```

上报体示例：

```json
{"machine":"A01","key":"hk_xxx","kind":"alarm","code":"E21","item":"断纱","text":"2 号纱嘴断纱","rev":18422,"rpm":18.5,"ts":"2026-12-29 20:31:05"}
```

约定：

- 单条 ≤ 1400 B（站侧收到 4 KB 以内都收，超了 413）
- 站点 1 秒内返回 200；入库失败也回 200（只记日志），不让设备重试风暴
- 错 key 连错 5 次，该机器号封 600 秒（按 machine 记，不是按 IP）
- 重复上报用 `dedup_key` 吞掉，`dup_count` 累加 —— 离线补传不会把报警表刷爆

## 安装

```bash
# 1. 整包放到站点模块根
cp -r hmi backend/modules/hmi

# 2. 建表（二选一：迁移 或 基线 SQL）
php artisan migrate --force
# 或 mysql <db> < backend/modules/hmi/schema/hmi.sql

# 3. 确认模块被识别
php artisan route:list | grep hmi
```

模块目录自带 `module.json`（`enabled: true`），放进去即生效；后台模块开关里能看到并可停用。

## 上线后验收（每条都能独立跑）

```bash
# 站点活着、表在
curl -sS https://<站点>/api/v1/hmi/health

# 错 key 必须 401
curl -sS -o /dev/null -w '%{http_code}\n' -X POST https://<站点>/api/v1/hmi/push \
  -H 'Content-Type: application/json' -d '{"machine":"A01","key":"wrong","kind":"beat"}'

# 未登录访问页面必须跳登录
curl -sS -o /dev/null -w '%{http_code}\n' https://<站点>/hmi

# 正确 key 上报警（key 从 /hmi/devices 生成后立刻记下）
curl -sS -X POST https://<站点>/api/v1/hmi/push \
  -H 'Content-Type: application/json' \
  -d '{"machine":"A01","key":"hk_xxx","kind":"alarm","code":"E21","text":"测试断纱"}'
```

## 安全

- 上报 key 库里只有 HMAC-SHA256，明文只在生成时出现一次；泄漏只能重置
- 远程令牌用 `Crypt` 加密存，页面只显示「已设置/未设置」
- 值守台页面 `Cache-Control: no-store`，并在整页缓存中间件里按前缀排除（`hmi`）
- 登录复用 `admins` 表，账号停用即进不来；session 键独立（`hmi_admin`），不碰前台会员登录态

## 状态

已实现：上报接收（报警+心跳+去重+封禁+流水）、登录、机台总览、报警流、单机详情、设备与凭据管理、站点自检。

未实现（下一批）：8899 远程处置按钮与动作审计落库（`hmi_actions`）、快照拉取与版本对比、报警标记已处理、报表导出、每小时心跳聚合与保留策略。

自检：`php backend/modules/hmi/tools/verify.php` —— 校验清单、路由目标、视图、代码用表与迁移是否对得上。
