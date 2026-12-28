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
# 5. 使える機械が2台: 1台に4件が重なる → 2台に分かれて、どちらも期限に間に合う
M3 = [{'id': 1, 'finite': True, 'blocks': []}, {'id': 3, 'finite': True, 'blocks': []}]
def alt(k, key=None): d = step(k, 1, 100, 20, 5 if key else None, key); d['machines'] = [1, 3]; return d
o = [{'id': k, 'deadline': 260, 'priority': 5, 'ready': 0, 'steps': [alt(k)]} for k in range(1, 5)]
r = solve({'mode': 'pack', 'machines': M3, 'orders': o, 'time_limit': 5}); print(5, r['status'], r['steps'])
assert sorted(x[3] for x in r['steps'].values()) == [1, 1, 3, 3] and all(x[1] <= 260 for x in r['steps'].values())
# 6. 動かさない: 前の計画どおりに置けるなら、機械も時刻も変えない
o = [{'id': k, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [dict(alt(k), prev=(k - 1) * 150)]} for k in range(1, 4)]
r = solve({'mode': 'keep', 'machines': M3, 'orders': o, 'time_limit': 5}); print(6, r['steps'])
assert all(r['steps'][str(k)][0] == (k - 1) * 150 and r['steps'][str(k)][3] == 1 for k in range(1, 4))
# 7. 段取りの組と、使える機械: A A B B が2台に分かれるとき、同じ組を同じ機械にまとめる
o = [{'id': k, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [alt(k, key)]} for k, key in enumerate(['A', 'B', 'A', 'B'], 1)]
r = solve({'mode': 'pack', 'machines': M3, 'orders': o, 'time_limit': 8}); print(7, r['steps'], r['stats']['setup_minutes'])
assert r['stats']['setup_minutes'] <= 20 + 5 + 20 + 5
# 8. 人・金型: 2台の機械に1件ずつ。同じ人（同時に1）を使うので、重ならない
M4 = [{'id': 1, 'finite': True, 'blocks': []}, {'id': 2, 'finite': True, 'blocks': []}]
def tl(k, m): d = step(k, m, 100, 20); d['tools'] = [7]; return d
o = [{'id': k, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [tl(k, k)]} for k in (1, 2)]
r = solve({'mode': 'pack', 'machines': M4, 'tools': [{'id': 7, 'capacity': 1, 'blocks': []}], 'orders': o, 'time_limit': 5}); print(8, r['steps'])
a, b = r['steps']['1'], r['steps']['2']; assert a[1] <= b[0] or b[1] <= a[0]
# 9. 同時に2まで使えるなら、重なってよい。動かさない工程が 0〜50 を1つ使っていても、もう1つは空いている
r = solve({'mode': 'pack', 'machines': M4, 'tools': [{'id': 7, 'capacity': 2, 'blocks': [[0, 50]]}], 'orders': o, 'time_limit': 5}); print(9, r['steps'])
a, b = r['steps']['1'], r['steps']['2']; assert sorted([a[0], b[0]]) == [0, 50]
# 10. 機械のふさがる時間どうしが重なっていても組める（確定の工程が、止める時間をまたぐとき）
r = solve({'mode': 'keep', 'machines': [{'id': 1, 'finite': True, 'blocks': [[0, 100], [50, 200], [150, 180]]}], 'orders': [{'id': 1, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [step(1, 1, 50, 10)]}], 'time_limit': 5})
print(10, r['steps']); assert r['steps']['1'][0] == 200
# 11. 稼働の時間: 0〜100 と 500〜600 だけ動く機械に 150分の工程 → 0 に始めて、夜をまたいで 550 に終わる
C = {'0': [[0, 100], [500, 600], [1000, 2000]]}
r = solve({'mode': 'pack', 'calendars': C, 'default_cal': '0', 'machines': [{'id': 1, 'finite': True, 'cal': '0', 'blocks': []}], 'orders': [{'id': 1, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [step(1, 1, 140, 10)]}], 'time_limit': 5})
print(11, r['steps']); assert r['steps']['1'][:2] == [0, 550]
# 12. 稼働が違う2台: 機械1（昼だけ）で 120分 → 機械2（ずっと稼働）で 50分。機械1は夜をまたぎ、機械2は夜のうちに続けられる
C = {'d': [[0, 100], [500, 1000]], 'n': [[0, 1000]]}
M = [{'id': 1, 'finite': True, 'cal': 'd', 'blocks': []}, {'id': 2, 'finite': True, 'cal': 'n', 'blocks': []}]
r = solve({'mode': 'pack', 'calendars': C, 'default_cal': 'd', 'machines': M, 'orders': [{'id': 1, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [step(1, 1, 110, 10), step(2, 2, 40, 10)]},
    {'id': 2, 'deadline': 5000, 'priority': 5, 'ready': 100, 'steps': [step(3, 2, 200, 10)]}], 'time_limit': 5})
print(12, r['steps']); assert r['steps']['1'][:2] == [0, 520] and r['steps']['3'][:2] == [100, 310] and r['steps']['2'][:2] == [520, 570]
# 13. 稼働の外に用意ができた工程は、次の稼働の頭から（100 に用意 → 500 に始まる）
r = solve({'mode': 'pack', 'calendars': C, 'default_cal': 'd', 'machines': M, 'orders': [{'id': 1, 'deadline': 5000, 'priority': 5, 'ready': 100, 'steps': [step(1, 1, 40, 10)]}], 'time_limit': 5})
print(13, r['steps']); assert r['steps']['1'][:2] == [500, 550]
# 14. 代わりの機械: 昼だけの機械1だと期限（200）に遅れる 150分の工程 → 夜も動く機械2を選ぶ
o = step(1, 1, 140, 10); o['machines'] = [1, 2]
r = solve({'mode': 'keep', 'calendars': C, 'default_cal': 'd', 'machines': M, 'orders': [{'id': 1, 'deadline': 200, 'priority': 5, 'ready': 0, 'steps': [o]}], 'time_limit': 5})
print(14, r['steps']); assert r['steps']['1'] == [0, 150, 10, 2]
# 15. 止める時間（機械1の 520〜560）は、稼働の軸に直してよける（稼働の外の 200〜300 は関係ない）
M[0]['blocks'] = [[520, 560], [200, 300]]
r = solve({'mode': 'pack', 'calendars': C, 'default_cal': 'd', 'machines': M, 'orders': [{'id': 1, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [step(1, 1, 100, 10)]}, {'id': 2, 'deadline': 5000, 'priority': 5, 'ready': 0, 'steps': [step(2, 1, 20, 10)]}], 'time_limit': 5})
print(15, r['steps']); a, b = r['steps']['1'], r['steps']['2']; assert b[:2] == [0, 30] and a[:2] == [560, 670]   # 110分の工程は、止める時間をまたげないので、そのあとへ
# 16. 確定の工程より前の工程のまとまり（weight 10）は、急ぎの受注より先に置く（同じ機械・どちらも 100 が期限）
M1 = [{'id': 1, 'finite': True, 'blocks': []}]
o = [{'id': 1, 'deadline': 100, 'priority': 1, 'ready': 0, 'steps': [step(1, 1, 90, 10)]}, {'id': '2-10', 'deadline': 100, 'priority': 5, 'weight': 10, 'ready': 0, 'steps': [step(2, 1, 90, 10)]}]
r = solve({'mode': 'pack', 'machines': M1, 'orders': o, 'time_limit': 5}); print(16, r['steps']); assert r['steps']['2'][:2] == [0, 100] and r['steps']['1'][0] == 100
o[1].pop('weight'); r = solve({'mode': 'pack', 'machines': M1, 'orders': o, 'time_limit': 5}); assert r['steps']['1'][:2] == [0, 100]   # 重みが無ければ、急ぎの受注が先
print('ok')
