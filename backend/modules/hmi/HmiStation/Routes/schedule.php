<?php

/**
 * 值守台的定时任务。
 *
 * 由 ModuleServiceProvider 在命令行上下文里 require 本文件；
 * 模块停用后这些调度一条都不会挂上。
 */

use Illuminate\Support\Facades\Schedule;

// 轻量快照：10 分钟一轮，内容没变不写新版本
Schedule::command('hmi:snapshots')->everyTenMinutes()->withoutOverlapping();

// 参数全表体量大，1 小时一轮
Schedule::command('hmi:snapshots --only=jcq')->hourly()->withoutOverlapping();

// 心跳聚合到小时表（幂等，重复跑只覆盖同一行）
Schedule::command('hmi:aggregate')->everyTenMinutes()->withoutOverlapping();

// 清理明细与流水，凌晨跑
Schedule::command('hmi:prune')->dailyAt('03:20');
