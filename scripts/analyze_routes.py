import io, re, collections

path = 'routes/api/v1.php'
src = io.open(path, encoding='utf-8').read()
lines = src.split('\n')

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

MOD_RE = re.compile(r"App\\Modules\\(\w+)\\Controllers")


def info(a, b):
    text = '\n'.join(lines[a:b + 1])
    pm = re.search(r"prefix\('([^']+)'\)", text)
    mw = re.search(r"middleware\(\[([^\]]*)\]\)", text)
    mw2 = re.search(r"middleware\('([^']+)'\)", text)
    mods = MOD_RE.findall(text)
    cnt = collections.Counter(mods)
    subs = re.findall(r"prefix\('([^']+)'\)", text)
    return {
        'start': a + 1,
        'end': b + 1,
        'prefix': pm.group(1) if pm else '-',
        'middleware': (mw.group(1).replace("'", '').replace(' ', '') if mw
                       else (mw2.group(1) if mw2 else '-')),
        'mods': cnt,
        'routes': text.count('Route::'),
        'subs': subs,
    }


rows = [info(a, b) for a, b in blocks]

print('顶层块数:', len(rows))
print()
print('%-10s %-26s %-26s %-6s %s' % ('行范围', 'prefix', '中间件', '条数', '控制器模块(数量)'))
print('-' * 110)
for r in rows:
    mods = ','.join('%s:%d' % (k, v) for k, v in r['mods'].most_common()) or '无控制器'
    print('%-10s %-26s %-26s %-6d %s' % (
        '%d-%d' % (r['start'], r['end']), r['prefix'][:26],
        r['middleware'][:26], r['routes'], mods[:52]))

print()
print('=== 多 prefix 的大块内部结构（>3 个子 prefix）===')
for r in rows:
    if len(r['subs']) > 3:
        print('%d-%d 主prefix=%s 条数=%d 子prefix=%s' % (
            r['start'], r['end'], r['prefix'], r['routes'],
            ','.join(sorted(set(r['subs']))[:14])))
