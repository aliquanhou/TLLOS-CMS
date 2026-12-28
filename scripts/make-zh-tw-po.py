# -*- coding: utf-8 -*-
"""把 zh_CN 的 PO 转成 zh_TW（台湾正体）。

规则：
  · msgid 一律不动（它是语义 key，改了整站就对不上）
  · 只转 msgstr，用 OpenCC s2twp（含「软件→軟體」这类词汇转换）
  · PO 头 Language 改成 zh_TW
  · 多行 msgstr（msgstr "" 后跟若干 "..." 续行）逐行转，拼接关系不变
"""
import os
import re
from opencc import OpenCC

cc = OpenCC('s2twp')
here = os.path.dirname(os.path.abspath(__file__))
po_root = os.path.abspath(os.path.join(here, '..', 'backend', 'app', 'Modules', 'LanguagePack', 'po'))

RE_MSGSTR = re.compile(r'^msgstr "((?:[^"\\]|\\.)*)"\s*$')
RE_CONT = re.compile(r'^"((?:[^"\\]|\\.)*)"\s*$')


def convert(name):
    src = os.path.join(po_root, 'zh_CN', name)
    dst_dir = os.path.join(po_root, 'zh_TW')
    os.makedirs(dst_dir, exist_ok=True)
    dst = os.path.join(dst_dir, name)

    with open(src, encoding='utf-8') as f:
        lines = f.readlines()

    out = []
    in_msgstr = False
    for line in lines:
        if line.startswith('"Language: zh_CN'):
            line = line.replace('zh_CN', 'zh_TW')

        m = RE_MSGSTR.match(line)
        if m:
            in_msgstr = True
            body = m.group(1)
            # msgstr "" 是「下面跟续行」的标记，本身不动
            if body:
                line = 'msgstr "' + cc.convert(body) + '"\n'
            out.append(line)
            continue

        if in_msgstr:
            c = RE_CONT.match(line)
            if c:
                body = c.group(1)
                if body:
                    line = '"' + cc.convert(body) + '"\n'
                out.append(line)
                continue
            in_msgstr = False

        out.append(line)

    with open(dst, 'w', encoding='utf-8', newline='\n') as f:
        f.writelines(out)
    print('%-12s %5d 行 -> %s' % (name, len(out), dst))


for n in ('site.po', 'admin.po', 'console.po'):
    convert(n)
