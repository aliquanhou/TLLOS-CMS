# -*- coding: utf-8 -*-
"""
P-03 二期（v2）：混合块逐行拆分

相比 v1 的修正：
  1. 不再用花括号字符计数切块（注释行里的 {id} 会干扰），改用行首结构判断：
       顶层组头  ^Route:: ... {        顶层组尾  ^});
       单行语句  ^Route:: ... ;
  2. 含「语句 + 块闭合」混排（行内有 });）的行一律跳过，避免把 }); 一起搬走；
  3. 永不删除块头/块尾，只删迁走的语句行，结构绝不会破。
"""
import io
import os
import re
import sys
import collections

WRITE = '--write' in sys.argv
OUTDIR = ''
for a in sys.argv:
    if a.startswith('--outdir='):
        OUTDIR = a.split('=', 1)[1]

PATH = 'routes/api/v1.php'
CTRL = re.compile(r"App\\Modules\\(\w+)\\Controllers")
CAND = re.compile(r"Route::(get|post|put|patch|delete|options|any)\s*\(\s*(['\"])([^'\"]*)\2\s*,")
CHAIN = re.compile(r"->(get|post|put|patch|delete|options|any)\s*\(\s*(['\"])([^'\"]*)\2\s*,")
PREFIX = re.compile(r"prefix\(['\"]([^'\"]+)['\"]\)")

HEAD_GROUP = re.compile(r"^Route::.*\{\s*$")
TAIL_GROUP = re.compile(r"^\}\);?\s*(//.*)?$")
SINGLE = re.compile(r"^Route::.*;\s*$")
INNER = re.compile(r"^ {4}Route::")
INNER_GROUP = re.compile(r"^ {4}Route::.*\{\s*$")

lines = io.open(PATH, encoding='utf-8').read().split('\n')


def join_uri(p, u):
    p = (p or '').strip('/')
    u = (u or '').strip('/')
    if not p:
        return u
    if not u:
        return p
    return p + '/' + u


def parse_mw(s):
    m = re.search(r"middleware\(([^)]*)\)", s)
    if not m:
        return []
    out = []
    for mm in re.finditer(r"'([^']+)'|\"([^\"]+)\"|([\w\\]+)::class", m.group(1)):
        if mm.group(1):
            out.append("'%s'" % mm.group(1))
        elif mm.group(2):
            out.append("'%s'" % mm.group(2))
        else:
            out.append(mm.group(3) + '::class')
    return out


def kind(head, p):
    has_perm = 'permission:auto' in head
    has_auth = ("'auth:sanctum'" in head) or ('"auth:sanctum"' in head)
    is_admin = has_perm or (has_auth and (p == 'admin' or p.startswith('admin/')))
    mw = parse_mw(head)
    drop = {"'api'", "'auth:sanctum'", "'Illuminate\\Auth\\Middleware\\Authenticate:sanctum'"} if is_admin else {"'api'"}
    return is_admin, [x for x in mw if x not in drop]


def rewrite(line, m, p, is_admin):
    """只替换 uri 字面量本身，其余（中间件链、控制器、命名）原样保留"""
    uri = m.group(3)
    full = join_uri(p, uri)
    if is_admin:
        target = full[len('admin/'):] if full.startswith('admin/') else ('' if full == 'admin' else full)
    else:
        target = full
    return line[:m.start(3)] + target + line[m.end(3):]


plan = []
del_lines = set()
skips = []

i = 0
n = len(lines)
while i < n:
    l = lines[i]

    # ---- 顶层组块 ----
    if HEAD_GROUP.match(l):
        j = i + 1
        while j < n and '});' not in lines[j]:
            j += 1
        body = lines[i + 1:j]
        p = (PREFIX.search(l).group(1) if PREFIX.search(l) else '')
        is_admin, mw_keep = kind(l, p)
        nested = any(INNER_GROUP.search(x) or (INNER.match(x) and 'function' in x) for x in body)
        if nested:
            skips.append((i + 1, j + 1, p, '块内嵌套，整块保留'))
            i = j + 1
            continue
        for k in range(i + 1, j):
            s = lines[k]
            if not INNER.match(s):
                continue
            if 'function' in s:
                skips.append((k + 1, k + 1, p, '闭包行'))
                continue
            if '});' in s:
                skips.append((k + 1, k + 1, p, '语句与块闭合混排'))
                continue
            m = CAND.search(s) or CHAIN.search(s)
            if not m:
                skips.append((k + 1, k + 1, p, '非单条 verb'))
                continue
            mods = set(CTRL.findall(s))
            if len(mods) != 1:
                skips.append((k + 1, k + 1, p, '模块数=%d' % len(mods)))
                continue
            plan.append({
                'module': mods.pop(), 'type': 'admin' if is_admin else 'api',
                'text': rewrite(s, m, p, is_admin), 'line': k + 1, 'mw': tuple(mw_keep),
            })
            del_lines.add(k)
        i = j + 1
        continue

    # ---- 顶层单行语句 ----
    if SINGLE.match(l):
        if 'function' in l:
            skips.append((i + 1, i + 1, '', '闭包'))
            i += 1
            continue
        m = CAND.search(l) or CHAIN.search(l)
        if not m:
            skips.append((i + 1, i + 1, '', '非单条 verb'))
            i += 1
            continue
        mods = set(CTRL.findall(l))
        if len(mods) != 1:
            skips.append((i + 1, i + 1, '', '模块数=%d' % len(mods)))
            i += 1
            continue
        p = (PREFIX.search(l).group(1) if PREFIX.search(l) else '')
        is_admin, _ = kind(l, p)
        plan.append({
            'module': mods.pop(), 'type': 'admin' if is_admin else 'api',
            'text': rewrite(l, m, p, is_admin), 'line': i + 1, 'mw': (),
        })
        del_lines.add(i)
    i += 1

print('待迁语句: %d 条，涉及 %d 个模块，%d 个文件' % (
    len(plan), len(set(x['module'] for x in plan)),
    len(set((x['module'], x['type'], x['mw']) for x in plan))))

cnt = collections.Counter((x['type'], x['module'], x['mw']) for x in plan)
for (t, m, mw), c in sorted(cnt.items(), key=lambda x: (x[0][0], -x[1], x[0][1])):
    print('  %-6s %-14s %3d 条  mw=%s' % (t, m, c, list(mw) or '无'))

print()
print('跳过项: %d' % len(skips))
for a, b, p, why in skips[:40]:
    print('  %d-%d prefix=%-14s %s' % (a, b, p or '(无)', why))

if not WRITE:
    print()
    print('[dry-run] 未写入。')
    sys.exit(0)

HEADER = """<?php

// 本文件由 routes/api/v1.php 迁入（P-03 路由内聚），模块停用即整组接口卸载。
// 挂载点：%s
"""

groups = collections.defaultdict(list)
for x in plan:
    groups[(x['module'], x['type'], x['mw'])].append(x)

for (mod, typ, mw), items in groups.items():
    rel = 'app/Modules/%s/Routes/%s.php' % (mod, typ)
    path = os.path.join(OUTDIR, rel) if OUTDIR else rel
    exists = os.path.exists(path)
    chunk = []
    if not exists:
        chunk.append(HEADER % ('admin 组由 ModuleServiceProvider 加 api + auth:sanctum'
                               if typ == 'admin' else 'api 组由 ModuleServiceProvider 加 api'))
    else:
        chunk.append('\n// ---- 以下由 routes/api/v1.php 混合块逐行拆入（P-03 二期）----\n')
    if mw:
        chunk.append('Route::middleware([%s])->group(function () {\n' % ', '.join(mw))
        for x in items:
            chunk.append('    ' + x['text'].strip() + '\n\n')
        chunk.append('});\n')
    else:
        for x in items:
            chunk.append(x['text'].rstrip() + '\n\n')

    d = os.path.dirname(path)
    if d and not os.path.isdir(d):
        os.makedirs(d)
    with io.open(path, 'a' if exists else 'w', encoding='utf-8') as f:
        f.write(''.join(chunk))
    print('写入 %s（%d 条 mw=%s）' % (rel, len(items), list(mw) or '无'))

out = [l for idx, l in enumerate(lines) if idx not in del_lines]
io.open(PATH, 'w', encoding='utf-8').write('\n'.join(out))
print('原文件: %d -> %d 行' % (len(lines), len(out)))
