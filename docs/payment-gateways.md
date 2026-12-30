# 金流通道配置（后台）

后台 → 设置 → 金流通道（`/setting/payment-gateways`）

## 它是什么

给「钱从哪进来」做一处集中配置：每家通道一张卡，字段按通道声明，填完可自检，填全才能开启。

| 通道 | code | 区域 | 状态 | 说明 |
|---|---|---|---|---|
| Stripe | `stripe` | GLOBAL | 配置已就绪，**适配器待接入** | 海外信用卡，主力 |
| PayPal | `paypal` | GLOBAL | 配置已就绪，**适配器待接入** | 海外客户接受度高 |
| 支付宝 | `alipay` | CN | 已接通（网页/APP） | 现网在用 |
| 微信支付 | `wechat` | CN | 已接通（JSAPI/APP） | 现网在用 |
| 银行转账/电汇 | `bank_transfer` | GLOBAL | 配置项，人工确认到账 | 大额（>$5,000）首选 |

「适配器待接入」= 能存密钥、能自检凭据，但真正下单收款还需要写适配器。界面上如实标注，不假装可用。

## 三条硬规矩

1. **密钥只写不读**：任何接口都不回明文，列表只给「已配置 + 尾 4 位」。财务、客服角色同样看不到。
2. **留空 = 不修改**：只想改币种或模式时，密钥框留空保存，不会把已填密钥清掉。回传掩码串（`••••1234`）同样视为不改。
3. **填全才能开启**：必填项缺失时「启用」返回 422 并列出缺哪几项——不能把钱路敞开却收不到钱。

## 落库形态

`pay_configs.config`（JSON 文本）。密钥字段落库前过 `SecretBox`：

```
"secret_key": "enc:v1:<Laravel ciphertext>"
```

历史明文（现网 alipay / wechat 两条）继续可读：读口统一走 `SecretBox::openConfig()`，
新写的一律封箱。换过 `APP_KEY` 后旧密文解不开会返回空串——**换 key 前先重新填一次密钥**。

## 接口

| 方法 | 路径 | 作用 |
|---|---|---|
| GET | `/api/v1/admin/payment-gateways` | 通道列表 + 字段定义 + 脱敏值 |
| PUT | `/api/v1/admin/payment-gateways/{code}` | 保存（留空/掩码=不改） |
| POST | `/api/v1/admin/payment-gateways/{code}/test` | 连通性自检（不建单、不扣款、不改配置） |
| POST | `/api/v1/admin/payment-gateways/{code}/toggle` | 启停（开启前校验必填） |

自检实现：

- `stripe`：`GET /v1/balance`，顺带核对 `sk_live_`/`sk_test_` 与模式是否一致，检查 webhook secret；
- `paypal`：`POST /v1/oauth2/token`（basic auth），沙箱/生产分别打对应域名；
- `alipay`：本地 openssl 解析私钥与平台公钥（不联网，避免误触发风控）；
- `wechat`：APIv3 密钥 32 位、私钥 PEM 头、证书序列号三项本地校验；
- `bank_transfer`：字段齐全即可，到账人工确认。

## 本地验收

```powershell
& 'D:\phpstudy_pro\Extensions\php\php8.2.9nts\php.exe' -d extension=pdo_sqlite -d extension=sqlite3 'D:\tllos-hmi-test\test7.php'
```

覆盖 36 项：通道补齐、脱敏、封箱、空值与掩码不覆盖、非法下拉值丢弃、开启前置校验、自检四种分支、明文老数据兼容、封箱后老代码解出原文、路由注册、响应不含明文密钥。

## 上线步骤（需另行放行后执行）

1. 备份：`tar czf /root/backups/admin-dist-$(date +%Y%m%d-%H%M%S).tgz -C /var/www/tllos/_saas/core/public admin`；同步备份 `modules/mall/Payment`。
2. 上传：`modules/mall/Payment/**`（新增 Support/、Services/Gateway*、Controllers/GatewayConfigController.php，改 Routes/admin.php、Services/PaymentService.php、AlipayAppService.php、Controllers/AdminCashierController.php）+ `core/public/admin/**`（新 dist）。
3. `chown -R www-data:www-data`，删 `bootstrap/cache/routes-*.php`、`config.php`。
4. 菜单：
   ```php
   DB::table('admin_menus')->updateOrInsert(
       ['path' => '/setting/payment-gateways'],
       ['parent_id' => 189, 'name' => '金流通道', 'sort' => 55, 'status' => 1]
   );
   ```
5. 验证：`GET /api/v1/admin/payment-gateways` 返回 5 条；stripe/paypal 首次进入自动补行且为「未启用」；`alipay`/`wechat` 原有密钥仍显示「已配置」。

## 还没做的（别误会成能收款）

- Stripe / PayPal 的**下单、回调、退款适配器**未写。现在填完密钥只能自检，不能收款。
- 收银台前端（`PaymentController` 的 pay_type 分支）仍只有微信/支付宝两条。
- 汇率与多币种结算未做。

下一步顺序建议：先接 Stripe Checkout（一次性付款 + webhook 回调入账），验完再考虑 PayPal。
