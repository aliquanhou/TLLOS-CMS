<?php

namespace App\Modules\ApiHub\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * API 总成 · 登记器
 *
 * 职责只有一个：把 Laravel 路由表里的每一条 API，翻译成台账里的一行。
 * 不做业务判断，不猜参数，只回答四个问题：
 *   这条接口属于哪个模块 / 谁能调 / 是不是写操作 / 危险到什么程度
 *
 * 台账是幂等同步的：路由改了不会重复建行，只会更新 method + uri 对应的那一行。
 */
class ApiRegistry
{
    /**
     * 只读语义的方法名：虽然用 POST/PUT 承载，但不会改数据（列表、详情、统计、导出、树、预览…）
     * 这类接口允许批量空跑自测，不必先配 payload
     */
    public const READ_ACTIONS = [
        'index', 'list', 'lists', 'show', 'detail', 'details', 'info', 'stats', 'statistics',
        'stat', 'count', 'search', 'query', 'tree', 'options', 'export', 'exportData',
        'preview', 'check', 'checkAccount', 'validate', 'read', 'summary', 'overview',
        'getList', 'getDetail', 'getInfo', 'getTree', 'getOptions',
    ];

    public static function isReadAction(?string $actionName): bool
    {
        if (!$actionName) {
            return false;
        }
        return in_array($actionName, self::READ_ACTIONS, true)
            || preg_match('/^(get|list|show|fetch|query)[A-Z]/', $actionName) === 1;
    }

    /** 从路由表全量同步台账，返回 [新增, 更新, 总数] */
    public function sync(): array
    {
        $added = 0;
        $updated = 0;
        $seen = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_starts_with($uri, 'api/')) {
                continue;
            }

            $methods = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
            if (empty($methods)) {
                continue;
            }

            $action = $route->getActionName();
            $controller = null;
            $actionName = null;
            if (is_string($action) && str_contains($action, '@')) {
                [$controller, $actionName] = explode('@', $action);
            } elseif (is_string($action) && str_contains($action, '\\')) {
                $controller = $action;
            }

            $module = $this->inferModule($controller);
            $auth = $this->inferAuth($uri, $route->gatherMiddleware());

            foreach ($methods as $method) {
                $key = [$method, $uri];
                $seen[] = $uri . '|' . $method;

                $payload = [
                    'method'     => $method,
                    'uri'        => $uri,
                    'name'       => $route->getName(),
                    'module'     => $module,
                    'controller' => $controller,
                    'action'     => $actionName,
                    'auth'       => $auth,
                    'is_write'   => ($method === 'GET' || self::isReadAction($actionName)) ? 0 : 1,
                    'risk'       => $this->riskOf($method, $uri, $actionName),
                    'updated_at' => now(),
                ];

                $exists = DB::table('api_endpoints')
                    ->where('method', $method)
                    ->where('uri', $uri)
                    ->exists();

                if ($exists) {
                    DB::table('api_endpoints')
                        ->where('method', $method)
                        ->where('uri', $uri)
                        ->update($payload);
                    $updated++;
                } else {
                    $payload['status'] = 0;
                    $payload['created_at'] = now();
                    DB::table('api_endpoints')->insert($payload);
                    $added++;
                }
            }
        }

        return [
            'added'   => $added,
            'updated' => $updated,
            'total'   => DB::table('api_endpoints')->count(),
        ];
    }

    /** 从控制器命名空间推断模块 key；推断不出就归 other */
    protected function inferModule(?string $controller): string
    {
        if (!$controller) {
            return 'other';
        }

        if (preg_match('/\\\\Modules\\\\([A-Za-z0-9]+)\\\\/', $controller, $m)) {
            return strtolower($m[1]);
        }

        if (str_contains($controller, 'Http\\Controllers')) {
            return 'core';
        }

        return 'other';
    }

    protected function inferAuth(string $uri, array $middlewares): string
    {
        $mw = implode('|', array_map(function ($m) {
            return is_string($m) ? $m : get_class($m);
        }, $middlewares));

        $needsAuth = str_contains($mw, 'auth:sanctum')
            || str_contains($mw, 'Authenticate')
            || str_contains($mw, 'EnsureAdmin')
            || str_contains($mw, 'EnsureMerchant');

        if (str_starts_with($uri, 'api/v1/admin')) {
            return $needsAuth ? 'admin' : 'admin';
        }
        if (str_starts_with($uri, 'api/v1/merchant')) {
            return 'merchant';
        }
        if (str_starts_with($uri, 'api/v1/guest')) {
            return 'public';
        }

        return $needsAuth ? 'user' : 'public';
    }

    /** 风险分级：GET 安全，写操作谨慎，删除/清空/重置类危险 */
    protected function riskOf(string $method, string $uri, ?string $actionName = null): int
    {
        // 读接口改不了数据：GET 一律安全，不看路径里有没有 refund/delete 这类词
        // （否则 /refunds 这种「查退款列表」会被误判成危险接口，永远测不了）
        if ($method === 'GET' || self::isReadAction($actionName)) {
            return 0;
        }
        if ($method === 'DELETE') {
            return 2;
        }
        // 不可逆的系统级动作：一律人工确认
        if (preg_match('/(delete|destroy|remove|clear|reset|truncate|drop|refund)/i', $uri)) {
            return 2;
        }
        // 「取消」类动作是可逆的日常业务（取消收藏、取消关注），只在订单场景上升为危险
        if (preg_match('/cancel/i', $uri) && preg_match('/(order|pay|refund|trade)/i', $uri)) {
            return 2;
        }
        return 1;
    }
}
