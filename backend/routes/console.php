<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| 平台调度器（地基 G-01）
|--------------------------------------------------------------------------
| 服务器只有一条入口 cron：
|   * * * * * cd /var/www/tllos/_saas/tenants/{SLUG} && php8.2 artisan schedule:run
|
| 所有定时任务必须在这里注册，否则 schedule:run 每分钟扫过去什么也不做。
| 注册后可用 `php artisan schedule:list` 审计全站定时任务。
*/ 

// 调度心跳（V-04 / V-05）：每分钟写一次，/healthz 与 tllos:doctor 据此判断 cron 是否真的在跑
Schedule::call(function () {
    \Illuminate\Support\Facades\Cache::put('tllos:schedule:heartbeat', now()->toDateTimeString(), 3600);
})->everyMinute()->name('heartbeat');

// 每日自动备份（V-02）：库 + 上传目录，保留 7 份
Schedule::command('tllos:backup --keep=7')
    ->dailyAt('03:40')
    ->withoutOverlapping()
    ->runInBackground();

// 每日体检（V-04）：结果写日志，异常时能回溯是哪天开始不对
Schedule::command('tllos:doctor')
    ->dailyAt('07:30')
    ->runInBackground();

// 回收站清理（C-05）：默认保留 30 天，天数可在设置里改（trash_retention_days）
Schedule::command('content:prune-trash')
    ->dailyAt('04:10')
    ->withoutOverlapping()
    ->runInBackground();

// 商城业务包是否启用。商城是寄宿在平台里的业务包（bundle=mall），
// 停用后它的接口路由会卸载，调度也不能继续跑——否则「商城已关」的站里
// 每分钟还有一条商城命令在打无用日志。DB 没就绪（装库、迁移期）时按「未启用」处理。
$mallActive = function (): bool {
    try {
        return app(\App\Core\Module\ModuleManager::class)->isBundleActive('mall');
    } catch (\Throwable $e) {
        return false;
    }
};

if ($mallActive()) {
    // 订单时间状态推进：超时未支付自动关闭、发货到期自动确认收货
    Schedule::command('shop:orders-tick')
        ->everyMinute()
        ->withoutOverlapping()
        ->runInBackground();

    // 已支付订单补结算（兜底：支付回调丢失时补齐账务、销量、积分）
    Schedule::command('shop:settle-orders')
        ->everyFiveMinutes()
        ->withoutOverlapping()
        ->runInBackground();

    // 商家等级：按经营数据自动升降级
    Schedule::command('merchant:evaluate-levels')
        ->dailyAt('03:20')
        ->withoutOverlapping();
}

// 会员等级：按累计积分评估（只升不降）——会员体系是平台能力，不属于商城包
Schedule::command('user:evaluate-levels')
    ->dailyAt('03:10')
    ->withoutOverlapping();

// W-10：定时发布到点转已发布
Schedule::command('content:publish-scheduled')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();
