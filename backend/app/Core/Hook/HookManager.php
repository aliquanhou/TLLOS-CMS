<?php

namespace App\Core\Hook;

use Illuminate\Support\Facades\Log;

/**
 * 平台钩子系统（地基 G-03）
 *
 * 提供 add_action / do_action / add_filter / apply_filters 四个钩子接口，
 * 让模块与主题可以「声明式」挂到平台关键点上，而不必去改别家模块的代码。
 *
 * 约定：
 *  - Action：只做副作用（发通知、写日志、加积分），不返回值；
 *  - Filter：接收一个值并返回修改后的值，按 priority 串成管道；
 *  - priority 数值越小越先执行，同 priority 按注册顺序；
 *  - 任何监听器抛异常都会被捕获并记日志，**绝不影响主流程**。
 *
 * 两种挂载方式：
 *  1) 声明式（推荐，模块可用）：在模块的 module.json 里写
 *     {
 *       "hooks": {
 *         "actions": [{"name":"order.paid","handler":"App\\Modules\\X\\Listeners\\Y@handle","priority":20}],
 *         "filters": [{"name":"order.pay_amount","handler":"App\\Modules\\X\\Filters\\Z@apply","priority":10}]
 *       }
 *     }
 *     平台启动时由 ModuleServiceProvider 统一注册，模块停用即不注册。
 *  2) 代码式：直接调 listen() / addFilter()。
 *
 * 每个监听器都带 owner（谁注册的），因此可以整体注销——这是模块能干净停用的前提。
 */
class HookManager
{
    /** @var array<string, array<int, array{priority:int, callback:callable, owner:?string}>> */
    protected array $actions = [];

    /** @var array<string, array<int, array{priority:int, callback:callable, owner:?string}>> */
    protected array $filters = [];

    /**
     * 注册一条 action 监听。
     *
     * @param  string|null  $owner  注册者标识（通常是模块 key），用于整体注销与诊断
     */
    public function listen(string $hook, callable $callback, int $priority = 10, ?string $owner = null): void
    {
        $this->actions[$hook][] = ['priority' => $priority, 'callback' => $callback, 'owner' => $owner];
        $this->sortBucket($this->actions, $hook);
    }

    /**
     * 注册一条 filter。
     */
    public function addFilter(string $hook, callable $callback, int $priority = 10, ?string $owner = null): void
    {
        $this->filters[$hook][] = ['priority' => $priority, 'callback' => $callback, 'owner' => $owner];
        $this->sortBucket($this->filters, $hook);
    }

    /**
     * 触发一个动作。返回值无意义。
     */
    public function doAction(string $hook, ...$args): void
    {
        foreach ($this->actions[$hook] ?? [] as $item) {
            try {
                call_user_func_array($item['callback'], $args);
            } catch (\Throwable $e) {
                Log::warning('[hook:action] ' . $hook . ' 执行失败：' . $e->getMessage(), [
                    'hook'  => $hook,
                    'owner' => $item['owner'] ?? null,
                    'error' => $e->getMessage(),
                    'file'  => $e->getFile() . ':' . $e->getLine(),
                ]);
            }
        }
    }

    /**
     * 过滤一个值，返回管道处理后的结果。
     */
    public function applyFilters(string $hook, $value, ...$args)
    {
        foreach ($this->filters[$hook] ?? [] as $item) {
            try {
                $value = call_user_func_array($item['callback'], array_merge([$value], $args));
            } catch (\Throwable $e) {
                Log::warning('[hook:filter] ' . $hook . ' 执行失败，保留原值：' . $e->getMessage(), [
                    'hook'  => $hook,
                    'owner' => $item['owner'] ?? null,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $value;
    }

    /**
     * 按模块声明批量注册钩子（module.json 的 hooks 段）。
     *
     * 支持两种写法：
     *   A. {"actions":[{"name":"order.paid","handler":"Cls@m","priority":20}], "filters":[...]}
     *   B. {"actions":{"order.paid":[{"handler":"Cls@m","priority":20}]}}
     *
     * @return array{registered:int, skipped:array<int,string>}
     */
    public function registerFromManifest(string $owner, array $hooks): array
    {
        $registered = 0;
        $skipped    = [];

        foreach (['actions' => 'action', 'filters' => 'filter'] as $bucket => $type) {
            foreach ($this->normalizeBucket($hooks[$bucket] ?? []) as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                $handler = $item['handler'] ?? null;
                $priority = (int) ($item['priority'] ?? 10);

                if ($name === '' || !is_string($handler) || trim($handler) === '') {
                    $skipped[] = sprintf('%s:%s（缺 name 或 handler）', $type, $name !== '' ? $name : '?');
                    continue;
                }

                $callback = $this->resolveHandler($handler);
                if ($callback === null) {
                    $skipped[] = sprintf('%s:%s → %s（类或方法不存在）', $type, $name, $handler);
                    continue;
                }

                if ($type === 'action') {
                    $this->listen($name, $callback, $priority, $owner);
                } else {
                    $this->addFilter($name, $callback, $priority, $owner);
                }

                $registered++;
            }
        }

        if ($skipped !== []) {
            Log::warning('[hook] 模块 ' . $owner . ' 的钩子声明有 ' . count($skipped) . ' 条未能注册', ['skipped' => $skipped]);
        }

        return ['registered' => $registered, 'skipped' => $skipped];
    }

    /**
     * 注销某个 owner 注册的全部监听器，返回移除条数。
     * 模块停用后不应再收到任何回调。
     */
    public function removeByOwner(string $owner): int
    {
        $removed = 0;

        foreach (['actions', 'filters'] as $prop) {
            foreach ($this->{$prop} as $hook => $items) {
                $kept = array_values(array_filter(
                    $items,
                    fn ($item) => ($item['owner'] ?? null) !== $owner
                ));

                $removed += count($items) - count($kept);

                if ($kept === []) {
                    unset($this->{$prop}[$hook]);
                } else {
                    $this->{$prop}[$hook] = $kept;
                }
            }
        }

        return $removed;
    }

    public function hasAction(string $hook): bool
    {
        return !empty($this->actions[$hook]);
    }

    public function hasFilter(string $hook): bool
    {
        return !empty($this->filters[$hook]);
    }

    /**
     * 诊断用：列出当前进程内所有已注册钩子及监听器数量。
     */
    public function registered(): array
    {
        $out = ['actions' => [], 'filters' => []];

        foreach ($this->actions as $name => $items) {
            $out['actions'][$name] = count($items);
        }

        foreach ($this->filters as $name => $items) {
            $out['filters'][$name] = count($items);
        }

        ksort($out['actions']);
        ksort($out['filters']);

        return $out;
    }

    /**
     * 诊断用：按 owner 汇总「谁挂了哪些钩子」。
     */
    public function byOwner(): array
    {
        $out = [];

        foreach (['action' => $this->actions, 'filter' => $this->filters] as $type => $bucket) {
            foreach ($bucket as $hook => $items) {
                foreach ($items as $item) {
                    $owner = $item['owner'] ?? '(code)';
                    $out[$owner][] = $type . ':' . $hook;
                }
            }
        }

        ksort($out);

        return $out;
    }

    /**
     * 平台预置钩子清单：模块开发者照这个表挂载，避免拼错名字。
     */
    public static function catalog(): array
    {
        return [
            'action' => [
                'platform.booted'        => '平台启动完成（所有模块已注册路由与钩子）',
                'user.registered'        => '会员注册成功',
                'user.login'             => '会员登录成功',
                'order.created'          => '订单创建成功',
                'order.paid'             => '订单支付成功（账务结算前）',
                'order.settled'          => '订单账务结算完成',
                'order.cancelled'        => '订单取消',
                'order.shipped'          => '订单发货',
                'order.confirmed'        => '订单确认收货',
                'refund.applied'         => '退款申请提交',
                'refund.succeeded'       => '退款成功',
                'comment.created'        => '评价/评论提交',
            ],
            'filter' => [
                'order.pay_amount'       => '订单应付金额（可用于改价、抹零）',
                'product.list.query'     => '商品列表查询条件',
                'admin.menu.items'       => '后台菜单树',
                'api.response'           => 'API 响应体',
            ],
        ];
    }

    /**
     * 把 {"hook": [ {...} ]} 或 {"hook": {...}} 统一成 [ {...}, ... ] 列表。
     */
    protected function normalizeBucket($bucket): array
    {
        if (!is_array($bucket)) {
            return [];
        }

        // 写法 B：hook 名做键
        $isKeyed = $bucket !== [] && !array_is_list($bucket);

        if (!$isKeyed) {
            return array_values(array_filter($bucket, 'is_array'));
        }

        $out = [];
        foreach ($bucket as $hookName => $entry) {
            $entries = is_array($entry) && array_is_list($entry) ? $entry : [$entry];
            foreach ($entries as $one) {
                if (!is_array($one)) {
                    continue;
                }
                $one['name'] = $one['name'] ?? (string) $hookName;
                $out[] = $one;
            }
        }

        return $out;
    }

    /**
     * 把声明里的 handler 解析成可调用结构。
     * 支持 "Class@method"、"Class::method"、可调用类名、"function_name"。
     */
    protected function resolveHandler(string $handler): ?callable
    {
        $handler = trim($handler);

        if (str_contains($handler, '@')) {
            [$class, $method] = explode('@', $handler, 2);
            $class  = ltrim(trim($class), '\\');
            $method = trim($method);

            if ($class === '' || $method === '' || !class_exists($class) || !method_exists($class, $method)) {
                return null;
            }

            return [app($class), $method];
        }

        if (str_contains($handler, '::')) {
            [$class, $method] = explode('::', $handler, 2);
            $class  = ltrim(trim($class), '\\');
            $method = trim($method);

            if (!class_exists($class) || !method_exists($class, $method)) {
                return null;
            }

            // 静态方法直接可调用；实例方法用容器解析
            return method_exists($class, $method) && (new \ReflectionMethod($class, $method))->isStatic()
                ? [$class, $method]
                : [app($class), $method];
        }

        $name = ltrim($handler, '\\');

        if (class_exists($name)) {
            $instance = app($name);

            if (method_exists($instance, '__invoke') || is_callable($instance)) {
                return $instance;
            }

            return null;
        }

        return function_exists($name) ? $name : null;
    }

    protected function sortBucket(array &$bucket, string $hook): void
    {
        usort($bucket[$hook], function ($a, $b) {
            return $a['priority'] <=> $b['priority'];
        });
    }
}
