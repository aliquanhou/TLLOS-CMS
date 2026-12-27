# -*- coding: utf-8 -*-
"""分析 v1.php 里尚未迁移的混合块：行形态、可解析性、模块分布"""
import io
import re
import collections

PATH = 'routes/api/v1.php'
src = io.open(PATH, encoding='utf-8').read()
lines = src.split('\n')

# 切顶层块
blocks = []
depth = 0
start = None
for i, l in enumerate(lines):
    opens = l.count('{')
    closes = l.count('}')
    if depth == 0 and start is None and ('Route::' in l) :
        start = i
    if start is not None:
        depth += opens - closes
        if depth <= 0 and ('}' in l or ');' in l):
            blocks.append((start, i))
            start = None
            depth = 0

VERB = re.compile(r"Route::(get|post|put|patch|delete|options|any)\s*\(\s*'([^']*)'|Route::(get|post|put|patch|delete|options|any)\s*\(\s*\"([^\"]*)\"")
CTRL = re.compile(r"App\\Modules\\(\w+)\\Controllers\\")
SPECIAL = re.compile(r"Route::(apiResource|resource|match|redirect|fallback|view|group|prefix|middleware|withoutMiddleware)")

report = []
for a, b in blocks:
    text = '\n'.join(lines[a:b + 1])
    # 只看跨多行或含大量语句的块
    n_stmt = len(re.findall(r"Route::(?:get|post|put|patch|delete|options|any)\s*\(", text))
    n_special = len(SPECIAL.findall(text))
    n_closure = len(re.findall(r"function\s*\(", text))
    n_multi = len([l for l in lines[a:b + 1] if l.strip() and not l.strip().startswith('//') and not re.match(r"\s*Route::(get|post|put|patch|delete|options|any)\s*\(", l)])
    report.append((a + 1, b + 1, n_stmt, n_special, n_closure, n_multi))

print('%-14s %6s %6s %6s %6s' % ('行范围', 'verb数', '特殊', '闭包', '非verb行'))
for r in report:
    print('%-14s %6d %6d %6d %6d' % ('%d-%d' % (r[0], r[1]), r[2], r[3], r[4], r[5]))

print()
print('=== 单条 verb 行是否"可独立搬迁"统计 ===')
ok = 0
bad = []
for a, b in blocks:
    for i in range(a, b + 1):
        s = lines[i].strip()
        if not s.startswith('Route::'):
            continue
        if not re.match(r"Route::(get|post|put|patch|delete|options|any)\s*\(", s):
            bad.append((i + 1, s[:100]))
            continue
        if 'function (' in s or 'function(' in s:
            bad.append((i + 1, '[闭包] ' + s[:90]))
            continue
        mods = set(CTRL.findall(s))
        if len(mods) != 1:
            bad.append((i + 1, '[模块数=%d] %s' % (len(mods), s[:90])))
            continue
        ok += 1
print('可独立搬迁的 verb 行: %d' % ok)
print('需人工处理的行: %d' % len(bad))
for ln, s in bad[:40]:
    print('  %d: %s' % (ln, s))
