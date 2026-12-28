"""計画の組み直しを OR-Tools（CP-SAT・Apache 2.0）で解く（2026-12-28）。

時間は「稼働の分」（いまからの、稼働している時間だけを数えた分）。夜や休みは本体が外してから渡すので、ここでは1本の続いた時間として扱う。

ねらい（重みで足し合わせる）:
  1. 期限に遅れる分を小さく（いちばん重い）
  2. 前の計画からなるべく動かさない（mode=keep のとき。動かした工程の数と、ずらした分）
  3. 段取りを減らす（同じ「段取りの組」を同じ機械で続けると、段取りが短くなる）
  4. 早く終わるほうを少しだけ好む（決め手が無いときに前へ寄せる）

入力:
  {"mode": "keep"|"pack", "time_limit": 秒,
   "machines": [{"id": 1, "finite": true, "blocks": [[開始, 終了], …]}],        # blocks=止める時間・動かさない工程がふさぐ時間
   "orders": [{"id": 1, "deadline": 分, "priority": 1〜9, "ready": 分,
               "steps": [{"id": 10, "machine": 1 か null, "run": 分, "setup": 分, "setup_same": 分 か null, "key": "組" か null,
                          "not_before": 分, "prev": 前の計画の開始（分）か null}]}]}
出力:
  {"status": "optimal"|"feasible", "steps": {"10": [開始, 終了, 段取りの分]}, "stats": {…}}
"""
from ortools.sat.python import cp_model

W_LATE = 1000        # 遅れ1分
W_SETUP = 20         # 段取り1分
W_MOVED = 300        # 動かした工程1件（keep）
W_SHIFT = 4          # ずらした1分（keep）
W_END = 1            # 受注の終わり1分（前へ寄せる）
MAX_CIRCUIT = 120    # 1台にこれより多い工程があるときは、段取りの並べかえをしない（時間がかかりすぎる）


def solve(data: dict) -> dict:
    mode = 'pack' if data.get('mode') == 'pack' else 'keep'
    limit = max(1.0, min(60.0, float(data.get('time_limit') or 15)))
    machines = {m['id']: m for m in data.get('machines', [])}
    orders = data.get('orders', [])
    steps = [(o, s) for o in orders for s in o['steps']]
    if not steps:
        return {'status': 'optimal', 'steps': {}, 'stats': {'steps': 0}}
    if len(steps) > 5000:
        raise ValueError('工程が多すぎます（5000件まで）')

    horizon = 60
    for o in orders:
        horizon = max(horizon, int(o.get('ready') or 0), int(o.get('deadline') or 0))
        for s in o['steps']:
            horizon = max(horizon, int(s.get('not_before') or 0), int(s.get('prev') or 0))
    for m in machines.values():
        for a, b in m.get('blocks', []):
            horizon = max(horizon, int(b))
    horizon += sum(int(s['run']) + int(s['setup']) for _, s in steps) + 60

    md = cp_model.CpModel()
    v = {}           # 工程の id => (段取りの始まり, 終わり, 段取りの分の変数か定数)
    by_machine = {}
    terms = []       # 目的の式
    setup_vars = []
    for o in orders:
        prev_end = None
        for i, s in enumerate(o['steps']):
            sid = s['id']
            lo = max(int(s.get('not_before') or 0), int(o.get('ready') or 0) if i == 0 else 0)
            st = md.NewIntVar(lo, horizon, f's{sid}')
            en = md.NewIntVar(lo, horizon, f'e{sid}')
            full = int(s['setup'])
            same = s.get('setup_same')
            m = machines.get(s.get('machine'))
            reducible = bool(m and m.get('finite') and s.get('key') and same is not None and int(same) < full)
            su = md.NewIntVar(int(same), full, f'u{sid}') if reducible else full
            size = su + int(s['run'])
            iv = md.NewIntervalVar(st, size, en, f'i{sid}')
            if prev_end is not None:
                md.Add(st >= prev_end)
            prev_end = en
            v[sid] = (st, en, su)
            setup_vars.append(su)
            if m and m.get('finite'):
                by_machine.setdefault(m['id'], []).append((s, st, en, su, iv, reducible))
            # 前の計画から動かさない
            if mode == 'keep' and s.get('prev') is not None:
                p = max(lo, int(s['prev']))
                d = md.NewIntVar(0, horizon, f'd{sid}')
                md.AddAbsEquality(d, st - p)
                mv = md.NewBoolVar(f'm{sid}')
                md.Add(d == 0).OnlyEnforceIf(mv.Not())
                md.Add(d >= 1).OnlyEnforceIf(mv)
                terms.append(W_SHIFT * d)
                terms.append(W_MOVED * mv)
            md.AddHint(st, max(lo, int(s['prev'])) if s.get('prev') is not None else lo)
        # 遅れと、終わりの早さ
        late = md.NewIntVar(0, horizon, f'late{o["id"]}')
        md.Add(late >= prev_end - int(o['deadline']))
        w = W_LATE * (2 if int(o.get('priority') or 5) <= 2 else 1)
        terms.append(w * late)
        terms.append(W_END * prev_end)

    for mid, rows in by_machine.items():
        ivs = [r[4] for r in rows]
        for k, (a, b) in enumerate(machines[mid].get('blocks', [])):
            a, b = int(a), int(b)
            if b > a:
                ivs.append(md.NewIntervalVar(a, b - a, b, f'b{mid}_{k}'))
        md.AddNoOverlap(ivs)
        red = [r for r in rows if r[5]]
        if not red:
            continue
        if len(rows) > MAX_CIRCUIT:
            for r in red:
                md.Add(r[3] == int(r[0]['setup']))
            continue
        # 並び順（0 は、はじめと終わりを表す点）。i の次が j で、段取りの組が同じなら、j の段取りが短くなる
        n = len(rows)
        arcs = []
        same_in = {j: [] for j in range(n)}
        for i in range(n):
            arcs.append((0, i + 1, md.NewBoolVar(f'a{mid}_0_{i}')))
            arcs.append((i + 1, 0, md.NewBoolVar(f'a{mid}_{i}_0')))
            for j in range(n):
                if i == j:
                    continue
                lit = md.NewBoolVar(f'a{mid}_{i}_{j}')
                arcs.append((i + 1, j + 1, lit))
                md.Add(rows[j][1] >= rows[i][2]).OnlyEnforceIf(lit)   # j の段取りは、i が終わってから
                if rows[j][5] and rows[i][0].get('key') == rows[j][0].get('key'):
                    same_in[j].append(lit)
        md.AddCircuit(arcs)
        for j in range(n):
            if rows[j][5]:
                full, same = int(rows[j][0]['setup']), int(rows[j][0]['setup_same'])
                md.Add(rows[j][3] == full - (full - same) * sum(same_in[j]))

    terms += [W_SETUP * u for u in setup_vars if not isinstance(u, int)]
    md.Minimize(sum(terms))
    sv = cp_model.CpSolver()
    sv.parameters.max_time_in_seconds = limit
    sv.parameters.num_search_workers = int(data.get('workers') or 8)
    sv.parameters.random_seed = 1
    st = sv.Solve(md)
    if st not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
        raise RuntimeError('計画が作れませんでした（' + sv.StatusName(st) + '）')
    out = {}
    setup_total = setup_full = 0
    for o in orders:
        for s in o['steps']:
            a, b, u = v[s['id']]
            uu = u if isinstance(u, int) else int(sv.Value(u))
            out[str(s['id'])] = [int(sv.Value(a)), int(sv.Value(b)), uu]
            m = machines.get(s.get('machine'))
            if m and m.get('finite'):   # 外注先の「段取り」の欄は戻るまでの時間なので、合計に入れない
                setup_total += uu
                setup_full += int(s['setup'])
    return {'status': 'optimal' if st == cp_model.OPTIMAL else 'feasible', 'steps': out,
            'stats': {'steps': len(steps), 'setup_minutes': setup_total, 'setup_minutes_full': setup_full, 'objective': sv.ObjectiveValue(), 'seconds': round(sv.WallTime(), 2), 'mode': mode}}
