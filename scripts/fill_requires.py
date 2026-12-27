# -*- coding: utf-8 -*-
"""P-07 填 requires：按真实跨模块引用填强依赖（保守、无环）"""
import io
import json
import os

REQ = {
    'Cart': ['product'],
    'Order': ['product'],
    'Payment': ['order'],
    'Refund': ['payment', 'order'],
    'AfterSale': ['payment'],
    'Home': ['product'],
}

root = 'app/Modules'
for mod, deps in REQ.items():
    p = os.path.join(root, mod, 'module.json')
    if not os.path.exists(p):
        print('跳过（无文件）: %s' % mod)
        continue
    raw = io.open(p, encoding='utf-8').read()
    data = json.loads(raw)
    old = data.get('requires') or []
    data['requires'] = deps
    # 保持原缩进风格（4 空格 or 2 空格）
    indent = 4 if raw.split('\n')[1].startswith('    "') else 2
    io.open(p, 'w', encoding='utf-8').write(
        json.dumps(data, ensure_ascii=False, indent=indent) + '\n'
    )
    print('%-12s %s -> %s' % (mod, old, deps))

print()
print('=== 全模块 requires 概览 ===')
for d in sorted(os.listdir(root)):
    p = os.path.join(root, d, 'module.json')
    if not os.path.exists(p):
        continue
    data = json.loads(io.open(p, encoding='utf-8').read())
    if data.get('requires'):
        print('%-14s %s' % (d, data['requires']))
