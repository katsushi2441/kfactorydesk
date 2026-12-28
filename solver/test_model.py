"""model.py の小さな確かめ。 .venv/bin/python test_model.py"""
from model import solve
def step(i, m, run, setup=30, same=None, key=None, prev=None, nb=0): return {'id': i, 'machine': m, 'run': run, 'setup': setup, 'setup_same': same, 'key': key, 'prev': prev, 'not_before': nb}
M = [{'id': 1, 'finite': True, 'blocks': []}, {'id': 2, 'finite': False, 'blocks': []}]
# 1. 段取り: A B A B の順に期限が来るが、余裕があれば A A B B に並べて段取りを減らす
o = [{'id': k, 'deadline': 2000, 'priority': 5, 'ready': 0, 'steps': [step(k, 1, 60, 60, 10, key)]} for k, key in enumerate(['A', 'B', 'A', 'B'], 1)]
r = solve({'mode': 'pack', 'machines': M, 'orders': o, 'time_limit': 5}); print(1, r['status'], r['steps'], r['stats']['setup_minutes'])
assert r['stats']['setup_minutes'] == 60 + 10 + 60 + 10
# 2. 動かさない: 前の計画が 0,200,400,600。機械が 100〜300 で止まる → 重なる1件だけが動く
o = [{'id': k, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [step(k, 1, 60, 30, None, None, prev=(k - 1) * 200)]} for k in range(1, 5)]
M2 = [{'id': 1, 'finite': True, 'blocks': [[100, 300]]}]
r = solve({'mode': 'keep', 'machines': M2, 'orders': o, 'time_limit': 5}); print(2, r['status'], r['steps'])
moved = [k for k in range(1, 5) if r['steps'][str(k)][0] != (k - 1) * 200]; assert moved == [2], moved
# 3. 期限が先: 段取りが減っても、遅れるなら並べかえない
o = [{'id': 1, 'deadline': 130, 'priority': 5, 'ready': 0, 'steps': [step(1, 1, 60, 60, 10, 'A')]}, {'id': 2, 'deadline': 260, 'priority': 5, 'ready': 0, 'steps': [step(2, 1, 60, 60, 10, 'B')]},
     {'id': 3, 'deadline': 2000, 'priority': 5, 'ready': 0, 'steps': [step(3, 1, 60, 60, 10, 'A')]}]
r = solve({'mode': 'pack', 'machines': M, 'orders': o, 'time_limit': 5}); print(3, r['status'], r['steps'])
assert r['steps']['1'][1] <= 130 and r['steps']['2'][1] <= 260
# 4. 外注（能力を数えない）と、次の工程の not_before
o = [{'id': 1, 'deadline': 3000, 'priority': 5, 'ready': 50, 'steps': [step(1, 1, 60), step(2, 2, 1080, 0), step(3, 1, 40, 20, nb=1500)]}]
r = solve({'mode': 'pack', 'machines': M, 'orders': o, 'time_limit': 5}); print(4, r['steps'])
assert r['steps']['1'][0] >= 50 and r['steps']['3'][0] >= 1500 and r['steps']['2'][0] >= r['steps']['1'][1]
print('ok')
