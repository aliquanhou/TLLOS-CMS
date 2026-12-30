# HMI 值守台（CMS 模块包）

把大圆机 HMI 的售后值守做成 CMS 里的一个模块：机台出问题，后端能第一时间看到，并且能远程把状态读出来、把机器处置掉。

## 为什么是模块

HMI 值守台不是一个独立应用。它要挂在已经跑起来的 CMS 站点上（`hmi.tllos.com` 这类租户），复用站点自己的登录、权限、数据库、定时任务、整包安装器。装进去是一个模块，停用就整块消失，删掉不留痕。

所以这里没有任何额外技术栈：不引 Python/Node 服务，不建第二个库，不装第二个前端构建。

## 三条通道

| 通道 | 方向 | 载体 | 鉴权 | 能干什么 |
|---|---|---|---|---|
| A 上报 | HMI → 站点 | `POST /api/v1/hmi/push`（JSON） | `X-HMI-Key`（每机一个） | 报警、心跳。只能写，控不了机器 |
| B 处置 | 站点 → HMI | TCP `8899` 短连接，一行一问一答 | 远程令牌（`TOK` 登录） | 读状态、清故障、停机、推同步、重启 |
| C 快照 | 站点 → HMI | 复用 B，只发 `GET` | 同上 | 定时把设置和参数留档、比差异 |

A 的 key 拿到也动不了机器，B 的令牌才动得了 —— 故意分开。A 泄了最多被灌垃圾数据，B 泄了才是事故，所以 B 的令牌单独加密存、单独下发、单独审计。

## 目录

```
modules/hmi/
├── bundle.json                     整包清单（key=hmi，含 HmiStation）
├── schema/hmi.sql                  建表基线（7 张表，IF NOT EXISTS，可重复执行）
├── migrations/                     等价迁移（Laravel 路径）
│   ├── ..._create_hmi_tables.php
│   └── ..._create_hmi_beats_hourly.php
├── tools/verify.php                自检：清单/路由/视图/表/白名单/命令/调度，不需要 Laravel
└── HmiStation/
    ├── module.json                 模块清单（key=hmi-station，菜单）
    ├── Routes/web.php              /hmi/*          页面 + 处置 + 快照 + 报警标记
    ├── Routes/guest.php            /api/v1/hmi/*   设备上报（key 鉴权）
    ├── Routes/schedule.php         定时任务（聚合/快照/清理）
    ├── Controllers/                Auth / Page / Device / Intake / Action / Snapshot / Alarm
    ├── Commands/                   hmi:snapshots / hmi:aggregate / hmi:prune
    ├── Http/Middleware/HmiAuth.php session 守卫
    ├── Support/
    │   ├── HmiKey.php              key 的 HMAC、令牌加密
    │   ├── RcClient.php            8899 客户端（短连接、超时、原文返回）
    │   ├── RcCommands.php          10 条命令白名单 + 确认文案
    │   └── SnapshotService.php     拉取 / 解析 / 版本 / 差异
    └── resources/views/            9 个 Blade 模板，样式内联，无前端构建
```

## 页面

| 路径 | 内容 |
|---|---|
| `/hmi` | 机台总览：在册/在线/离线、今日报警、未处理、最近报警。手机可看 |
| `/hmi/alarms` | 报警流，可按机器号筛、只看未处理，每条可标「已处理/撤销」 |
| `/hmi/device/{id}` | 单机：状态、凭据、**实时处置面板**、远程通道、报警/心跳/快照/操作记录 |
| `/hmi/device/{id}/snapshots` | 设置快照：4 类（cd83 / nd.cfg / nd.actpat / jcq），当前值 + 任选两版比差异 |
| `/hmi/actions` | 操作审计：谁、什么时候、对哪台机、发了什么、HMI 回的原话、耗多久、成败 |
| `/hmi/devices` | 设备管理：登记、生成 key（只显示一次）、重置 key、配远程地址与令牌 |
| `/hmi/setup/{id}` | **通信配置**：三步填报（站点侧 → 机器侧 → 双向自检），客户自己就能把一条机台配通 |
| `/hmi/system` | 站点自检：各表行数、最近上报流水 |
| `/hmi/login` | 登录，用 CMS 的 admins 账号密码 |

## 通信配置与双向自检（W6）

客户买回去装在现场，最常卡的一句话是「机器和你们站点到底通了没有」。`/hmi/setup/{id}` 就是回答这句话的一张页面，不依赖工程师到场：

| 步 | 谁填 | 填什么 | 怎么算过 |
|---|---|---|---|
| 1 站点侧 | 页面自动给 | 上报地址 `/api/v1/hmi/push`、机器号、上报 key（可重置，明文只出现一次） | 现场按 `CMD push.url / push.key / push.dev / push.on` 敲完，心跳进来 |
| 2 机器侧 | 客户填 | HMI 地址、8899 端口、允许来源 IP、远程令牌（可让站点代生成） | 保存即落库，令牌加密存、永不回显 |
| 3 自检 | 一键 | 真连一次 8899 读一条只读查询 | A、B 两条都通才算「双方通信成功」 |

判定口径（`Support/CommCheck.php`，纯函数、可单测）：

- **A 上报**：150 秒内收到过这台机的成功上报＝通；从没收到过、或超过 150 秒＝不通（页面写明上次上报是什么时候）
- **B 处置**：真连 8899、`TOK` 登录、读一条 `GET safety`；原文不是 `OK` 就算不通，并直接说清是「连不上」「令牌被拒」还是「命令超时」
- 只有一条通时，结论不是笼统的「失败」，而是「A 已通 B 不通」「B 已通 A 没上来」「A 已通 B 还没配」，并给出下一步做什么

自检的每一次真连都写 `hmi_actions`（`cmd = GET safety（通信自检）`），和处置面板同一张表 —— 谁在什么时候试过、通没通，事后查得到。

只读账号能看这一页，但改配置、重置 key 会被拒；新建设备后直接跳到这里，key 明文只在这时出现一次。

## 通道 B：远程处置

页面上的处置面板**只有按钮，没有输入框**。能发给 HMI 的字符串只可能是白名单里的那 10 个：

只读 6 条：`GET safety`（刷新状态）、`GET prot`（看故障）、`GET prot.log 8`（看故障历史）、`GET jd.loop`（看执行链）、`GET rpm`（看转速）、`GET jcq.check`（看参数自检）

写 4 条：`CMD prot.clr`（清故障）、`CMD motor stop`（停机）、`CMD safety.sync`（推入同步）、`CMD reboot`（重启 HMI）

铁律（照 261 需求书 §6 实现）：

1. 每台机站点只占 1 条连接；短连接，用完就断，不常驻
2. 串行：同一台机并发点两次，第二次直接回 429（`Cache::lock('hmi:rc:{machine}')`）
3. 超时 2 秒；**超时后先发一次 `GET safety` 复核，绝不重发原命令**
4. 令牌错（`ERR deny`）立刻停，不自动重试，审计里留 HMI 原文
5. 白名单双端：后端校验命令在表里，页面不许自己拼命令
6. `OK/ERR` **原文照显**，不翻译、不包装、不截断

写命令的二次确认文案由服务端生成，含机号、IP、含义、后果；只读命令不弹确认。

## 通道 C：设置快照

每小时/每十分钟按计划从各机拉四类内容存版本：

| key | 内容 | 频率 |
|---|---|---|
| `cd83` | 落盘设置（含 `nouse.*`） | 每 10 分钟 |
| `nd.cfg` | 选针器规模 | 每 10 分钟 |
| `nd.actpat` | 花型表规模与 mig 痕迹 | 每 10 分钟 |
| `jcq` | 参数全表 | 每小时 |

内容 hash 没变就不写新版本 —— 一张表不会因为定时任务跑一年而爆掉。差异视图只显示变化行（`key / old / new / kind`），不显示未变的。

## 定时任务

装进站点后随模块启用自动挂上（模块停用则调度一起消失）：

```
*/10 * * * *   hmi:snapshots                 拉四类快照
0    * * * *   hmi:snapshots --only=jcq      jcq 单独每小时
*/10 * * * *   hmi:aggregate                 心跳明细聚合成小时统计
20   3 * * *   hmi:prune                     清明细
```

保留策略：心跳明细 3 天（趋势靠 `hmi_beats_hourly` 撑，一台机一年 8760 行）、上报流水 30 天；报警、处置、快照**永久保留**——那是售后证据，不能按天删。

三个命令都能手动跑：`hmi:snapshots --only=cd83 --limit=20`、`hmi:aggregate --hours=24`、`hmi:prune --dry`。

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
php artisan route:list | grep hmi     # 应看到 19 条
php artisan schedule:list | grep hmi  # 应看到 4 条
```

模块目录自带 `module.json`（`enabled: true`），放进去即生效；后台模块开关里能看到并可停用。

宿主要求：`backend/routes/web.php` 有模块路由挂载点（先于内容类型通配）、`ModuleServiceProvider` 的 console 块里会 require 各模块的 `Routes/schedule.php`。这两处是内核通用能力，任何模块都能用。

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

通道 B 的验收只能在装了假 HMI 的环境做（本地 `D:\tllos-hmi-test\` 有全套）：起一个 8899 假 HMI，配好远程地址与令牌，然后在单机页点「刷新状态」，应看到 `OK safety READY ...` 原文；把令牌改错再点，应看到 `ERR deny "bad token"` 且审计里记一条失败。

## 安全

- 上报 key 库里只有 HMAC-SHA256，明文只在生成时出现一次；泄漏只能重置
- 远程令牌用 `Crypt` 加密存，页面只显示「已设置/未设置」，任何页面都不回显明文
- 处置命令白名单在后端硬编码，页面无输入框，前端无法构造任意命令
- 每次真连都写 `hmi_actions`（含失败），审计不依赖 HMI 侧日志
- 值守台页面 `Cache-Control: no-store`，并在整页缓存中间件里按前缀排除（`hmi`），否则带登录态的页面会进共享缓存
- 登录复用 `admins` 表，账号停用即进不来；session 键独立（`hmi_admin`），不碰前台会员登录态

## 上线 checklist（W5-4）

装之前对着勾，一条不落：

```
[ ] 宿主要有模块路由挂载点（routes/web.php 里先于内容类型通配）
[ ] 宿主 console 块会 require 模块的 Routes/schedule.php
[ ] PageCache 的 skipPrefixes 含 hmi（否则登录态页面会进共享缓存）
[ ] php artisan migrate --force 跑过，7 张 hmi_ 表都在
[ ] php artisan route:list | grep hmi 有 20 条
[ ] php artisan schedule:list | grep hmi 有 4 条
[ ] /api/v1/hmi/health 回 200 且 tables 全 true
[ ] /api/v1/hmi/metrics 回 200，online/alarms_today 是数字
[ ] 错 key POST 回 403（不是 401、不是 500）
[ ] /hmi 未登录跳 /hmi/login，登录后能看总览
[ ] 手机浏览器打开 /hmi 与 /hmi/alarms，无横向滚动
[ ] /hmi/devices 建一台机，key 明文只出现一次
[ ] 用 tools/sim_push.php 发 2 台心跳，总览出现 2 行
[ ] 单机页配 8899 地址与令牌，"刷新状态"能拿到 OK safety 原文
[ ] 把令牌改错再点，页面显示 ERR deny 原文，审计里多一条失败
[ ] 只读账号（角色 permissions 里没有 hmi.operate）点处置被拒且留审计
[ ] hmi:prune --dry 能跑，输出三个数字
[ ] crontab 里有 * * * * * php artisan schedule:run
```

口径补充：

- 上报限流默认 20 req/s/IP，可用环境变量 `HMI_RATE_PER_SEC` 覆盖（现场机台多、或压测时用）
- 8899 只允许内网/VPN，不要把端口暴露到公网
- 站点出口 IP 要固化，并在各机 `CMD rc.allow <站点出口IP>` 授权，否则 HMI 回 `ERR ip`

## 部署

1. 整包 `modules/hmi` 拷到站点 `backend/modules/hmi`
2. `php artisan migrate --force`
3. 确认模块在后台模块列表里是启用状态
4. 跑上线 checklist

卸载：后台停用模块 → 调度与路由立即消失；表不动（售后证据保留），要清由人手动清。

## 状态

已实现：

- 通道 A：上报接收（报警 + 心跳 + 5 分钟去重 + 错 key 封禁 + 单 IP 20/s 限流 + 流水留档 + 版本不识别只留证）
- 通道 B：10 条处置命令 + 1 条对账查询的白名单、串行排队、连接重试一次、超时只复核、原文返回、全量审计
- 通道 C：四类快照定时拉取、hash 去重、版本对比只看变化行
- 权限：复用 CMS 角色，`hmi.operate` 才可下发，只读账号点了被拒且留审计
- 防误触：同机同命令 5 秒内合并（换过令牌/地址不算重复）、每机每分钟最多 5 次
- 页面：登录、总览、报警流（含人工标记已处理）、单机详情（含实时处置面板）、快照页、操作审计、设备与凭据、站点自检
- 接口：`/health` 与 `/metrics`
- 定时：快照 / 聚合 / 清理，附保留策略（心跳明细 3 天、流水 30 天、已处理报警 90 天、未处理报警不删）
- 工具：`tools/sim_push.php` 模拟多机上报，用于装机后先看页面

未实现（不在本批）：

- 报表导出、趋势图（聚合表已在，画图另做）
- 现场画面（`rc.snap` 只落 HMI 本机，站点取不到，等 HMI 侧开 HTTP 取图）
- 设备归属、授权码、客户自助 —— 属销售侧，售后这条线先不掺
- 告警推送到微信/短信

## 自检

```bash
php backend/modules/hmi/tools/verify.php
```

校验 7 类事实：清单可解析、模块目录与声明一致、路由指向的控制器方法真实存在、视图文件在、代码用到的表迁移里建了（宿主表只认 admins/admin_roles）、白名单 11 条且写命令带确认文案、调度引用的命令都存在，外加 14 条契约守门（状态码、去重窗口、版本兼容、限流、权限、保留策略等）。退出码 0 = 全过。

端到端（本地测试副本，需带 `-d extension=pdo_sqlite -d extension=sqlite3`）：

| 脚本 | 覆盖 | 项数 |
|---|---|---|
| `test.php` | 通道 A、鉴权、页面、凭据轮换 | 38 |
| `test2.php` | 通道 B/C 真连假 HMI、审计、快照 diff、报警标记 | 31 |
| `test3.php` | 261 状态码、去重窗口、版本兼容、限流、两级权限、防误触 | 21 |

三套脚本共享一个 sqlite 库，各自开跑前会清掉自己依赖的表或缓存桶，可以任意顺序重复跑。
