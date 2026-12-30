# -*- coding: utf-8 -*-
"""
P-03 路由内聚迁移器（可 dry-run）

规则：
  1) 只迁移「顶层块内控制器属于单一模块」「有明确 prefix」「prefix 不是裸 admin」的块；
  2) 目标挂载点由 ModuleServiceProvider 提供：
       admin 路由 → /api/v1/admin（已含 api + auth:sanctum）
       其它       → /api/v1（只含 api）
     因此生成的文件里要去掉 Provider 已提供的中间件，保留业务中间件（permission:auto/throttle 等）；
  3) prefix 相对化：admin/xxx → xxx；其余保持不变；
  4) 原文件中被迁走的块替换为注释行，便于追溯。

用法：
  python3 migrate_routes.py            # dry-run，只打印计划
  python3 migrate_routes.py --write    # 真正写入
"""
import io
import os
import re
import sys
import collections

WRITE = '--write' in sys.argv
PATH = 'routes/api/v1.php'
MOD_RE = re.compile(r"App\\Modules\\(\w+)\\Controllers")

src = io.open(PATH, encoding='utf-8').read()
lines = src.split('\n')

# ---------- 1. 切顶层块 ----------
blocks = []
depth = 0
start = None
for i, line in enumerate(lines):
    stripped = line.strip()
    if start is None:
        if (not stripped or stripped.startswith('//') or stripped.startswith('/*')
                or stripped.startswith('*') or stripped.startswith('<?php')
                or stripped.startswith('use ')):
            continue
        start = i
    depth += line.count('(') - line.count(')')
    if depth <= 0 and stripped.endswith(';'):
        blocks.append((start, i))
        depth = 0
        start = None

# ---------- 2. 解析与筛选 ----------
plan = []          # [(module, target_type, rel_prefix, text, (start,end), mw_kept)]
skipped = []

for a, b in blocks:
    text = '\n'.join(lines[a:b + 1])
    # 只看 group 之前的"头部"，避免把内层路由的 prefix / middleware 误当外层
    head_end = text.find('->group(')
    head = text[:head_end] if head_end > 0 else text
    pm = re.search(r"prefix\('([^']+)'\)", head)
    mods = MOD_RE.findall(text)
    if not pm:
        skipped.append(((a + 1, b + 1), '无 prefix', text[:60].replace('\n', ' ')))
        continue
    prefix = pm.group(1)
    uniq = set(mods)
    if len(uniq) != 1:
        skipped.append(((a + 1, b + 1), '模块不唯一:%s' % (','.join(sorted(uniq)) or '无'), prefix))
        continue
    module = uniq.pop()
    if prefix == 'admin':
        skipped.append(((a + 1, b + 1), '裸 admin 前缀', prefix))
        continue
    if not module.lower() == module.lower():
        pass
    # 模块目录必须存在（大小写按实际目录名）
    mod_dir = None
    for d in os.listdir('app/Modules'):
        if d.lower() == module.lower() and os.path.isdir('app/Modules/' + d):
            mod_dir = d
            break
    if not mod_dir:
        skipped.append(((a + 1, b + 1), '模块目录不存在:' + module, prefix))
        continue

    is_admin = prefix.startswith('admin/')
    rel = prefix[len('admin/'):] if is_admin else prefix
    target_type = 'admin' if is_admin else 'api'

    # 中间件：只从头部解析，去掉 Provider 已提供的
    items = []
    m = re.search(r"middleware\(([^)]*)\)", head)
    if m:
        raw = m.group(1)
        items = re.findall(r"'[^']*'|[\w\\]+::class", raw)
        kept = []
        for it in items:
            bare = it.strip("'")
            if bare == 'api':
                continue
            if is_admin and bare == 'auth:sanctum':
                continue
            kept.append(it)
        items = kept

    # 重写中间件与 prefix
    new_text = text
    if m:
        if items:
            new_mw = "middleware([%s])" % ', '.join(items)
            new_text = new_text[:m.start()] + new_mw + new_text[m.end():]
        else:
            # 删除整个 middleware(...)-> 调用
            span_end = new_text.find('->', m.end())
            new_text = new_text[:m.start()] + new_text[span_end + 2:]
    new_text = new_text.replace("prefix('%s')" % prefix, "prefix('%s')" % rel, 1)

    plan.append({
        'module': mod_dir,
        'type': target_type,
        'rel': rel,
        'text': new_text,
        'range': (a, b),
        'routes': text.count('Route::'),
        'orig_mw': m.group(1) if m else '-',
        'new_mw': ', '.join(items) if items else '无',
    })

# ---------- 3. 输出计划 ----------
total = sum(p['routes'] for p in plan)
print('可迁移块: %d 个，涉及 Route:: %d 条' % (len(plan), total))
print('跳过块: %d 个' % len(skipped))
print()
agg = collections.Counter()
for p in plan:
    agg[p['module']] += p['routes']
print('=== 按模块统计 ===')
for k, v in agg.most_common():
    print('%-14s %d' % (k, v))
print()
print('=== 明细 ===')
for p in plan:
    print('%-14s %-6s prefix=%-24s routes=%-3d mw=[%s]' % (
        p['module'], p['type'], p['rel'][:24], p['routes'], p['new_mw'][:46]))
print()
print('=== 跳过 ===')
for r, why, extra in skipped:
    print('%s  %-24s %s' % (r, why, str(extra)[:40]))

if not WRITE:
    print()
    print('[dry-run] 未写入。加 --write 执行。')
    sys.exit(0)

# ---------- 4. 写入 ----------
HEADER = ("<?php\n\n"
          "// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。\n"
          "// 挂载点：%s\n\n")

by_file = collections.defaultdict(list)
for p in plan:
    by_file['app/Modules/%s/Routes/%s.php' % (p['module'], p['type'])].append(p)

for path, items in by_file.items():
    exists = os.path.exists(path)
    chunk = []
    if not exists:
        prefix_note = 'admin 组由 ModuleServiceProvider 加 api + auth:sanctum' if '/admin.php' in path \
            else 'api 组由 ModuleServiceProvider 加 api'
        chunk.append(HEADER % prefix_note)
    else:
        chunk.append('\n// ---- 以下由 routes/api/v1.php 迁入（P-03）----\n')
    for p in items:
        chunk.append(p['text'].rstrip() + '\n\n')
    mode = 'a' if exists else 'w'
    d = os.path.dirname(path)
    if d and not os.path.isdir(d):
        os.makedirs(d)
    with io.open(path, mode, encoding='utf-8') as f:
        f.write(''.join(chunk))
    print('写入 %s（%d 块）' % (path, len(items)))

# 删除原块（从后往前替换，避免行号位移）
out = list(lines)
for p in sorted(plan, key=lambda x: x['range'][0], reverse=True):
    a, b = p['range']
    note = '// [已迁移 → app/Modules/%s/Routes/%s.php] prefix=%s' % (p['module'], p['type'], p['rel'])
    out[a:b + 1] = [note]

io.open(PATH, 'w', encoding='utf-8').write('\n'.join(out))
print('原文件已清理，剩余行数：%d' % len(out))
