-- TLLOS 结构基线 · 商城业务包
-- 来源：生产库 tenant_shop 的 mysqldump --no-data（2026-12-30 抓取），本文件 49 张表。
-- 规则：只收「确实没有 create 迁移」的表；逐条 CREATE TABLE IF NOT EXISTS，可重复执行。
--       已有 create 迁移的表不在本文件重复定义，否则会与它们之后的 ALTER 迁移撞车。

-- after_sale_logs
CREATE TABLE IF NOT EXISTS `after_sale_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `after_sale_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `action` varchar(50) DEFAULT NULL,
  `admin_id` bigint(20) NOT NULL DEFAULT 0 COMMENT '操作管理员',
  `content` text DEFAULT NULL,
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `operator_type` varchar(20) DEFAULT NULL,
  `operator_id` bigint(20) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- after_sales
CREATE TABLE IF NOT EXISTS `after_sales` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- bargain_records
CREATE TABLE IF NOT EXISTS `bargain_records` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `bargain_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '砍价活动ID',
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `goods_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '商品ID',
  `current_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '当前价格',
  `target_price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '目标价格',
  `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '状态 0进行中 1成功 2失败',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bargain_id` (`bargain_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='砍价记录';

-- bargains
CREATE TABLE IF NOT EXISTS `bargains` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `goods_id` bigint(20) DEFAULT 0,
  `title` varchar(255) DEFAULT '',
  `bargain_price` decimal(10,2) DEFAULT 0.00,
  `status` tinyint(4) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- channel_settings
CREATE TABLE IF NOT EXISTS `channel_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `channel` varchar(50) NOT NULL DEFAULT '' COMMENT '渠道标识',
  `key` varchar(100) NOT NULL DEFAULT '' COMMENT '配置键',
  `value` text DEFAULT NULL COMMENT '配置值',
  `name` varchar(100) DEFAULT NULL COMMENT '配置名称',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- coupon_users
CREATE TABLE IF NOT EXISTS `coupon_users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `coupon_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `order_id` bigint(20) unsigned DEFAULT NULL,
  `status` tinyint(4) DEFAULT 0 COMMENT '0未使用 1已使用 2已过期',
  `used_at` timestamp NULL DEFAULT NULL,
  `expired_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `coupon_id` (`coupon_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- delivery_types
CREATE TABLE IF NOT EXISTS `delivery_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sort` int(11) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '配送方式名',
  `type` varchar(20) NOT NULL DEFAULT 'express' COMMENT '类型',
  `fee` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '运费',
  `free_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '满额免运费',
  `icon` varchar(255) NOT NULL DEFAULT '' COMMENT '图标',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '1启用0停用',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- distribute_agents
CREATE TABLE IF NOT EXISTS `distribute_agents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `level_id` bigint(20) unsigned DEFAULT 0,
  `parent_id` bigint(20) unsigned DEFAULT 0,
  `real_name` varchar(100) DEFAULT '',
  `mobile` varchar(20) DEFAULT '',
  `path` varchar(500) DEFAULT NULL,
  `total_commission` decimal(12,2) DEFAULT 0.00,
  `available_commission` decimal(12,2) DEFAULT 0.00,
  `frozen_commission` decimal(12,2) DEFAULT 0.00,
  `total_orders` int(11) DEFAULT 0,
  `total_teams` int(11) DEFAULT 0,
  `total_income` decimal(12,2) DEFAULT 0.00,
  `status` tinyint(4) DEFAULT 1,
  `applied_at` timestamp NULL DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `audit_at` timestamp NULL DEFAULT NULL COMMENT '审核时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`),
  KEY `parent_id` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- distribute_goods
CREATE TABLE IF NOT EXISTS `distribute_goods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `product_name` varchar(200) DEFAULT '',
  `sort` int(11) DEFAULT 0,
  `is_distribute` tinyint(4) DEFAULT 0,
  `commission_type` tinyint(4) DEFAULT 1 COMMENT '1比例 2固定金额',
  `commission_rate` decimal(5,2) DEFAULT 0.00,
  `commission_amount` decimal(12,2) DEFAULT 0.00,
  `status` tinyint(4) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `product_id` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- distribute_levels
CREATE TABLE IF NOT EXISTS `distribute_levels` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `level` int(11) DEFAULT 0,
  `name` varchar(100) DEFAULT '',
  `status` tinyint(4) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `commission_rate` decimal(5,2) DEFAULT 0.00,
  `self_rate` decimal(5,2) DEFAULT 0.00,
  `first_rate` decimal(5,2) DEFAULT 0.00,
  `second_rate` decimal(5,2) DEFAULT 0.00,
  `third_rate` decimal(5,2) DEFAULT 0.00,
  `upgrade_orders` int(11) DEFAULT 0,
  `upgrade_amount` decimal(12,2) DEFAULT 0.00,
  `sort` int(11) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- distribute_orders
CREATE TABLE IF NOT EXISTS `distribute_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) DEFAULT 0,
  `agent_id` bigint(20) DEFAULT 0,
  `level_id` bigint(20) DEFAULT 0,
  `order_id` bigint(20) DEFAULT 0,
  `order_no` varchar(50) DEFAULT '',
  `commission` decimal(10,2) DEFAULT 0.00,
  `status` tinyint(4) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `goods_amount` decimal(12,2) DEFAULT 0.00,
  `commission_rate` decimal(5,2) DEFAULT 0.00,
  `settled_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- distribute_settings
CREATE TABLE IF NOT EXISTS `distribute_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(100) DEFAULT NULL,
  `value` text DEFAULT NULL,
  `setting_key` varchar(100) DEFAULT '',
  `setting_value` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- distribution_applies
CREATE TABLE IF NOT EXISTS `distribution_applies` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `mobile` varchar(20) NOT NULL DEFAULT '' COMMENT '手机号',
  `user_name` varchar(50) DEFAULT NULL COMMENT '用户姓名',
  `wechat` varchar(50) DEFAULT NULL COMMENT '微信号',
  `reason` text DEFAULT NULL COMMENT '申请理由',
  `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '状态 0待审核 1通过 2拒绝',
  `refuse_reason` varchar(255) DEFAULT NULL COMMENT '拒绝原因',
  `audit_time` timestamp NULL DEFAULT NULL COMMENT '审核时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- download_logs
CREATE TABLE IF NOT EXISTS `download_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '下载会员ID',
  `account` varchar(64) NOT NULL DEFAULT '' COMMENT '下单账号(手机/邮箱)',
  `order_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `order_no` varchar(40) NOT NULL DEFAULT '' COMMENT '订单号',
  `product_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `product_name` varchar(200) NOT NULL DEFAULT '',
  `file_name` varchar(200) NOT NULL DEFAULT '' COMMENT '交付文件名',
  `file_size` int(10) unsigned NOT NULL DEFAULT 0 COMMENT '字节',
  `ip` varchar(64) NOT NULL DEFAULT '',
  `ua` varchar(255) NOT NULL DEFAULT '',
  `source` varchar(20) NOT NULL DEFAULT 'web',
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_no` (`order_no`),
  KEY `idx_user` (`user_id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='下载凭证（每次下载一条）';

-- express_templates
CREATE TABLE IF NOT EXISTS `express_templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '模板名称',
  `type` tinyint(4) NOT NULL DEFAULT 1 COMMENT '计费方式 1按件 2按重量 3按体积',
  `first_fee` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '首费',
  `continue_fee` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '续费',
  `first_unit` decimal(10,2) NOT NULL DEFAULT 1.00 COMMENT '首重/首件',
  `continue_unit` decimal(10,2) NOT NULL DEFAULT 1.00 COMMENT '续重/续件',
  `region_rules` text DEFAULT NULL COMMENT '地区规则',
  `free_rules` text DEFAULT NULL COMMENT '包邮规则',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- goods_collects
CREATE TABLE IF NOT EXISTS `goods_collects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `goods_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_user_goods` (`user_id`,`goods_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- goods_sku
CREATE TABLE IF NOT EXISTS `goods_sku` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `product_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `sku_name` varchar(255) DEFAULT NULL,
  `price` decimal(10,2) DEFAULT 0.00,
  `stock` int(11) DEFAULT 0,
  `sales` int(11) DEFAULT 0,
  `image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- invoices
CREATE TABLE IF NOT EXISTS `invoices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_no` varchar(50) NOT NULL DEFAULT '',
  `order_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `order_no` varchar(50) NOT NULL DEFAULT '',
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `type` tinyint(4) NOT NULL DEFAULT 0,
  `title` varchar(200) NOT NULL DEFAULT '',
  `tax_no` varchar(50) DEFAULT NULL,
  `company_address` varchar(255) DEFAULT NULL,
  `company_phone` varchar(30) DEFAULT NULL,
  `bank_name` varchar(100) DEFAULT NULL,
  `bank_account` varchar(50) DEFAULT NULL,
  `email` varchar(100) NOT NULL DEFAULT '',
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '0待开具 1已开具 2已拒绝',
  `invoice_url` varchar(255) DEFAULT NULL,
  `remark` varchar(255) DEFAULT NULL,
  `issued_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `invoice_no` (`invoice_no`),
  KEY `order_id` (`order_id`),
  KEY `user_id` (`user_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- logistics_configs
CREATE TABLE IF NOT EXISTS `logistics_configs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '物流名称',
  `code` varchar(50) NOT NULL DEFAULT '' COMMENT '物流编码',
  `config` text DEFAULT NULL COMMENT '配置内容',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '1启用0停用',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- materials
CREATE TABLE IF NOT EXISTS `materials` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- merchant_account_logs
CREATE TABLE IF NOT EXISTS `merchant_account_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `merchant_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `type` tinyint(4) NOT NULL DEFAULT 0,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `before_balance` decimal(12,2) DEFAULT 0.00,
  `after_balance` decimal(12,2) DEFAULT 0.00,
  `remark` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `merchant_id` (`merchant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- merchant_audit_logs
CREATE TABLE IF NOT EXISTS `merchant_audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `merchant_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `admin_id` int(11) DEFAULT NULL,
  `action` varchar(50) DEFAULT NULL,
  `before_status` tinyint(4) DEFAULT NULL,
  `after_status` tinyint(4) DEFAULT NULL,
  `remark` varchar(255) DEFAULT NULL,
  `content` text DEFAULT NULL,
  `operator_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_merchant` (`merchant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- merchant_level_logs
CREATE TABLE IF NOT EXISTS `merchant_level_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- merchant_levels
CREATE TABLE IF NOT EXISTS `merchant_levels` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sort` int(11) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '等级名称',
  `description` varchar(500) DEFAULT NULL COMMENT '描述',
  `commission_rate` decimal(5,2) NOT NULL DEFAULT 0.00 COMMENT '佣金比例(%)',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态 1启用 0禁用',
  `benefits` varchar(500) NOT NULL DEFAULT '' COMMENT '权益说明',
  `upgrade_conditions` varchar(500) NOT NULL DEFAULT '' COMMENT '升级条件',
  `min_gmv` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT '最低成交额',
  `min_orders` int(11) NOT NULL DEFAULT 0 COMMENT '最低订单数',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- merchant_notifications
CREATE TABLE IF NOT EXISTS `merchant_notifications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `merchant_id` int(11) DEFAULT NULL,
  `type` varchar(30) NOT NULL DEFAULT '' COMMENT '通知类型',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `title` varchar(150) DEFAULT NULL,
  `content` text DEFAULT NULL,
  `is_read` tinyint(4) NOT NULL DEFAULT 0 COMMENT '是否已读',
  `read_at` timestamp NULL DEFAULT NULL COMMENT '阅读时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- merchant_reject_templates
CREATE TABLE IF NOT EXISTS `merchant_reject_templates` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '模板名称',
  `content` text DEFAULT NULL COMMENT '拒绝原因内容',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态 1启用 0禁用',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- merchant_withdraws
CREATE TABLE IF NOT EXISTS `merchant_withdraws` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `merchant_id` bigint(20) DEFAULT 0,
  `merchant_name` varchar(100) NOT NULL DEFAULT '' COMMENT '商户名称',
  `amount` decimal(10,2) DEFAULT 0.00,
  `bank_holder` varchar(50) NOT NULL DEFAULT '' COMMENT '开户人',
  `status` tinyint(4) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `bank_name` varchar(100) NOT NULL DEFAULT '' COMMENT '开户行',
  `bank_account` varchar(64) NOT NULL DEFAULT '' COMMENT '银行账号',
  `audit_time` timestamp NULL DEFAULT NULL COMMENT '审核时间',
  `reject_reason` varchar(255) NOT NULL DEFAULT '' COMMENT '拒绝原因',
  `pay_time` timestamp NULL DEFAULT NULL COMMENT '打款时间',
  `pay_no` varchar(64) NOT NULL DEFAULT '' COMMENT '打款流水号',
  `admin_id` bigint(20) NOT NULL DEFAULT 0 COMMENT '操作管理员',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- order_after_sales
CREATE TABLE IF NOT EXISTS `order_after_sales` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `status` tinyint(4) DEFAULT 0,
  `order_id` bigint(20) DEFAULT 0,
  `order_no` varchar(50) DEFAULT '',
  `order_item_id` bigint(20) DEFAULT 0,
  `user_id` bigint(20) DEFAULT 0,
  `merchant_id` bigint(20) DEFAULT 0,
  `type` tinyint(4) DEFAULT 0,
  `reason` varchar(200) DEFAULT '',
  `description` text DEFAULT NULL,
  `images` text DEFAULT NULL,
  `refund_amount` decimal(10,2) DEFAULT 0.00,
  `audit_remark` varchar(500) DEFAULT '',
  `audit_at` timestamp NULL DEFAULT NULL,
  `refund_time` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `receive_time` timestamp NULL DEFAULT NULL,
  `return_express_company` varchar(50) DEFAULT '',
  `return_express_no` varchar(100) DEFAULT '',
  `return_ship_time` timestamp NULL DEFAULT NULL,
  `amount` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- order_goods
CREATE TABLE IF NOT EXISTS `order_goods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- order_paid_events
CREATE TABLE IF NOT EXISTS `order_paid_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_id` bigint(20) unsigned NOT NULL,
  `order_no` varchar(40) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `pay_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `pay_type` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- order_settings
CREATE TABLE IF NOT EXISTS `order_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `key` varchar(100) NOT NULL DEFAULT '' COMMENT '配置键',
  `value` text DEFAULT NULL COMMENT '配置值',
  `name` varchar(100) DEFAULT NULL COMMENT '配置名称',
  `type` varchar(50) DEFAULT 'string' COMMENT '值类型',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- pay_configs
CREATE TABLE IF NOT EXISTS `pay_configs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(50) NOT NULL DEFAULT '',
  `name` varchar(100) NOT NULL DEFAULT '',
  `icon` varchar(255) DEFAULT NULL,
  `config` text DEFAULT NULL COMMENT 'JSON配置',
  `sort` int(11) DEFAULT 0,
  `status` tinyint(4) DEFAULT 1 COMMENT '1启用 0禁用',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- pay_scenes
CREATE TABLE IF NOT EXISTS `pay_scenes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '场景名称',
  `code` varchar(50) NOT NULL DEFAULT '',
  `wechat_enabled` tinyint(4) NOT NULL DEFAULT 1,
  `alipay_enabled` tinyint(4) NOT NULL DEFAULT 1,
  `balance_enabled` tinyint(4) NOT NULL DEFAULT 1,
  `icon` varchar(255) DEFAULT NULL COMMENT '图标',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- product_categorys
CREATE TABLE IF NOT EXISTS `product_categorys` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- product_types
CREATE TABLE IF NOT EXISTS `product_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '',
  `sort` int(11) DEFAULT 0,
  `status` tinyint(4) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- pt_opens
CREATE TABLE IF NOT EXISTS `pt_opens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- refunds
CREATE TABLE IF NOT EXISTS `refunds` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `refund_no` varchar(50) NOT NULL DEFAULT '',
  `order_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `order_no` varchar(50) NOT NULL DEFAULT '',
  `merchant_id` bigint(20) unsigned DEFAULT 0,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `refund_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `reason` varchar(255) DEFAULT NULL,
  `status` tinyint(4) NOT NULL DEFAULT 0 COMMENT '0待审核 1已通过 2已拒绝 3已退款',
  `audit_time` timestamp NULL DEFAULT NULL,
  `refund_time` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `refund_no` (`refund_no`),
  KEY `order_id` (`order_id`),
  KEY `merchant_id` (`merchant_id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- seckill_goods
CREATE TABLE IF NOT EXISTS `seckill_goods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- settlement_records
CREATE TABLE IF NOT EXISTS `settlement_records` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- shop_admins
CREATE TABLE IF NOT EXISTS `shop_admins` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `username` varchar(100) NOT NULL DEFAULT '' COMMENT '用户名',
  `password` varchar(255) NOT NULL DEFAULT '' COMMENT '密码',
  `nickname` varchar(100) DEFAULT NULL COMMENT '昵称',
  `role_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '角色ID',
  `dept_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '部门ID',
  `job_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '岗位ID',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  `shop_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '店铺ID',
  `mobile` varchar(20) DEFAULT NULL COMMENT '手机号',
  `last_login_at` timestamp NULL DEFAULT NULL COMMENT '最后登录时间',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- shop_categories
CREATE TABLE IF NOT EXISTS `shop_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) DEFAULT NULL,
  `parent_id` int(11) NOT NULL DEFAULT 0,
  `icon` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `sort` int(11) NOT NULL DEFAULT 0,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- shop_depts
CREATE TABLE IF NOT EXISTS `shop_depts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `shop_id` bigint(20) NOT NULL DEFAULT 0 COMMENT '店铺ID',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '部门名称',
  `parent_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '父级ID',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- shop_jobs
CREATE TABLE IF NOT EXISTS `shop_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `shop_id` bigint(20) NOT NULL DEFAULT 0 COMMENT '店铺ID',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '岗位名称',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- shop_menus
CREATE TABLE IF NOT EXISTS `shop_menus` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '菜单名称',
  `path` varchar(255) DEFAULT NULL COMMENT '路由路径',
  `icon` varchar(100) DEFAULT NULL COMMENT '图标',
  `parent_id` int(11) NOT NULL DEFAULT 0 COMMENT '父级ID',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态 1启用 0禁用',
  `type` varchar(20) NOT NULL DEFAULT 'shop' COMMENT '类型 shop商家 platform平台',
  `permission` varchar(100) DEFAULT NULL COMMENT '权限标识',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- shop_roles
CREATE TABLE IF NOT EXISTS `shop_roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `shop_id` bigint(20) NOT NULL DEFAULT 0 COMMENT '店铺ID',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '角色名称',
  `code` varchar(100) DEFAULT NULL COMMENT '角色编码',
  `description` text DEFAULT NULL COMMENT '角色描述',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- shops
CREATE TABLE IF NOT EXISTS `shops` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `nickname` varchar(50) DEFAULT NULL,
  `user_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `name` varchar(100) NOT NULL DEFAULT '',
  `logo` varchar(255) DEFAULT NULL,
  `banner` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `category_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `contact_name` varchar(50) NOT NULL DEFAULT '',
  `contact_mobile` varchar(20) DEFAULT NULL,
  `contact_phone` varchar(20) DEFAULT NULL,
  `contact_email` varchar(100) DEFAULT NULL,
  `province_id` int(11) DEFAULT NULL,
  `city_id` int(11) DEFAULT NULL,
  `district_id` int(11) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `frozen` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_income` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_settlement` decimal(12,2) NOT NULL DEFAULT 0.00,
  `product_count` int(11) NOT NULL DEFAULT 0,
  `order_count` int(11) NOT NULL DEFAULT 0,
  `rating` decimal(3,2) NOT NULL DEFAULT 5.00,
  `level` int(11) NOT NULL DEFAULT 1,
  `status` tinyint(4) NOT NULL DEFAULT 1,
  `reject_reason` varchar(255) DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `shops_username_index` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- storage_configs
CREATE TABLE IF NOT EXISTS `storage_configs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) DEFAULT NULL,
  `driver` varchar(50) DEFAULT NULL,
  `config` text DEFAULT NULL,
  `status` tinyint(4) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- storage_settings
CREATE TABLE IF NOT EXISTS `storage_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `key` varchar(100) NOT NULL DEFAULT '' COMMENT '配置键',
  `value` text DEFAULT NULL COMMENT '配置值',
  `name` varchar(100) DEFAULT NULL COMMENT '配置名称',
  `type` varchar(50) DEFAULT 'string' COMMENT '值类型',
  `status` tinyint(4) NOT NULL DEFAULT 1 COMMENT '状态',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- withdraws
CREATE TABLE IF NOT EXISTS `withdraws` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) DEFAULT 0,
  `amount` decimal(10,2) DEFAULT 0.00,
  `actual_amount` decimal(10,2) DEFAULT 0.00,
  `account` varchar(100) NOT NULL DEFAULT '' COMMENT '收款账号',
  `fee` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '手续费',
  `pay_type` varchar(30) NOT NULL DEFAULT 'alipay' COMMENT '打款渠道',
  `pay_no` varchar(64) DEFAULT NULL COMMENT '打款单号',
  `paid_at` timestamp NULL DEFAULT NULL COMMENT '打款时间',
  `audit_remark` varchar(255) DEFAULT NULL COMMENT '审核备注',
  `audit_at` timestamp NULL DEFAULT NULL COMMENT '审核时间',
  `admin_id` bigint(20) NOT NULL DEFAULT 0 COMMENT '处理人',
  `failure_reason` varchar(255) DEFAULT NULL COMMENT '失败原因',
  `retry_count` int(11) NOT NULL DEFAULT 0 COMMENT '重试次数',
  `status` tinyint(4) DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

