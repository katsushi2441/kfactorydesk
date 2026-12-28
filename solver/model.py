"""計画の組み直しを OR-Tools（CP-SAT・Apache 2.0）で解く（2026-12-28）。

時刻は「いまからの分」（夜も休みも数える）。稼働している時間の一覧（calendars）を機械ごとに受け取り、工程は稼働の時間の中にだけ置く。
工程は、稼働の切れ目（夜・休み・交替の間）をまたいでよい（止まって、次の稼働から続く）。稼働の時間は、機械ごとに違ってよい（交替勤務・夜勤）。

ねらい（重みで足し合わせる）:
  1. 期限に遅れる分を小さく（いちばん重い）
  2. 前の計画からなるべく動かさない（mode=keep のとき。動かした工程の数と、ずらした分）
  3. 段取りを減らす（同じ「段取りの組」を同じ機械で続けると、段取りが短くなる）
  4. 早く終わるほうを少しだけ好む（決め手が無いときに前へ寄せる）

入力:
  {"mode": "keep"|"pack", "time_limit": 秒, "quiet": 秒（この秒数のあいだ答えが良くならなければ切り上げる。0 か無しなら最後まで）,
   "calendars": {"0": [[始まり, 終わり], …]}, "default_cal": "0",              # 稼働している時間の一覧（時刻は、いまからの分。夜も休みも数える）
   "machines": [{"id": 1, "finite": true, "cal": "0", "blocks": [[開始, 終了], …]}],   # cal=その機械の稼働。blocks=止める時間・動かさない工程がふさぐ時間
   "tools": [{"id": 1, "capacity": 同時に使える数, "blocks": [[開始, 終了]]}],   # 人・金型。工程の "tools": [1] で使う
   "orders": [{"id": 1, "deadline": 分, "priority": 1〜9, "weight": 遅れの重みに掛ける数（無ければ1）, "ready": 分,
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


class Cal:
    """稼働の時間の一覧（いまからの分）。稼働の分だけを数えた軸（0〜total）と、時刻との対応"""

    def __init__(self, segs):
        self.g = sorted((int(a), int(b)) for a, b in segs if int(b) > int(a))
        if not self.g:
            raise ValueError('稼働の時間がありません')
        self.L = [0]
        for a, b in self.g:
            self.L.append(self.L[-1] + b - a)
        self.off = [a - L for (a, _), L in zip(self.g, self.L)]
        self.total = self.L[-1]
        self.end = self.g[-1][1]

    def local(self, t):
        """時刻 t までの、稼働の分"""
        return sum(max(0, min(b, t) - a) for a, b in self.g)

    def to_global(self, md, x, is_end, name):
        """軸の上の位置 x を、時刻にする。始まりは「その稼働の中か、次の稼働の頭」、終わりは「その稼働の中か、ちょうど終わり」"""
        k = len(self.g)
        if k == 1:
            return x + self.off[0]
        idx = md.NewIntVar(0, k - 1, f'k{name}')
        lo = md.NewIntVar(0, self.total, f'kl{name}')
        hi = md.NewIntVar(0, self.total, f'kh{name}')
        off = md.NewIntVar(min(self.off), max(self.off), f'ko{name}')
        md.AddElement(idx, self.L[:-1], lo)
        md.AddElement(idx, self.L[1:], hi)
        md.AddElement(idx, self.off, off)
        if is_end:
            md.Add(x > lo)
            md.Add(x <= hi)
        else:
            md.Add(x >= lo)
            md.Add(x < hi)
        return x + off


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

    # 稼働の時間: 時刻は「いまからの分」（夜も休みも数える）。機械ごとに、稼働している時間の一覧 [[始まり, 終わり], …] を持つ。
    # 機械ごとに「稼働の分だけを数えた軸」を作り、工程はその軸の上で切れ目なく置く（夜や休みは、軸の上では詰まっている）。
    # 工場全体の時刻とは、稼働の一覧で対応づける。こうすると、稼働の時間が機械ごとに違っても、工程が夜や休みをまたげる
    raw = data.get('calendars') or {}
    if isinstance(raw, list):   # 鍵が 0 だけだと、JSON では配列で届く
        raw = dict(enumerate(raw))
    cals = {str(k): Cal(v) for k, v in raw.items()}
    if not cals:   # 稼働の一覧が無いとき（試験・古い呼び出し）: ずっと稼働
        span = 60
        for o in orders:
            span = max(span, int(o.get('ready') or 0), int(o.get('deadline') or 0))
            for s in o['steps']:
                span = max(span, int(s.get('not_before') or 0), int(s.get('prev') or 0))
        for m in machines.values():
            for a, b in m.get('blocks', []):
                span = max(span, int(b))
        cals = {'0': Cal([[0, span + sum(int(s['run']) + int(s['setup']) for _, s in steps) + 60]])}
    default_cal = str(data.get('default_cal') if data.get('default_cal') is not None else next(iter(cals)))
    cal_of = lambda m: cals.get(str(m.get('cal')), cals[default_cal]) if m else cals[default_cal]
    horizon = max(c.end for c in cals.values())

    md = cp_model.CpModel()
    v = {}           # 工程の id => (始まり, 終わり, 段取りの分の変数か定数)。始まり・終わりは工場全体の時刻
    tools = {t['id']: t for t in data.get('tools') or []}
    by_tool = {}     # 人・金型 => その工程の区間（工場全体の時刻）
    by_machine = {}  # 機械 => [(工程, 始まり, 終わり, 段取り, 区間, 段取りが減らせるか, その機械を使う印 か None)]。始まり・終わり・区間は、その機械の軸
    chosen = {}      # 工程の id => {機械: 印}（使える機械が2台以上のとき）
    full_of = {}     # 段取りが減らせる工程の id => (段取りの変数, 全部の分, 続きの分)
    terms = []       # 目的の式
    setup_vars = []
    for o in orders:
        prev_end = None
        for i, s in enumerate(o['steps']):
            sid = s['id']
            lo = min(horizon, max(int(s.get('not_before') or 0), int(o.get('ready') or 0) if i == 0 else 0))
            st = md.NewIntVar(lo, horizon, f's{sid}')
            en = md.NewIntVar(lo, horizon, f'e{sid}')
            full = int(s['setup'])
            same = s.get('setup_same')
            ids = s.get('machines') or ([s['machine']] if s.get('machine') is not None else [])
            cands = [machines[c] for c in dict.fromkeys(ids) if c in machines]
            fin = [m for m in cands if m.get('finite')]
            multi = len(fin) > 1 and len(fin) == len(cands)      # 使える機械が2台以上（外注先が混ざるときは、いまの機械だけ）
            cur = machines.get(s.get('machine'))
            if not multi:
                fin = [cur] if cur and cur.get('finite') else []
            reducible = bool(fin and s.get('key') and same is not None and int(same) < full)
            su = md.NewIntVar(int(same), full, f'u{sid}') if reducible else full
            if reducible:
                full_of[sid] = (su, full, int(same))
            size = su + int(s['run'])
            if s.get('tools'):
                gsize = md.NewIntVar(0, horizon, f'g{sid}')
                giv = md.NewIntervalVar(st, gsize, en, f'i{sid}')
                for t in s['tools']:
                    if t in tools:
                        by_tool.setdefault(t, []).append(giv)
            if prev_end is not None:
                md.Add(st >= prev_end)
            prev_end = en
            v[sid] = (st, en, su)
            setup_vars.append(su)
            if multi:
                chosen[sid] = {}
                for m in fin:
                    c = cal_of(m)
                    lit = md.NewBoolVar(f'p{sid}_{m["id"]}')
                    ls = md.NewIntVar(0, c.total, f'ls{sid}_{m["id"]}')
                    le = md.NewIntVar(0, c.total, f'le{sid}_{m["id"]}')
                    liv = md.NewOptionalIntervalVar(ls, size, le, lit, f'li{sid}_{m["id"]}')
                    md.Add(le == ls + size)   # 使わない機械でも、軸の上の位置は決めておく（下の対応づけが、印に関係なく成り立つように）
                    md.Add(st == c.to_global(md, ls, False, f'{sid}_{m["id"]}s')).OnlyEnforceIf(lit)
                    md.Add(en == c.to_global(md, le, True, f'{sid}_{m["id"]}e')).OnlyEnforceIf(lit)
                    by_machine.setdefault(m['id'], []).append((s, ls, le, su, liv, reducible, lit))
                    chosen[sid][m['id']] = lit
                    md.AddHint(lit, 1 if m['id'] == s.get('machine') else 0)
                md.AddExactlyOne(chosen[sid].values())
            else:
                c = cal_of(cur)
                ls = md.NewIntVar(0, c.total, f'ls{sid}')
                le = md.NewIntVar(0, c.total, f'le{sid}')
                liv = md.NewIntervalVar(ls, size, le, f'li{sid}')
                md.Add(st == c.to_global(md, ls, False, f'{sid}s'))
                md.Add(en == c.to_global(md, le, True, f'{sid}e'))
                if s.get('prev') is not None:
                    md.AddHint(ls, c.local(max(lo, int(s['prev']))))
                if fin:
                    by_machine.setdefault(fin[0]['id'], []).append((s, ls, le, su, liv, reducible, None))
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
        w = W_LATE * (2 if int(o.get('priority') or 5) <= 2 else 1) * max(1, int(o.get('weight') or 1))   # weight=確定の工程より前の工程のまとまり（受注の期限より重く見る）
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
        c = cal_of(machines[mid])
        for a, b in sorted((c.local(int(a)), c.local(int(b))) for a, b in machines[mid].get('blocks', []) if int(b) > int(a)):
            if b <= a:
                continue   # 稼働の外だけをふさぐ時間は、関係ない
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
