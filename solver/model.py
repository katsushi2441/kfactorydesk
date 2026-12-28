"""計画の組み直しを OR-Tools（CP-SAT・Apache 2.0）で解く（2026-12-28）。

時間は「稼働の分」（いまからの、稼働している時間だけを数えた分）。夜や休みは本体が外してから渡すので、ここでは1本の続いた時間として扱う。

ねらい（重みで足し合わせる）:
  1. 期限に遅れる分を小さく（いちばん重い）
  2. 前の計画からなるべく動かさない（mode=keep のとき。動かした工程の数と、ずらした分）
  3. 段取りを減らす（同じ「段取りの組」を同じ機械で続けると、段取りが短くなる）
  4. 早く終わるほうを少しだけ好む（決め手が無いときに前へ寄せる）

入力:
  {"mode": "keep"|"pack", "time_limit": 秒, "quiet": 秒（この秒数のあいだ答えが良くならなければ切り上げる。0 か無しなら最後まで）,
   "machines": [{"id": 1, "finite": true, "blocks": [[開始, 終了], …]}],        # blocks=止める時間・動かさない工程がふさぐ時間
   "tools": [{"id": 1, "capacity": 同時に使える数, "blocks": [[開始, 終了]]}],   # 人・金型。工程の "tools": [1] で使う
   "orders": [{"id": 1, "deadline": 分, "priority": 1〜9, "ready": 分,
               "steps": [{"id": 10, "machine": 1 か null（いまの機械）, "machines": [1, 2]（使える機械。無ければ machine だけ）, "run": 分, "setup": 分, "setup_same": 分 か null, "key": "組" か null,
                          "not_before": 分, "prev": 前の計画の開始（分）か null}]}]}
出力:
  {"status": "optimal"|"feasible", "steps": {"10": [開始, 終了, 段取りの分, 選んだ機械]}, "stats": {…}}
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
    tools = {t['id']: t for t in data.get('tools') or []}
    by_tool = {}     # 人・金型 => その工程の区間
    by_machine = {}  # 機械 => [(工程, 始まり, 終わり, 段取り, 区間, 段取りが減らせるか, その機械を使う印 か None)]
    chosen = {}      # 工程の id => {機械: 印}（使える機械が2台以上のとき）
    full_of = {}     # 段取りが減らせる工程の id => (段取りの変数, 全部の分, 続きの分)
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
            ids = s.get('machines') or ([s['machine']] if s.get('machine') is not None else [])
            cands = [machines[c] for c in dict.fromkeys(ids) if c in machines]
            fin = [m for m in cands if m.get('finite')]
            multi = len(fin) > 1 and len(fin) == len(cands)      # 使える機械が2台以上（外注先が混ざるときは、いまの機械だけ）
            if not multi:
                cur = machines.get(s.get('machine'))
                fin = [cur] if cur and cur.get('finite') else []
            reducible = bool(fin and s.get('key') and same is not None and int(same) < full)
            su = md.NewIntVar(int(same), full, f'u{sid}') if reducible else full
            if reducible:
                full_of[sid] = (su, full, int(same))
            size = su + int(s['run'])
            iv = md.NewIntervalVar(st, size, en, f'i{sid}')
            for t in s.get('tools') or []:
                if t in tools:
                    by_tool.setdefault(t, []).append(iv)
            if prev_end is not None:
                md.Add(st >= prev_end)
            prev_end = en
            v[sid] = (st, en, su)
            setup_vars.append(su)
            if multi:
                chosen[sid] = {}
                for m in fin:
                    lit = md.NewBoolVar(f'p{sid}_{m["id"]}')
                    by_machine.setdefault(m['id'], []).append((s, st, en, su, md.NewOptionalIntervalVar(st, size, en, lit, f'i{sid}_{m["id"]}'), reducible, lit))
                    chosen[sid][m['id']] = lit
                    md.AddHint(lit, 1 if m['id'] == s.get('machine') else 0)
                md.AddExactlyOne(chosen[sid].values())
            elif fin:
                by_machine.setdefault(fin[0]['id'], []).append((s, st, en, su, iv, reducible, None))
            # 前の計画から動かさない（時刻が変わる・機械が変わる、のどちらも「動いた」）
            if mode == 'keep' and s.get('prev') is not None:
                p = max(lo, int(s['prev']))
                d = md.NewIntVar(0, horizon, f'd{sid}')
                md.AddAbsEquality(d, st - p)
                mv = md.NewBoolVar(f'm{sid}')
                md.Add(d == 0).OnlyEnforceIf(mv.Not())
                if multi and s.get('machine') in chosen[sid]:
                    md.AddImplication(chosen[sid][s['machine']].Not(), mv)
                terms.append(W_SHIFT * d)
                terms.append(W_MOVED * mv)
            md.AddHint(st, max(lo, int(s['prev'])) if s.get('prev') is not None else lo)
        # 遅れと、終わりの早さ
        late = md.NewIntVar(0, horizon, f'late{o["id"]}')
        md.Add(late >= prev_end - int(o['deadline']))
        w = W_LATE * (2 if int(o.get('priority') or 5) <= 2 else 1)
        terms.append(w * late)
        terms.append(W_END * prev_end)

    # 人・金型: 同時に使える数を超えて重ねない。動かさない工程が使う時間は、その分だけ先にふさぐ
    for tid, ivs in by_tool.items():
        cap = max(1, int(tools[tid].get('capacity') or 1))
        demands = [1] * len(ivs)
        blocks = [(int(a), int(b)) for a, b in tools[tid].get('blocks') or [] if int(b) > int(a)]
        ev = sorted({x for a, b in blocks for x in (a, b)})
        for k, (a, b) in enumerate(zip(ev, ev[1:])):
            c = sum(1 for x, y in blocks if x <= a and y >= b)
            if c:
                ivs.append(md.NewIntervalVar(a, b - a, b, f't{tid}_{k}'))
                demands.append(min(c, cap))
        if cap == 1:
            md.AddNoOverlap(ivs)
        else:
            md.AddCumulative(ivs, demands, cap)

    same_in = {sid: [] for sid in full_of}   # その工程の直前が同じ組、という並びの印（どの機械でも）
    no_circuit = set()
    for mid, rows in by_machine.items():
        ivs = [r[4] for r in rows]
        # ふさがっている時間どうしが重なることがある（確定の工程が、止める時間をまたぐ など）。まとめてから入れる
        merged = []
        for a, b in sorted((int(a), int(b)) for a, b in machines[mid].get('blocks', []) if int(b) > int(a)):
            if merged and a <= merged[-1][1]:
                merged[-1][1] = max(merged[-1][1], b)
            else:
                merged.append([a, b])
        for k, (a, b) in enumerate(merged):
            ivs.append(md.NewIntervalVar(a, b - a, b, f'b{mid}_{k}'))
        md.AddNoOverlap(ivs)
        if not any(r[5] for r in rows):
            continue
        if len(rows) > MAX_CIRCUIT:
            no_circuit.update(r[0]['id'] for r in rows if r[5])
            continue
        # 並び順（0 は、はじめと終わりを表す点）。i の次が j で、段取りの組が同じなら、j の段取りが短くなる。
        # この機械を使わない工程は、自分から自分への矢印で、並びから外す
        n = len(rows)
        arcs = []
        if all(r[6] is not None for r in rows):
            arcs.append((0, 0, md.NewBoolVar(f'a{mid}_none')))   # この機械に1件も来ない
        for i in range(n):
            if rows[i][6] is not None:
                arcs.append((i + 1, i + 1, rows[i][6].Not()))
            arcs.append((0, i + 1, md.NewBoolVar(f'a{mid}_0_{i}')))
            arcs.append((i + 1, 0, md.NewBoolVar(f'a{mid}_{i}_0')))
            for j in range(n):
                if i == j:
                    continue
                lit = md.NewBoolVar(f'a{mid}_{i}_{j}')
                arcs.append((i + 1, j + 1, lit))
                md.Add(rows[j][1] >= rows[i][2]).OnlyEnforceIf(lit)   # j の段取りは、i が終わってから
                if rows[j][5] and rows[i][0].get('key') == rows[j][0].get('key'):
                    same_in[rows[j][0]['id']].append(lit)
        md.AddCircuit(arcs)
    for sid, (su, full, same) in full_of.items():
        if sid in no_circuit:
            md.Add(su == full)
        else:
            md.Add(su == full - (full - same) * sum(same_in[sid]))

    terms += [W_SETUP * u for u in setup_vars if not isinstance(u, int)]
    md.Minimize(sum(terms))
    sv = cp_model.CpSolver()
    sv.parameters.max_time_in_seconds = limit
    sv.parameters.num_search_workers = int(data.get('workers') or 8)
    sv.parameters.random_seed = 1
    # 答えが良くならなくなったら切り上げる（"quiet" 秒のあいだ良くならなければ止める。手直しのあとを待たせない）
    quiet = float(data.get('quiet') or 0)
    if quiet > 0:
        import threading, time

        class Watch(cp_model.CpSolverSolutionCallback):
            def __init__(self):
                super().__init__()
                self.last = None

            def on_solution_callback(self):
                self.last = time.time()

        cb = Watch()
        done = threading.Event()

        def guard():
            while not done.wait(0.2):
                if cb.last is not None and time.time() - cb.last > quiet:
                    sv.StopSearch()
                    return
        threading.Thread(target=guard, daemon=True).start()
        st = sv.Solve(md, cb)
        done.set()
    else:
        st = sv.Solve(md)
    if st not in (cp_model.OPTIMAL, cp_model.FEASIBLE):
        raise RuntimeError('計画が作れませんでした（' + sv.StatusName(st) + '）')
    out = {}
    setup_total = setup_full = 0
    for o in orders:
        for s in o['steps']:
            a, b, u = v[s['id']]
            uu = u if isinstance(u, int) else int(sv.Value(u))
            mid = s.get('machine')
            if s['id'] in chosen:
                mid = next(k for k, lit in chosen[s['id']].items() if sv.Value(lit))
            out[str(s['id'])] = [int(sv.Value(a)), int(sv.Value(b)), uu, mid]
            m = machines.get(mid)
            if m and m.get('finite'):   # 外注先の「段取り」の欄は戻るまでの時間なので、合計に入れない
                setup_total += uu
                setup_full += int(s['setup'])
    return {'status': 'optimal' if st == cp_model.OPTIMAL else 'feasible', 'steps': out,
            'stats': {'steps': len(steps), 'setup_minutes': setup_total, 'setup_minutes_full': setup_full, 'objective': sv.ObjectiveValue(), 'seconds': round(sv.WallTime(), 2), 'mode': mode}}
