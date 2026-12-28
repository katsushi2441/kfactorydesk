#!/usr/bin/env python3
"""直近の組み直しで、frePPLe のどの段階に何秒かかったかを、frePPLe の要求の記録から数える（2026-12-28）。
  docker exec kfactorydesk-frepple-frepple-1 sh -c 'grep GuzzleHttp /var/log/apache2/access.log | tail -n 600' | /usr/bin/python3 frepple/spike/timing.py"""
import sys, re, collections, datetime as d
rows = []
for l in sys.stdin:
    m = re.search(r'\[\d+/\w+/\d+:(\d+:\d+:\d+)[^\]]*\] "(\w+) (\S+)', l)
    if m: rows.append((d.datetime.strptime(m.group(1), '%H:%M:%S'), m.group(2), m.group(3)))
i = max(k for k, r in enumerate(rows) if 'empty' in r[2] and r[1] == 'POST'); rows = rows[i:]
j = [k for k, r in enumerate(rows) if 'runplan' in r[2]][0]
e = [k for k, r in enumerate(rows) if 'purchaseorder' in r[2] and r[1] == 'GET'][-1]
fp = [k for k, r in enumerate(rows) if r[1] == 'POST' and r[2].startswith('/api/')][0]
imp = [k for k, r in enumerate(rows) if 'importfromfolder' in r[2]]; imp = imp[0] if imp else j
s = lambda a, b: (rows[b][0] - rows[a][0]).seconds
st = lambda a, b: sum(1 for r in rows[a:b] if 'status' in r[2])
posts = [r for r in rows[fp:imp] if r[1] == 'POST']
print('空にする', s(0, fp), '秒（問い合わせ', st(0, fp), '回）')
print('データを送る', s(fp, imp), '秒・POST', len(posts), '回', collections.Counter(r[2].split('/')[3] for r in posts).most_common(3))
print('入荷予定の取り込み', s(imp, j), '秒（問い合わせ', st(imp, j), '回）')
print('計画を走らせて読む', s(j, e), '秒（問い合わせ', st(j, e), '回）')
print('合計', s(0, e), '秒')
