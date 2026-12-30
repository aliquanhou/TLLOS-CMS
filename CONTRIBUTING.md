# 参与 TLLOS 开发

先读 [README.md](README.md) 的「架构分层」和「工程约定」两节，再往下看。

这个工程的底线只有一句：**内容系统是主体，商城是它的一个模块**。任何改动如果让内核依赖了商城，方向就反了。

---

## 一、把项目跑起来

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
# 改 .env：DB_DATABASE / DB_USERNAME / DB_PASSWORD / APP_URL
php artisan tllos:install --site-name="本地开发"
php artisan storage:link
php artisan serve          # 后端在 8000 端口

# 另开两个终端
cd admin && npm install && npm run dev
cd pc    && npm install && npm run dev
```

后台 `/admin/`，商城 `/shop/`，前台 `/`。

如果本地已有数据，不要跑 `tllos:install`（它会跳过已有数据，但没必要），直接用 `php artisan migrate` 补增量。

---

## 二、提交前必须过的四道门

```bash
cd backend
php -l <改过的每个文件>            # 1. 语法
php artisan core:audit             # 2. 内核边界：必须 0 处越界
php artisan patterns:sync --check  # 3. 花型参数一致性：必须 0 条不一致
```

4. 改了前端（`admin/`、`pc/`）必须本地 `npm run build` 通过再提交。

推上去之后 CI 会再跑一遍：`php -l` 全量扫描 + 两端构建；另有「空库安装」冒烟 job
（装一遍 MySQL 空库、跑 `core:audit --strict` 与 `patterns:sync --check`），目前处于观察期，
失败暂不让 PR 变红，稳定后会转成正式门禁。

任何一道门不过，不提 PR。

---

## 三、分层规矩

| 位置 | 允许 | 不允许 |
| --- | --- | --- |
| `app/Core/` | 内容、字段、主题、小工具、钩子、配置、媒体等通用能力 | 直接查任何业务表（`products` / `orders` / `users` …）、引用 `App\Modules\<业务模块>` 的类 |
| `app/Modules/*` | 自己的表、自己的控制器、自己的钩子 | 被 `app/Core/` 反向依赖；跨模块直接改别人的表 |
| `resources/views/` | 服务端渲染的默认主题 | 写业务查询逻辑 |
| `themes/` | 主题各自独立，只依赖内核提供的变量 | 读模块内部实现 |

确实需要在核心里碰业务表时，在同一行写：

```php
// core-boundary-ok: 理由说明为什么必须在这里
```

`core:audit` 会认这行豁免。**豁免要有理由，不是用来消警告的。** 目前全仓这类豁免是 0 条。

模块之间要通信，走 `HookManager::doAction()` / `addAction()`，钩子清单写在各自的 `module.json` 里。例子：商城通过 `content.products.attach` 接管商品详情页的业务数据拼装。

---

## 四、数据库变更

- **新增或修改表结构，一律写 `backend/database/migrations/` 下的迁移文件。**
- `backend/database/schema/base.sql` 是结构基线（装空库时一次性导入），**不要手工改它**。它只在基线本身要整体换代时才重新导出。
- 迁移里不要写 `->after('某列')` 这种依赖物理位置的修饰——生产库的表是历史演进出来的，空库和线上列顺序本来就不一样，写了会在空库里崩（踩过）。
- 迁移要能在**空库**上从零跑通。改完自测一遍：

```bash
mysql -e "drop database if exists tllos_dev_check; create database tllos_dev_check default charset utf8mb4;"
DB_DATABASE=tllos_dev_check php artisan tllos:install --force
```

---

## 五、前端约定

- 后台：Vue 3 + Element Plus + Vite，产物进 `backend/public/admin`。
- 商城前台：Vue 3 SPA，**构建 base 和 router base 都是 `/shop/`**，产物进 `backend/public/shop`。改动 base 会让整站 404。
- 列表页统一瀑布流，卡片比例取窗口友好区间（约 0.75–1.34），图片 `cover` 铺满。
- 花型图是四方连续的，任意裁切都不破图；**不要**为了"完整显示一张图"去改卡片比例。

---

## 六、提交信息

写「为什么改」，不是「改了什么」。中文，第一行不超过 60 字，需要展开就空一行写正文。

好：

```
修复空库安装缺 107 张表的问题

空库只有 migrations 覆盖的 63 张表，admin_menus / settings 都不在，
装出来后台没菜单、配置读不到。改为先导入生产结构基线再补跑 migrations。
```

不好：`update`、`fix bug`、`修改文件`。

---

## 七、文档

改架构、改契约、加边界规则，必须同步 `docs/` 下对应文档。已有的：

- `docs/架构_后端模块化.md` — 三层结构与 `module.json` 契约
- `docs/商城寄生内容系统.md` — 根路径接管、`/shop` 入口门、nginx 规则
- `docs/内核与商城边界审计.md` — 边界门禁与豁免机制
- `docs/花型参数真源收口.md` — 参数唯一真源与回填命令
- `docs/模板层级与主题接管.md` — 前台模板候选链与主题接管
- `docs/空库安装与结构基线.md` — 安装器与结构基线怎么来的

---

## 八、许可证

本仓库代码采用 **GNU AGPL-3.0**（`AGPL-3.0-only`），全文见 [LICENSE](LICENSE)。

- 花型、图库、素材等**内容资产不在 AGPL 范围**，见 [LICENSE-ASSETS.md](LICENSE-ASSETS.md)；
- 「TLLOS」名称与标识不随代码授权，见 [TRADEMARK.md](TRADEMARK.md)。

**贡献即授权**：你向本仓库提交代码，即表示你拥有该代码的版权或已获授权，并同意以 AGPL-3.0 授权给本项目及所有下游使用者；同时同意项目所有者可将你的贡献用于商业授权（如 OEM、白标）。提交前请确认没有引入与 AGPL-3.0 不兼容的第三方代码。

---

## 九、发布前自检

对外发版或推送仓库前，先跑一遍静态自检：

```powershell
pwsh -File scripts/preflight-release.ps1
```

它只读 git 已跟踪的文件，检查六类问题：对外表述、明文凭据、主机信息、不该提交的文件、单文件体积、许可证一致性。有阻断项时退出码为 1，可直接接进流水线。

想让精确比对覆盖真实的服务器地址、历史口令这类值，把它们逐行写进 `.preflight-sensitive.txt`（已 gitignore，格式见 `.preflight-sensitive.example`）。没有这份文件时，脚本只做启发式检查。
