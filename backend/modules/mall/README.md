# 商城模块包（tllos-module-mall）

TLLOS 官方业务包。装它，站点多一个 `/shop`；卸它，站点回到纯内容站——13 个模块、1 套迁移、1 个前台 SPA 一起进来、一起走。

## 这个包里有什么

| 目录 | 内容 |
| --- | --- |
| `bundle.json` | 包契约：包 key、版本、模块清单、静态资源清单 |
| `Order/` `Product/` `Payment/` `Refund/` `Cart/` `Pay/` `Finance/` `Marketing/` `Distribute/` `AfterSale/` `Merchant/` `ShopCenter/` `Inventory/` | 13 个业务模块，各自带 `module.json`、`Routes/`、`Controllers/` |
| `migrations/` | 34 个商城表迁移（商品、订单、支付、退款、结算、库存、优惠券…） |
| `public/shop/` | 商城前台 SPA 构建产物，安装后落在站点 `public/shop` |

## 怎么装

```bash
# 整包安装（模块 + 迁移 + 静态资源）
php artisan module:bundle install tllos-module-mall-1.0.0.zip

# 只看包里有什么，不落地
php artisan module:bundle inspect tllos-module-mall-1.0.0.zip

# 已装了哪些包
php artisan module:bundle list

# 整包卸载（模块与静态资源删除，数据表保留）
php artisan module:bundle remove mall
```

后台「系统 → 模块 → 业务包」也可以上传 zip 整包安装/卸载。

## 怎么打包

```bash
php artisan module:bundle pack ../modules/mall --out=dist/tllos-module-mall-1.0.0.zip
```

## 它依赖什么

- 平台侧只需内容内核（`content`）、会员（`user`）、系统（`system`）等基础模块；
- 装之前 `php artisan core:audit` 应当是 0 违规——内核不许反过来 import 商城类；
- 卸载后平台仍然完整可用，这是验收标准，不是承诺。

## 前台源码

`public/shop` 是构建产物。源码在主仓 `pc/`（Vite + Vue3，`base: /shop/`），改完跑 `npm run build` 再发布。

## 许可

Apache-2.0（与主仓一致，最终许可待定）。
