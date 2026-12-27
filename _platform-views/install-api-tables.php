<?php

/**
 * 平台 API 依赖表安装（幂等，重复执行安全）。
 * 用法：php8.2 bin/install-api-tables.php
 */

declare(strict_types=1);

$cfg = require dirname(__DIR__) . '/config.php';
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s', $cfg['db']['host'], $cfg['db']['port'], $cfg['db']['database']);
$pdo = new PDO($dsn, $cfg['db']['user'], $cfg['db']['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$sqls = [
    // 第三方应用（开放平台身份）
    'CREATE TABLE IF NOT EXISTS api_apps (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        app_id VARCHAR(32) NOT NULL,
        app_secret_hash CHAR(64) NOT NULL,
        name VARCHAR(80) NOT NULL,
        owner_id INT UNSIGNED NOT NULL,
        scopes VARCHAR(255) NOT NULL DEFAULT "read",
        quota_per_day INT UNSIGNED NOT NULL DEFAULT 1000,
        status ENUM("active","disabled") NOT NULL DEFAULT "active",
        last_used_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uk_app_id (app_id),
        KEY idx_owner (owner_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

    // 应用每日调用计数（配额）
    'CREATE TABLE IF NOT EXISTS api_app_usage (
        app_id VARCHAR(32) NOT NULL,
        day DATE NOT NULL,
        calls INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (app_id, day)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

    // 事件回调订阅
    'CREATE TABLE IF NOT EXISTS webhook_subscriptions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        owner_id INT UNSIGNED NOT NULL,
        app_id VARCHAR(32) NULL,
        url VARCHAR(500) NOT NULL,
        secret VARCHAR(120) NOT NULL,
        events VARCHAR(500) NOT NULL DEFAULT "*",
        status ENUM("active","paused") NOT NULL DEFAULT "active",
        failure_count INT UNSIGNED NOT NULL DEFAULT 0,
        last_delivery_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        KEY idx_owner (owner_id),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

    // 事件投递流水
    'CREATE TABLE IF NOT EXISTS webhook_deliveries (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        subscription_id INT UNSIGNED NOT NULL,
        event VARCHAR(60) NOT NULL,
        payload MEDIUMTEXT NOT NULL,
        status ENUM("pending","retrying","success","dead") NOT NULL DEFAULT "pending",
        attempts INT UNSIGNED NOT NULL DEFAULT 0,
        response_code INT NULL,
        response_body VARCHAR(600) NULL,
        next_retry_at DATETIME NULL,
        delivered_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        KEY idx_due (status, next_retry_at),
        KEY idx_sub (subscription_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

    // 需要 root 权限的异步任务（域名编排等）
    'CREATE TABLE IF NOT EXISTS platform_jobs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT UNSIGNED NULL,
        type VARCHAR(40) NOT NULL,
        payload MEDIUMTEXT NULL,
        status ENUM("pending","running","done","failed") NOT NULL DEFAULT "pending",
        attempts INT UNSIGNED NOT NULL DEFAULT 0,
        error TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        KEY idx_status (status),
        KEY idx_tenant (tenant_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

    // 订阅周期
    'CREATE TABLE IF NOT EXISTS tenant_subscriptions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT UNSIGNED NOT NULL,
        plan_id INT UNSIGNED NULL,
        period_start DATE NOT NULL,
        period_end DATE NOT NULL,
        status ENUM("active","expired") NOT NULL DEFAULT "active",
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        UNIQUE KEY uk_tenant (tenant_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',

    // 账单（续费记账，不含支付通道）
    'CREATE TABLE IF NOT EXISTS tenant_invoices (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT UNSIGNED NOT NULL,
        plan_id INT UNSIGNED NULL,
        months INT UNSIGNED NOT NULL DEFAULT 1,
        amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        status ENUM("issued","paid","void") NOT NULL DEFAULT "issued",
        period_start DATE NULL,
        period_end DATE NULL,
        note VARCHAR(255) NULL,
        created_at DATETIME NOT NULL,
        KEY idx_tenant (tenant_id),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
];

foreach ($sqls as $sql) {
    $pdo->exec($sql);
}
echo "基础表就绪\n";

// 令牌表扩展：区分用户令牌 / 应用令牌 / 登录临时令牌
$cols = [];
foreach ($pdo->query('SHOW COLUMNS FROM platform_api_tokens')->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $cols[$c['Field']] = true;
}
if (!isset($cols['app_id'])) {
    $pdo->exec('ALTER TABLE platform_api_tokens ADD COLUMN app_id VARCHAR(32) NULL AFTER user_id');
    echo "platform_api_tokens + app_id\n";
}
if (!isset($cols['kind'])) {
    $pdo->exec('ALTER TABLE platform_api_tokens ADD COLUMN kind ENUM("user","app","login") NOT NULL DEFAULT "user" AFTER scopes');
    echo "platform_api_tokens + kind\n";
}

// 租户表扩展：订阅到期日冗余，便于列表直接看
$tcols = [];
foreach ($pdo->query('SHOW COLUMNS FROM tenants')->fetchAll(PDO::FETCH_ASSOC) as $c) {
    $tcols[$c['Field']] = true;
}
if (!isset($tcols['expires_at'])) {
    $pdo->exec('ALTER TABLE tenants ADD COLUMN expires_at DATE NULL AFTER provisioned_at');
    echo "tenants + expires_at\n";
}

echo "全部表就绪\n";
