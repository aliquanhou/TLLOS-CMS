# TLLOS-CMS — 内容管理系统（商城是它的一个模块）

[![PHP](https://img.shields.io/badge/PHP-8.2-777BB4.svg)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-11-FF2D20.svg)](https://laravel.com/)
[![Vue](https://img.shields.io/badge/Vue-3-4FC08D.svg)](https://vuejs.org/)
[![Modules](https://img.shields.io/badge/modules-29-informational.svg)](#模块体系)
[![Core Audit](https://img.shields.io/badge/core%3Aaudit-0%20violations-success.svg)](#内核边界)
[![Version](https://img.shields.io/badge/version-v1.2.1-blue.svg)](CHANGELOG.md)
[![License](https://img.shields.io/badge/license-AGPL--3.0-orange.svg)](LICENSE)

TLLOS 是一套以**内容**为主体的建站系统：文章、页面、分类、字段、主题、小工具、区块编辑器是内核，
商城只是挂在它上面的一个业务包——可以整包停用，停用后站点仍是一个完整的内容站。

本站（`shop.tllos.com`）用它来运营针织花型库：内容站提供工艺资料，商城模块出售 BMP 花型数字商品。

---

## 一、它是什么，不是什么

**是**：一个可以把内容当主模型跑起来的 CMS，
在工程上有两条硬规矩：内核不许依赖业务模块；同一份数据只许有一个真源。

**不是**：一个"商城系统顺手加了个文章功能"。如果关掉商城，内容站仍然完整可用——
这条不是口头承诺，是 `php artisan core:audit` 每次都能验的。

| 判断标准 | 现状 |
| --- | --- |
| 内容是不是主模型 | 是。`posts` 是主表，文章/页面/商品都是它的 `post_type` |
| 内核能否脱离商城跑 | 能。`core:audit` 扫描内核目录，0 处依赖商城表 |
| 商城能否整包停用 | 能。后台「系统 → 模块」一个开关，13 个模块同时卸载，前台 `/shop` 变成"暂未开放" |
| 是不是装好即用的发行版 | 接近了：`php artisan tllos:install` 一条命令建表建管理员，还缺浏览器安装向导 |

---

## 二、能力现状

### 内容内核

| 能力 | 状态 | 说明 |
| --- | --- | --- |
| 文章 / 页面 / 自定义内容类型 | ✅ | 同一张 `posts` 表，`content_types` 决定有哪些类型 |
| 分类、标签（多 taxonomy） | ✅ | `terms` + `term_relationships` 两张表，支持层级与多对多 |
| 区块编辑器（Block Editor） | ✅ | 7 种块，后台内联块类型面板；正文既存 blocks 也存 HTML，两个出口同一份数据 |
| 字段系统（自定义字段 + 可计算字段） | ✅ | 类型：数字/单行/多行/下拉/布尔/日期/计算；公式用自研递归下降求值器，**不用 eval** |
| 内容即 API | ✅ | `/api/v1/posts`、`/api/v1/content-schema`、按字段筛选 `?meta_key=&meta_value=` |
| 模板层级 + 主题切换 | ✅ | `TemplateResolver` 候选链，主题目录优先；后台「外观 → 主题」可切换 |
| 在线安装 / 卸载主题 | ✅ | 上传 zip 即装，扩展名白名单、拒绝路径穿越、逐条读流写文件、体积与条目数上限、rename 原子落盘 |
| 小工具（Widget） | ✅ | 5 个区域 / 6 种类型；排序用上下移，没做拖放 |
| 媒体库 | ✅ | 上传、缩略图规则 `-t.jpg` |
| 导航 / 轮播 / 页面装修 | ✅ | 后台可视化配置，前台服务端渲染 |
| 修订版本 / 回收站 / 定时发布 | ✅ | — |
| 评论（含评分） | ✅ | 商品评论的"买过才能评"走 `PurchaseVerifier` 契约，内核不碰订单表 |
| 权限（caps 粒度）+ 菜单按模块过滤 | ✅ | 模块停用，其菜单自动消失，父链断裂项递归剔除 |
| 多站点（Multisite） | ❌ | 未做 |
| 短代码 / 钩子市场 | 部分 | 钩子机制（actions/filters）已有，短代码未做 |

### 模块体系

- **17 个内置模块**放在 `backend/app/Modules/{Name}/`，每个模块一个 `module.json`（身份证）。
- **外部业务包**装在 `backend/modules/{bundle}/`（git 忽略），同样是一个模块一个目录，命名空间不变。
- **业务包（bundle）**：`mall` 一个包管 13 个商城模块（订单/支付/收银台/退款/财务/商品/购物车/营销/分销/售后/商户/店铺中心/库存），
  整包装、整包卸，不需要逐个点。
- **依赖递归**：`requires` 声明依赖，被依赖的模块停用后，依赖它的模块自动失效，不会留半截功能。
- **声明式钩子**：模块在 `module.json` 里声明 `hooks.actions` / `hooks.filters`，启动时自动挂载，
  停用即注销——模块能干净装卸靠的就是这个。

### 商城（官方业务包，可选）

数字商品交付（购买后下载凭证）、订单、支付、退款、售后、分销、营销、财务。
当前实例用来卖 BMP 花型：一单一图案，付款后拿下载凭证。
不进主仓，装在 `backend/modules/mall`，由 `tllos-module-mall-*.zip` 分发。

---

## 三、架构

```
┌───────────────────────────────────────────────┐
│  主题层  themes/{name}/views                  │ ← 只决定长相
├───────────────────────────────────────────────┤
│  模块层  app/Modules/{Name}/                  │ ← 业务，可单个/整包启停
│          module.json · Routes · Controllers   │
├───────────────────────────────────────────────┤
│  内核层  app/Core/                            │ ← 装配与公共能力
│          Module · Content · Theme · Widget    │
│          Hook · Setting · Media · Permission  │
└───────────────────────────────────────────────┘
```

三条不越界的规矩：

1. **模块不许直接读别的模块的表**。要数据就抛钩子或走契约（见 `PurchaseVerifier`）。
2. **内核不许依赖业务模块**。`php artisan core:audit` 是门禁，`--strict` 可直接拦发布。
3. **同一份数据只有一个真源**。花型参数在字段系统，价格库存在 `products`，标题正文在 `posts`；
   `products.specs` 只是兼容镜像。`php artisan patterns:sync --check` 用来验有没有漂。

细节见 [`docs/架构_后端模块化.md`](docs/架构_后端模块化.md)、[`docs/内核与商城边界审计.md`](docs/内核与商城边界审计.md)、
[`docs/花型参数真源收口.md`](docs/花型参数真源收口.md)。

---

## 四、目录结构

```
TLLOS-CMS/
├── backend/                 # Laravel 11 应用（内核 + 内置模块 + 服务端渲染模板）
│   ├── app/Core/            # 内核：模块装配、内容、主题、小工具、钩子、配置、媒体
│   ├── app/Modules/         # 17 个内置模块（内容、会员、系统、装修、权限、接口、语言包…）
│   ├── modules/             # 外部业务包目录（空目录，商城等整包装在这里，不随仓库分发）
│   ├── resources/views/     # 默认主题模板（服务端渲染）
│   ├── themes/              # 可切换主题（含 knit 主题）
│   └── public/              # web 根：admin/ 后台静态、shop/ 商城 SPA（由包发布）
├── admin/                   # 后台管理端（Vue 3 + Element Plus + Vite）
├── language-pack/           # 语言包 PO 单一源（编译成 JSON 供三端取词）
├── deploy/                  # nginx / systemd 参考配置
├── scripts/                 # 构建、发布、i18n、预览图生成等工具脚本
├── tools/                   # 运维小工具
└── docs/                    # 架构、边界、契约、接口与验收记录
```

**不在本仓库的东西**（各自独立分发，不要在这里找）：

| 目录 | 是什么 | 怎么拿 |
| --- | --- | --- |
| `backend/modules/mall` | 商城业务包（13 个模块 + 迁移） | `tllos-module-mall-*.zip` |
| `pc/` | 商城前台 SPA 源码 | 随商城业务包 |
| `merchant/` | 商家端前端 | 随商城业务包 |
| `pattern-shop/` | 花型生成器（私有） | 不公开 |
| `_platform-views/` | 多租户平台层（私有） | 不公开 |

### 业务包：商城是怎么装进来的

商城不是主仓的一部分，而是一个**可整包装卸的业务包**：13 个模块 + 34 个迁移 + 前台 SPA，打成一个 zip。

```bash
php artisan module:bundle inspect tllos-module-mall-1.1.1.zip   # 只预检
php artisan module:bundle install tllos-module-mall-1.1.1.zip   # 装：模块 + 迁移 + public/shop
php artisan module:bundle list                                 # 看装了哪些包
php artisan module:bundle remove mall                          # 卸：删代码与静态，数据表保留
```

装卸细节、迁移去重规则、空 CMS 验收记录见 [`docs/模块包机制.md`](docs/模块包机制.md)。


---

## 五、快速开始

环境要求：PHP ≥ 8.2（含 pdo_mysql、mbstring、gd、zip）、MySQL/MariaDB ≥ 10.5、Node ≥ 18、Composer、nginx。

```bash
# 1. 后端
cd backend
composer install
cp .env.example .env
php artisan key:generate
# 编辑 .env：DB_DATABASE / DB_USERNAME / DB_PASSWORD / APP_URL（库先建好，可以是空库）

# 2. 一条命令装站点：自检环境 → 建表 → 建管理员 → 同步菜单 → 写基础配置
php artisan tllos:install --site-name="我的站点"
# 会打印一次初始密码，记下来；忘了用 php artisan tllos:passwd admin 重置

php artisan storage:link

# 3. 后台管理端（产物落到 backend/public/admin）
cd ../admin
npm install
npm run build

# 4. 装商城（可选）——一条命令装 13 个模块 + 迁移 + 前台
cd ../backend
php artisan module:bundle install ../dist/tllos-module-mall-1.1.1.zip
# 只想改商城前台源码时再构建：cd ../pc && npm install && npm run build（产物覆盖 public/shop）
```

`tllos:install` 是可重复执行的：库里已有数据会跳过建表、已有管理员会跳过建账号、已有站点名不会被覆盖，可以放心二次运行。

> 关于表结构：这套系统的表一部分来自长期演进（生产库 170 张表，migrations 只覆盖 60 多张），所以空库安装走的是 `backend/database/schema/base.sql` 结构基线 + 之后再补跑 migrations。基线不进业务数据，只有结构。新增结构改动一律写 migrations，不要再改基线。

nginx 两条关键规则（商城搬进 `/shop` 之后必须这样，否则 `/shop/` 会绕过入口门）：

```nginx
location / { try_files $uri @laravel; }
location ^~ /shop/assets/ { try_files $uri =404; }
location = /shop { fastcgi_pass 127.0.0.1:9000; include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php; }
location ^~ /shop/ { fastcgi_pass 127.0.0.1:9000; include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php; }
location @laravel { fastcgi_pass 127.0.0.1:9000; include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/index.php; }
```

访问：前台 `/`、后台 `/admin/`、商城 `/shop/`。

---

## 六、常用命令

| 命令 | 作用 |
| --- | --- |
| `php artisan tllos:install [--site-name=] [--admin=] [--password=]` | 安装站点：环境自检 → 结构基线/迁移 → 建管理员 → 同步菜单 → 基础配置；幂等 |
| `php artisan tllos:passwd <用户名> [--password=]` | 重置后台管理员密码（不带参数则随机生成并打印一次） |
| `php artisan core:audit` | 扫描内核目录，报告是否越界读了商城表 / 用了商城模块；`--strict` 非零退出 |
| `php artisan patterns:sync` | 补齐花型字段定义并把 `products.specs` 回填进字段系统 |
| `php artisan patterns:sync --check` | 只校验两边是否一致，不一致退出码 1（可挂 CI） |
| `php artisan menu:sync-platform [--dry] [--prune]` | 按模块清单同步后台菜单 |

---

## 七、为什么选它

**上手是点选，不是写代码**

- 后台新建内容类型（产品、案例、教程、公告……），不用改一行代码
- 字段在后台加：数字、单行、多行、下拉、布尔、日期；还有**可计算字段**——填个公式就能算，不用写程序
- 写文章用区块编辑器，像搭积木，所见即所得
- 菜单、轮播、小工具、页面装修全是后台可视化配置

**装站一条命令，坏了有体检**

- `php artisan tllos:install` 空库直接到可用，密码忘了 `tllos:passwd` 重置
- `php artisan tllos:doctor` 一次检查 PHP、目录权限、磁盘、数据库、迁移、缓存、调度、队列
- `php artisan tllos:backup` / `tllos:restore` 备份与恢复，带 manifest 校验

**业务能整包装卸，不留残渣**

- 商城是一整包（13 个模块），后台一个开关装卸，不用逐个点
- 卸掉后内容站完整可用，数据库里不留半截功能
- 内核不许依赖业务模块——`php artisan core:audit` 每次都能验，`--strict` 可直接拦发布

**改版不动逻辑**

- 主题放在 `themes/{name}/`，模板层级覆盖 18 类页面，只决定长相
- 主题能在线上传安装，装坏了 `tllos:theme:rollback` 回上一个
- `tllos:theme:scaffold` 生成主题骨架，只包含页头页脚两块可改视图，其余回落内核

**数据是自己的**

- 内容即 API：`/api/v1/posts`、`/api/v1/content-schema`、按字段筛选 `?meta_key=&meta_value=`
- 一份数据只有一个真源：花型参数在字段系统、价格库存在 `products`、标题正文在 `posts`，`patterns:sync --check` 用来验有没有漂
- 权限到动作（caps 粒度），模块停用其菜单自动消失，不留死链

**还没做的，写在明处**

- 升级器 v1.2.1 已补，但只管单实例、逐版本的代码与迁移替换：批量升级、图形化向导未做；库里未被迁移覆盖的表仍靠结构基线兜底
- 多站点（Multisite）、短代码（Shortcode）未做
- 浏览器安装向导未做（命令行安装已可用）
- 模块在线安装未做（主题在线安装已有）
- 英文文档未整理；测试覆盖不均衡，业务模块主要靠接口闭环自测

开源出去别人会照着 README 验，所以这里只写做得到的，不吹。

---

## 八、工程约定（提交前自查）

1. `php artisan core:audit` 必须通过。确实需要在核心里读业务表时，在该行写 `// core-boundary-ok: 理由`。
2. `php artisan patterns:sync --check` 必须 0 条不一致。
3. 改 PHP 后：`php -l` → `php artisan optimize:clear` → `systemctl reload php8.2-fpm`。
4. 部署用原子切换（新目录解压 → `chown` → `mv`），不做原地覆盖。
5. 提交信息写清楚「为什么改」，不是「改了什么」。

---

## 九、开源状态

**当前版本 v1.2.1（2026-12-30）**：[github.com/aliquanhou/TLLOS-CMS](https://github.com/aliquanhou/TLLOS-CMS) · 官网 [tllos.com/cms](https://tllos.com/cms/) · 变更记录见 [CHANGELOG.md](CHANGELOG.md)

v1.2.0 是本仓库的第一版公开发布（2026-12-30）：英文站与页面 SEO、开放接口契约与 SDK、
分享短链与社媒预览卡、金流与邮件通道配置后台，以及 CI 与 Issue/PR 模板。
v1.2.1 补了五步升级器（检查 / 下载 / 计划 / 应用 / 回滚，带快照与失败自动回退）。

已经完成的部分：

- ✅ 内核与商城已解耦，有机器可验的边界门禁
- ✅ 商城可整包停用，停用后内容站完整可用
- ✅ 有安装器：`php artisan tllos:install` 空库实测装出 170 张表 + 管理员 + 117 条菜单，可重复执行
- ✅ 有升级器：`tllos:update` 五步走完（检查 → 下载 → 计划 → 应用 → 回滚），升级前自动快照，写坏或迁移失败自动回退代码

升级到新版本（详见 [deploy/update.md](deploy/update.md)）：

```bash
php artisan tllos:update --check          # 有没有新版，能不能从我这版直接升
php artisan tllos:update --plan           # 会改哪些文件，先看清楚
php artisan tllos:update --apply --force  # 预检 → 快照 → 原子写 → 迁移
php artisan tllos:update --rollback       # 后悔了就按快照退回去
```

仍未完成的部分（写在明处，欢迎补齐）：

- ⚠️ 缺浏览器安装向导（命令行安装已经可用，Web 向导还没做）
- ⚠️ 缺模块市场的在线安装（主题已支持在线装，模块还没）
- ⚠️ 文档以中文为主，英文文档未整理
- ⚠️ 迁移仍有个别表靠 `schema/legacy/*.sql` 结构基线兜底，未做到逐表迁移
- ⚠️ 测试覆盖不均衡：内核边界、字段、筛选有校验命令，业务模块主要靠接口闭环自测
- ⚠️ 本地开发脚本还没做成 `composer setup` 那种一条命令
- ⚠️ 多站点（Multisite）、短代码（Shortcode）未做

贡献指南见 [CONTRIBUTING.md](CONTRIBUTING.md)，安全问题的报告方式见 [SECURITY.md](SECURITY.md)。

## 许可证

- **代码**：[GNU AGPL-3.0](LICENSE)（`AGPL-3.0-only`）。
  你可以自由使用、修改、分发，包括商用；但如果把它作为网络服务对外提供，
  **必须把你的修改版源码同样以 AGPL-3.0 开放**（这就是选它而不是 MIT 的原因：
  防止有人拿这套系统做成闭源 SaaS 抢生意而不回馈）。
- **内容资产**（花型 BMP、图库、素材、示例文案）：不在 AGPL 授权范围，
  见 [LICENSE-ASSETS.md](LICENSE-ASSETS.md)。购买花型得到的是生产使用权，不是代码许可。
- **商标**：「TLLOS」名称与标识不随代码授权，见 [TRADEMARK.md](TRADEMARK.md)。

> 本系统为独立实现，不含任何第三方 CMS 的代码。

