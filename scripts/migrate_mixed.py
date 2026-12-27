# -*- coding: utf-8 -*-
"""
P-03 二期：混合块逐行拆分（只处理「块内无嵌套 group / 无闭包」的块）

规则：
  1. 顶层块内若出现第二个 ->group( 或 function( ，视为嵌套块，整块跳过；
  2. 其余块逐行解析 Route::verb('uri', [\App\Modules\X\...]) ，单模块、单行、非闭包的语句可迁；
  3. 目标 uri = 块 prefix + 行 uri；admin 类型去掉 admin/ 前缀（挂载点已是 /api/v1/admin）；
  4. 语句原样复制，只替换第一个 uri 字面量（保留链式 middleware / 命名等）；
  5. 原文件中被迁走的行删除；若整块所有语句都迁走，连块头和块尾一起删。
用法：
  python3 migrate_mixed.py           # dry-run
  python3 migrate_mixed.py --write
"""
import io
import os
import re
import sys
import collections

WRITE = '--write' in sys.argv
PATH = 'routes/api/v1.php'
CTRL = re.compile(r"App\\Modules\\(\w+)\\Controllers")
PROVIDER_MW = {'api', 'auth:sanctum'}

src = io.open(PATH, encoding='utf-8').read()
lines = src.split('\n')

# ---------- 1. 切顶层块 ----------
blocks = []
depth = 0
start = None
for i, l in enumerate(lines):
    if start is None:
        if 'Route::' in l and not l.strip().startswith('//'):
            start = i
            depth = 0
    if start is not None:
        depth += l.count('{') - l.count('}')
        if depth <= 0 and ('});' in l or (l.strip().endswith(');') and depth <= 0)):
            blocks.append((start, i))
            start = None
            depth = 0

# ---------- 2. 逐块判断 ----------
ROW_HEAD = re.compile(
    r"^(\s*)Route::(get|post|put|patch|delete|options|any)\s*\(\s*(['\"])([^'\"]*)\3\s*,"
)
ROW_CHAIN = re.compile(
    r"^(\s*)Route::.*?->(get|post|put|patch|delete|options|any)\s*\(\s*(['\"])([^'\"]*)\3\s*,"
)

plan = []          # [{module,type,target,text,lineno}]
del_lines = set()  # 要删除的行号
skip_blocks = []
all_skip_rows = []


def join_uri(p, u):
    p = (p or '').strip('/')
    u = (u or '').strip('/')
    if not p:
        return u
    if not u:
        return p
    return p + '/' + u


def parse_mw(head):
    """解析块级 middleware(...) 为原始书写形式的列表"""
    m = re.search(r"middleware\(([^)]*)\)", head)
    if not m:
        return []
    raw = m.group(1)
    out = []
    for mm in re.finditer(r"'([^']+)'|\"([^\"]+)\"|([\w\\]+)::class", raw):
        if mm.group(1):
            out.append("'%s'" % mm.group(1))
        elif mm.group(2):
            out.append("'%s'" % mm.group(2))
        else:
            out.append(mm.group(3) + '::class')
    return out


for a, b in blocks:
    head = lines[a]
    body = lines[a + 1:b]
    nested = any(('->group(' in l) or ('function (' in l) or ('function(' in l) for l in body)

    m_prefix = re.search(r"prefix\(['\"]([^'\"]+)['\"]\)", head)
    p = m_prefix.group(1) if m_prefix else ''
    # 只有「带 permission:auto」或「admin 前缀 + auth:sanctum」才是后台组；
    # 仅 admin 前缀而无鉴权的块（如 /admin/login）仍属 api 组，否则会被强加 auth。
    has_perm = 'permission:auto' in head
    has_auth = ("'auth:sanctum'" in head) or ('"auth:sanctum"' in head)
    is_admin = has_perm or (has_auth and (p == 'admin' or p.startswith('admin/')))

    # 块级中间件：剔除 Provider 已提供的，其它必须带走（否则 auth:sanctum 会丢，接口变公开）
    block_mw = parse_mw(head)
    drop = {'admin': {"'api'", "'auth:sanctum'", "'Illuminate\\Auth\\Middleware\\Authenticate:sanctum'"},
            'api': {"'api'"}}['admin' if is_admin else 'api']
    mw_keep = [x for x in block_mw if x not in drop]
    mw_key = tuple(mw_keep)

    if nested:
        skip_blocks.append((a + 1, b + 1, p, '块内嵌套'))
        continue

    hit = []
    skip_rows = []
    for i in range(a, b + 1):
        s = lines[i]
        if not s.strip().startswith('Route::'):
            continue
        if 'function (' in s or 'function(' in s:
            skip_rows.append((i + 1, '闭包'))
            continue
        m = ROW_CHAIN.match(s) or ROW_HEAD.match(s)
        if not m:
            skip_rows.append((i + 1, '非单条 verb'))
            continue
        mods = set(CTRL.findall(s))
        if len(mods) != 1:
            skip_rows.append((i + 1, '模块数=%d' % len(mods)))
            continue
        hit.append((i, m, mods.pop()))

    if not hit:
        skip_blocks.append((a + 1, b + 1, p, '无可迁语句'))
        continue

    for ln, why in skip_rows:
        all_skip_rows.append((ln, why, lines[ln - 1].strip()))

    whole = set(range(a, b + 1)) <= del_lines  # 整块每一行都迁走才删外壳结构

    for i, m, mod in hit:
        g = m.groups()
        indent, verb, q, uri = g[0], g[1], g[2], g[3]
        full = join_uri(p, uri)
        if is_admin:
            target = full[len('admin/'):] if full.startswith('admin/') else ('' if full == 'admin' else full)
        else:
            target = full
        rest = lines[i][m.end():]
        text = '%sRoute::%s(%s%s%s,%s' % (indent, verb, q, target, q, rest)
        plan.append({
            'module': mod, 'type': 'admin' if is_admin else 'api',
            'target': target, 'text': text, 'line': i + 1,
            'head_mw': head, 'mw': mw_key,
        })
        del_lines.add(i)

    if whole:
        del_lines.add(a)
        del_lines.add(b)

print('可逐行拆分的块: %d' % len(set((p['module'], p['type']) for p in plan)))
print('待迁语句: %d 条，涉及 %d 个模块' % (len(plan), len(set(p['module'] for p in plan))))
print()
cnt = collections.Counter((p['type'], p['module'], p['mw']) for p in plan)
for (t, m, mw), n in sorted(cnt.items(), key=lambda x: (x[0][0], -x[1], x[0][1])):
    print('  %-6s %-14s %3d 条  mw=%s' % (t, m, n, list(mw) or '无'))

print()
print('跳过块: %d 个' % len(skip_blocks))
for a, b, p, why in skip_blocks:
    print('  %d-%d  prefix=%-16s %s' % (a, b, p or '(无)', why))

if '--show-skip' in sys.argv:
    print()
    print('未迁的 verb 行: %d' % len(all_skip_rows))
    for ln, why, txt in all_skip_rows:
        print('  %d [%s] %s' % (ln, why, txt[:110]))

print()
print('示例（前 8 条）：')
for p in plan[:8]:
    print('  [%s/%s] %s' % (p['module'], p['type'], p['text'].strip()[:110]))

if not WRITE:
    print()
    print('[dry-run] 未写入。加 --write 执行。')
    sys.exit(0)

# ---------- 3. 写入模块文件 ----------
HEADER = """<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：%s
"""

by_file = collections.defaultdict(list)
for p in plan:
    by_file[(p['module'], p['type'], p['mw'])].append(p)

for (mod, typ, mw), items in by_file.items():
    rel = 'app/Modules/%s/Routes/%s.php' % (mod, typ)
    exists = os.path.exists(rel)
    chunk = []
    if not exists:
        chunk.append(HEADER % ('admin 组由 ModuleServiceProvider 加 api + auth:sanctum'
                               if typ == 'admin' else 'api 组由 ModuleServiceProvider 加 api'))
    else:
        chunk.append('\n// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----\n')

    if mw:
        chunk.append('Route::middleware([%s])->group(function () {\n' % ', '.join(mw))
        for p in items:
            chunk.append(p['text'].rstrip() + '\n\n')
        chunk.append('});\n')
    else:
        for p in items:
            chunk.append(p['text'].rstrip() + '\n\n')

    d = os.path.dirname(rel)
    if d and not os.path.isdir(d):
        os.makedirs(d)
    with io.open(rel, 'a' if exists else 'w', encoding='utf-8') as f:
        f.write(''.join(chunk))
    print('写入 %s（%d 条，middleware=%s）' % (rel, len(items), list(mw) or '无'))

# ---------- 4. 删原行 ----------
out = []
for i, l in enumerate(lines):
    if i in del_lines:
        continue
    out.append(l)

io.open(PATH, 'w', encoding='utf-8').write('\n'.join(out))
print('原文件行数: %d -> %d' % (len(lines), len(out)))
