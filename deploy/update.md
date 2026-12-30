# 升级器（tllos:update）

五步：**检查 → 下载 → 计划 → 应用 → 回滚**。默认什么都不会动，动手必须显式加 `--apply --force`。

## 常用命令

```bash
php artisan tllos:update --check          # 有没有新版，能不能从当前版本直接升
php artisan tllos:update --download       # 取包 + 验 sha256
php artisan tllos:update --plan           # 与本地树逐文件比对，列「新增/覆盖/不变/删除」
php artisan tllos:update --apply          # 预演：完整走一遍判断，一个字节都不写
php artisan tllos:update --apply --force  # 真升：预检 → 快照 → 解包 → 原子写 → 迁移 → 记账
php artisan tllos:update --rollback       # 回滚到最近一次快照（预演）
php artisan tllos:update --rollback --force
php artisan tllos:update --rollback=1.1.0-to-1.2.0-20261231-021500 --force
```

离线包也能装：`--package=/path/tllos-1.2.0.tar.gz`，不用连清单。

## 包的形状

```
tllos-1.2.0.tar.gz
├── manifest.json          这一版到底改了什么（权威）
├── files/                 要写进安装目录的文件，路径与安装根一致
│   ├── app/…
│   ├── routes/…
│   └── public/admin/…     构建产物照放，站点根不出现源码
└── migrations/            要跑的迁移，文件名必须 2026_12_31_000100_xxx.php
```

`manifest.json`：

| 字段 | 说明 |
|---|---|
| `version` / `released` / `channel` | 版本号、日期、渠道（`stable`/`beta`/`dev`） |
| `min_php` | `>=8.2` 这种写法；不够直接拒装 |
| `requires` | 最低起点版本，低于它要求先升中间版（不许跳级） |
| `files[]` | `{path, sha256, size}`，**写前逐个重算 sha**，不符整批中止 |
| `delete[]` | 这一版删掉的文件；只删点名且确实存在的 |
| `migrations[]` | `{file, sha256}`，拷进 `database/migrations/` 后跑 `migrate --force` |

外层清单（站点上那份）只管「有没有新版、包在哪」：

```json
{"version":"1.2.0","released":"2026-12-31","channel":"stable",
 "url":"https://tllos.com/releases/tllos-1.2.0.tar.gz","sha256":"…","notes":"…"}
```

地址写在后台 setting「更新清单地址」，或命令里 `--manifest=`。

## 永远不碰的东西

包里写了也拒收，整包作废：

- `.env`、`.env.local`（`.env.example` 允许更新）
- `version.json`（升级器自己写）
- `storage/**`、`public/uploads/**`、`public/storage/**`
- `database/database.sqlite`、`.git/**`
- 任何 `*.bak-*`、`*~`、`*.swp`

路径只允许 `a/b/c.php`：绝对路径、盘符、反斜杠、`..`、空段一律拒。

## 失败时会发生什么

1. **预检不过**（PHP 版本、磁盘余量不足三倍包体积 + 50MB、目录不可写、缺 `tar`、库连不上）→ 一个字节都不动。
2. **快照不成**（库 dump 失败或文件拷不动）→ 中止，线上不动。
3. **写到一半出错**（包缺文件、sha 不符、写盘失败）→ 按快照把**代码**自动回滚到升级前，快照留在 `storage/app/updates/snapshots/`。
4. **迁移失败** → 同样自动回滚代码，并提示用 `--rollback=<快照>` 恢复数据库。
5. **升级中途被杀** → 锁文件 `storage/app/updates/update.lock` 写 pid 与时间，30 分钟或进程已死即视为僵锁可接管，不用手工删。

所有动作记在 `storage/app/updates/history.json`：谁升的、从哪到哪、改了几个文件、跑了哪些迁移、快照叫什么。

## 边界（写在明处）

- 只写清单点名的文件，**不整站 tar 覆盖**——40G 的机器上整站打包等于把磁盘吃空。
- 不做多站点/多租户批量升级：一个实例一次。
- 数据库只做「整库 dump + 整库导入」的回滚，不逐条反向迁移。
- 升级包由发布方生成（`files/` 里只放构建产物与源码文件，不放 `vendor/`、`node_modules/`、`storage/`）。
- 回滚默认连库一起回（`--no-db` 可只回代码）。
