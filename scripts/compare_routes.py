import json

before = json.load(open('/tmp/routes_before.json'))
after = json.load(open('/tmp/routes_after.json'))


def key(r):
    return (r['method'], r['uri'])


def mw(r):
    return tuple(sorted(r.get('middleware') or []))


b = {key(r): r for r in before}
a = {key(r): r for r in after}

missing = [k for k in b if k not in a]
added = [k for k in a if k not in b]
diff_action = [k for k in b if k in a and b[k]['action'] != a[k]['action']]
diff_mw = [k for k in b if k in a and mw(b[k]) != mw(a[k])]

print('迁移前路由数: %d' % len(b))
print('迁移后路由数: %d' % len(a))
print('缺失: %d' % len(missing))
for k in missing[:20]:
    print('   - %s %s' % k)
print('新增: %d' % len(added))
for k in added[:20]:
    print('   + %s %s' % k)
print('action 变化: %d' % len(diff_action))
for k in diff_action[:10]:
    print('   A %s %s -> %s' % (k[0], k[1], a[k]['action']))
print('中间件变化: %d' % len(diff_mw))
for k in diff_mw[:10]:
    print('   M %s %s' % k)
    print('     before: %s' % (b[k].get('middleware'),))
    print('     after : %s' % (a[k].get('middleware'),))

ok = not missing and not added and not diff_action and not diff_mw
print()
print('结论: %s' % ('路由四元组完全一致 ✅' if ok else '存在差异，需人工核对 ❌'))
