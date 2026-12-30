# tllos.com 企业邮箱配置（后台已就绪，你填三处）

> 结论先说：**tllos.com 的企业邮箱其实已经开通了** —— DNS 的 MX 记录指向腾讯企业邮
> （`mxbiz1.qq.com` 优先级 5、`mxbiz2.qq.com` 优先级 10），说明域名已绑定、**收信是通的**。
> 缺的是三样：域名的 **SPF / DKIM / DMARC** 三条记录（现在一条都没有），
> 以及后台里发信账号还在用个人邮箱 `fu-duoduo@foxmail.com`。
> 不改这两处，你用 `@tllos.com` 名义发出去的信容易被判垃圾、退信，或者干脆进对方"推广"箱。

---

## 一、实测现状（2026-12-30，本机 + 生产服务器双向核对）

| 项目 | 实测结果 | 含义 |
|---|---|---|
| MX | `mxbiz1.qq.com (5)`、`mxbiz2.qq.com (10)` | 腾讯企业邮已开通，**tllos.com 的来信能收到** |
| SPF | 无（`tllos.com` 的 TXT 只有一条 `google-site-verification=...`） | 没有声明"谁有权用这个域名发信" |
| DKIM | 无 | 发出去的信没有签名，Gmail/Outlook 容易判可疑 |
| DMARC | 无 | 没有策略声明，被冒名发信时无保护 |
| CMS 现有发信配置 | `smtp.qq.com:465` / `fu-duoduo@foxmail.com` / SSL / 授权码已填 | 能用，但发件人是**个人 QQ 邮箱**，不是 `@tllos.com` |

---

## 二、我在后台做了什么（本地已完成、待你放行部署）

1. **域名邮箱体检卡片**（设置 → 邮件配置，主卡片下方）
   - 输入域名（默认从发件地址自动带出 `tllos.com`），点一次就查 MX / SPF / DKIM / DMARC 四条
   - 每条给「正常 / 待优化 / 缺失 / 未知」+ 当前实际值 + 该怎么改
   - 顶部一个总结论，DNS 查询失败时返回"未知"而不是报错崩页面
   - 只读查询，不改任何配置、不发信
2. **服务商预设补到 5 家**：腾讯企业邮 / 阿里企业邮 / **网易企业邮**（`smtp.qiye.163.com`）/ QQ 邮箱 / 163 邮箱
3. **授权码同样封箱**：`mail.password` 落库为 `enc:v1:` 密文，读出来在内存里是明文；历史明文照旧可读；**留空 = 不改**
4. **腾讯企业邮记录模板**：体检卡片里可展开一张表（MX / SPF / DMARC / DKIM 五行），照着往域名服务商抄；DKIM 那一行明确写"由腾讯后台生成，我不凭记忆替你编数值"
5. 验收：本地 `test8.php` **19/19 全过**（封箱、明文兼容、空值不覆盖、DNS 四项结构、非法域名拒绝、路由、show 不回明文、三家预设齐全）

---

## 三、你要填的三处（按顺序做，半小时内能完）

### 第 1 处：腾讯企业邮后台——开账号、拿"客户端专用密码"

登录 [exmail.qq.com](https://exmail.qq.com)（管理员）→ 组织架构 → 成员与部门：
- 确认有 `service@tllos.com`（或 `billing@tllos.com`）这个成员；
- 进「设置 → 客户端设置」，确认 **IMAP/SMTP 服务已开启**；
- 在该成员的「客户端专用密码」里生成一个密码，**复制下来**（形如 `abcdwxyzefghijkl`，只显示一次）。

> 注意：这个专用密码不是邮箱登录密码。用登录密码去连 SMTP 会报 535。

### 第 2 处：域名服务商——加三条 DNS 记录

先确认 tllos.com 的 DNS 托管在哪（阿里云/腾讯云/Cloudflare 都可能，看 NS 记录）。

| 类型 | 主机记录 | 记录值 | 说明 |
|---|---|---|---|
| TXT | `@` | `v=spf1 include:spf.mail.qq.com ~all` | 发信授权。腾讯企业邮和 QQ 邮箱共用这一条，加一条即可 |
| TXT | `_dmarc` | `v=DMARC1; p=none; rua=mailto:dmarc@tllos.com` | 先只观察不拦截，攒够报告再收紧 |
| TXT | 腾讯后台给的 selector | 腾讯后台给的 DKIM 公钥 | 腾讯企业邮后台 → 域名管理 → DKIM，点生成后原样复制 |

DKIM 的 selector 和公钥**必须从腾讯后台复制**，不同账号生成的不一样。
MX 记录已经有了，不要动、不要重复添加。

### 第 3 处：CMS 后台——设置 → 邮件配置

| 字段 | 填什么 |
|---|---|
| 启用 | 打开 |
| 快速填充 | 点「腾讯企业邮」 |
| SMTP 服务器 | `smtp.exmail.qq.com`（预设会自动填） |
| 端口 | `465` |
| 加密 | `ssl` |
| 发件邮箱 | `service@tllos.com` |
| 发件人名称 | `TLLOS` 或 `TLLOS 花型库` |
| 授权码 | 第 1 步拿到的**客户端专用密码** |

保存后：
1. 在「域名邮箱体检」卡片点「检查这四条记录」→ 四条都变"正常"才算 DNS 生效（MX 通常 10 分钟~2 小时，最长 24 小时）；
2. 点「发送测试邮件」，发到自己常用邮箱，去垃圾箱也看一眼。

---

## 四、两个坑，先说清楚

1. **换发件人会让老配置失效一半**：现在 `from_address` 是 `fu-duoduo@foxmail.com`，改成 `service@tllos.com` 后，之前用 QQ 邮箱发出去的历史邮件不受影响，但**授权码必须换成企业邮的专用密码**，两者不通用。
2. **SPF 别写两条**：一个域名只能有一条 SPF，如果以后还要用 QQ 邮箱代发，就保持 `include:spf.mail.qq.com` 这一条（两者共用），不要新增第二条，两条 SPF 等于没有 SPF。

---

## 五、这次改动涉及文件（本地，未部署）

| 文件 | 动作 |
|---|---|
| `backend/app/Modules/SystemConfig/Services/MailDnsService.php` | 新建：MX/SPF/DKIM/DMARC 只读体检 |
| `backend/app/Modules/SystemConfig/Services/MailSettingService.php` | 改：password 走 `SecretBox` 封箱/解箱 |
| `backend/app/Modules/SystemConfig/Controllers/MailConfigController.php` | 改：注入 DNS 服务、加网易预设、加 `dnsCheck` |
| `backend/app/Modules/SystemConfig/Routes/admin.php` | 改：加 `GET mail-config/dns` |
| `admin/src/views/system/mail-config.vue` | 改：体检卡片 + 腾讯记录模板 + 样式 |
| `admin/dist/assets/mail-config-D26WmUTb.js` | 重新构建产物 |
| 测试 | `D:\tllos-hmi-test\test8.php`（19 项全过） |
