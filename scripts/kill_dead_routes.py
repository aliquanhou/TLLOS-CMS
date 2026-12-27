# -*- coding: utf-8 -*-
"""P-03 收尾：停用 v1.php 中被后注册定义覆盖的 3 条死路由（保持迁移前实际命中实现不变）"""
import io

p = 'routes/api/v1.php'
s = io.open(p, encoding='utf-8').read()
lines = s.split('\n')

KEYS = [
    r"Route::get('/generator/tables'",
    r"'/system-info', [\App\Modules\SystemConfig\Controllers\SystemInfoController::class,'index']",
    r"'/refunds', [\App\Modules\Order\Controllers\AdminOrderController::class, 'refundList']",
]

for key in KEYS:
    hit = False
    for i, l in enumerate(lines):
        if key in l and not l.strip().startswith('//'):
            lines[i] = '    // [P-03 死路由·被后注册定义覆盖，已停用] ' + l.strip()
            print('已停用第 %d 行: %s' % (i + 1, l.strip()[:90]))
            hit = True
            break
    if not hit:
        print('未找到（可能已处理）: %s' % key)

io.open(p, 'w', encoding='utf-8').write('\n'.join(lines))
print('完成')
