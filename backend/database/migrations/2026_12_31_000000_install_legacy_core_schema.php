<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 结构收口基线 —— 内核与内置模块
 *
 * 为什么要有这一条：本系统的表历史上多由 base.sql 直接建，没有对应迁移，
 * 结果旧库升级时只跑 migrations 会缺表。这里把生产库的真实 DDL（mysqldump --no-data）
 * 原样纳入迁移体系：逐条 CREATE TABLE IF NOT EXISTS，已存在的表按 Schema::hasTable() 跳过。
 *
 * 行为：空库上（base.sql 已建过的表）全部跳过；不完全的库补齐缺的表；重复执行无副作用。
 * 表清单见 database/schema/legacy/core.sql。
 *
 * 只收基线，不收数据；后续结构变更仍按常规写增量迁移，不要再改这份基线。
 */
return new class extends Migration
{
    private const SCHEMA_FILE = 'core.sql';

    public function up(): void
    {
        $path = database_path('schema/legacy/' . self::SCHEMA_FILE);
        if (! is_file($path)) {
            return;
        }

        foreach ($this->statements((string) file_get_contents($path)) as $sql) {
            $table = $this->tableOf($sql);
            if ($table !== null && Schema::hasTable($table)) {
                continue;
            }
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        // 基线不回滚：这些是站点主体结构，回滚等于删库
    }

    /**
     * 把 SQL 文件切成单条语句（本文件只有 CREATE TABLE，无存储过程，按分号+换行切安全）
     *
     * @return list<string>
     */
    private function statements(string $sql): array
    {
        $out = [];
        foreach (preg_split('/;\s*\R/', $sql) ?: [] as $chunk) {
            $chunk = trim($chunk);
            if ($chunk === '' || stripos($chunk, 'CREATE TABLE') === false) {
                continue;
            }
            $out[] = $chunk;
        }

        return $out;
    }

    private function tableOf(string $sql): ?string
    {
        return preg_match('/CREATE TABLE\\s+(?:IF NOT EXISTS\\s+)?`([a-zA-Z0-9_]+)`/i', $sql, $m) === 1 ? $m[1] : null;
    }
};