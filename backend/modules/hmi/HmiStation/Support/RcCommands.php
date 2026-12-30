<?php

namespace App\Modules\HmiStation\Support;

/**
 * 处置命令白名单。
 *
 * 两条铁律：
 *   1. 页面只出固定按钮，**不许有输入框** —— 唯一允许发给 HMI 的字符串就是这里的 key
 *   2. 写命令必须带"机号 + IP + 含义 + 后果"的确认文案，不许只问"确认执行吗"
 *
 * 只读命令可以随便点，写命令要人看清后果再点。危险级别用于页面着色，不是权限。
 */
class RcCommands
{
    /** @var array<string, array{label:string, verb:string, danger:bool, hint:string, confirm:?string}> */
    public const MAP = [
        'GET safety' => [
            'label' => '刷新状态',
            'verb' => 'GET',
            'danger' => false,
            'hint' => '读当前安全状态字与允许起车标志',
            'confirm' => null,
        ],
        'GET prot' => [
            'label' => '看故障',
            'verb' => 'GET',
            'danger' => false,
            'hint' => '读当前故障码与故障项',
            'confirm' => null,
        ],
        'GET prot.log 8' => [
            'label' => '看故障历史',
            'verb' => 'GET',
            'danger' => false,
            'hint' => '读最近 8 条故障记录',
            'confirm' => null,
        ],
        'GET jd.loop' => [
            'label' => '看执行链',
            'verb' => 'GET',
            'danger' => false,
            'hint' => '读执行链状态（判断卡在哪一步）',
            'confirm' => null,
        ],
        'GET rpm' => [
            'label' => '看转速',
            'verb' => 'GET',
            'danger' => false,
            'hint' => '读当前转速与圈号',
            'confirm' => null,
        ],
        'GET jcq.check' => [
            'label' => '看参数自检',
            'verb' => 'GET',
            'danger' => false,
            'hint' => '读参数一致性自检结果',
            'confirm' => null,
        ],
        // 第 11 条：不属于 261 §6 的 10 个处置按钮，专给 W3-7 两边对账用。
        // HMI 侧 rc.log 只留 200 条滚动，站点侧 hmi_actions 永久留 —— 对不上就说明中间丢了。
        'GET rc.log 10' => [
            'label' => '对账：HMI 侧日志',
            'verb' => 'GET',
            'danger' => false,
            'hint' => '读 HMI 本机 rc.log 最近 10 条，与站点审计逐条对照',
            'confirm' => null,
        ],
        'CMD prot.clr' => [
            'label' => '清故障',
            'verb' => 'CMD',
            'danger' => true,
            'hint' => '清除当前故障，机器恢复可起车',
            'confirm' => '将向 {machine} {ip} 下发：清故障。机器会恢复可起车状态。确认？',
        ],
        'CMD motor stop' => [
            'label' => '停机',
            'verb' => 'CMD',
            'danger' => true,
            'hint' => '立即停电机，该机停织',
            'confirm' => '将停 {machine} 的电机，该机立即停织。确认？',
        ],
        'CMD safety.sync' => [
            'label' => '推入同步',
            'verb' => 'CMD',
            'danger' => true,
            'hint' => '把当前配置推入为已同步（R01→READY）',
            'confirm' => '将把 {machine} 的当前配置推入为已同步（R01→READY）。确认？',
        ],
        'CMD reboot' => [
            'label' => '重启 HMI',
            'verb' => 'CMD',
            'danger' => true,
            'hint' => '先停电机、落盘后重启程序，不改配置',
            'confirm' => '将重启 {machine} 的 HMI 程序（先停电机、落盘后重启，不改配置）。重启期间该机失联 30~60 s。确认？',
        ],
    ];

    public static function has(string $key): bool
    {
        return isset(self::MAP[$key]);
    }

    public static function get(string $key): ?array
    {
        return self::MAP[$key] ?? null;
    }

    public static function isDanger(string $key): bool
    {
        return (bool) (self::MAP[$key]['danger'] ?? false);
    }

    /** 生成给前端 confirm 用的一句话，必须带机号与 IP */
    public static function confirmText(string $key, string $machine, ?string $ip = null): string
    {
        $tpl = self::MAP[$key]['confirm'] ?? null;
        if ($tpl === null) {
            return '';
        }

        return str_replace(['{machine}', '{ip}'], [$machine, $ip ?: '未配置地址'], $tpl);
    }

    /** 分组：只读的在上面，写命令的在下面，页面按这个顺序排版 */
    public static function readOnly(): array
    {
        return array_filter(self::MAP, fn ($c) => !$c['danger']);
    }

    public static function writable(): array
    {
        return array_filter(self::MAP, fn ($c) => $c['danger']);
    }
}
