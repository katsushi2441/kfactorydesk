"""frePPLe に小さな架空の工場を入れて、計画が API だけで作れるかを試す（つなぎの下調べ）。
使い方: /usr/bin/python3 spike1.py load|plan|show
"""
import sys, json, time, urllib.request, base64
B = 'http://127.0.0.1:18410'
AUTH = 'Basic ' + base64.b64encode(b'admin:admin').decode()

def call(method, path, body=None):
    req = urllib.request.Request(B + path, method=method, data=None if body is None else json.dumps(body).encode(),
                                 headers={'Authorization': AUTH, 'Content-Type': 'application/json', 'Accept': 'application/json'})
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            t = r.read().decode()
            return r.status, (json.loads(t) if t.strip().startswith(('{', '[')) else t)
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()[:600]

def put(entity, rows):
    st, out = call('POST', f'/api/input/{entity}/', rows)
    print(entity, st, '' if st < 300 else out)

RES = ['印刷機1', '製袋機1', 'スリッター1']
# 受注: (番号, 品名, 数量, 納期, [(工程, 機械, 段取り時間h, 1個あたり秒)])
ORDERS = [
    ('2026120001', 'スタンド袋A', 20000, '2027-01-08T17:00:00', [('印刷', '印刷機1', 2, 0.5), ('スリット', 'スリッター1', 1, 0.2), ('製袋', '製袋機1', 1, 0.8)]),
    ('2026120002', '平袋B', 50000, '2027-01-07T17:00:00', [('印刷', '印刷機1', 2, 0.4), ('製袋', '製袋機1', 1, 0.5)]),
    ('2026120003', 'ロール品C', 30000, '2027-01-06T17:00:00', [('印刷', '印刷機1', 3, 0.5), ('スリット', 'スリッター1', 1, 0.2)]),
    ('2026120004', 'スタンド袋D', 10000, '2027-01-09T17:00:00', [('印刷', '印刷機1', 2, 0.5), ('スリット', 'スリッター1', 1, 0.2), ('製袋', '製袋機1', 1, 0.8)]),
]

def dur(sec):
    sec = int(round(sec)); return f'{sec // 3600:02d}:{sec % 3600 // 60:02d}:{sec % 60:02d}'

def load():
    put('location', [{'name': '工場'}])
    put('customer', [{'name': '見本商事'}])
    put('resource', [{'name': r, 'location': '工場', 'maximum': 1} for r in RES])
    put('item', [{'name': o[0], 'description': o[1]} for o in ORDERS])
    ops, opres = [], []
    for no, name, qty, due, steps in ORDERS:
        ops.append({'name': f'{no}', 'type': 'routing', 'item': no, 'location': '工場'})
        for i, (step, res, setup_h, per_s) in enumerate(steps, 1):
            on = f'{no}-{i * 10:02d} {step}'
            # 段取りは工程の前に固定の時間として足す（まず単純な形で試す）
            ops.append({'name': on, 'type': 'time_per', 'location': '工場', 'owner': no, 'priority': i,
                        'duration': dur(setup_h * 3600), 'duration_per': dur(per_s) if per_s >= 1 else f'00:00:{per_s:06.3f}'})
            opres.append({'operation': on, 'resource': res, 'quantity': 1})
    put('operation', [o for o in ops if o['type'] == 'routing'])
    put('operation', [o for o in ops if o['type'] != 'routing'])
    for r in opres: put('operationresource', r)   # まとめて送ると重複と誤判定される（frePPLe 10.0 の実測）。1件ずつ送る
    put('demand', [{'name': no, 'item': no, 'location': '工場', 'customer': '見本商事', 'quantity': qty, 'due': due, 'priority': 10, 'status': 'open'} for no, name, qty, due, steps in ORDERS])

def plan():
    st, out = call('POST', '/execute/api/runplan/?constraint=capa,mfg_lt,po_lt&plantype=1&env=supply')
    print('runplan', st, out)
    tid = out.get('taskid') if isinstance(out, dict) else None
    for _ in range(60):
        time.sleep(2)
        st, s = call('GET', f'/execute/api/status/?id={tid}')
        info = s.get(str(tid), s) if isinstance(s, dict) else s
        print(' ', info.get('status') if isinstance(info, dict) else info)
        if isinstance(info, dict) and (info.get('status') in ('Done', 'Failed', '100%') or info.get('finished') not in (None, 'None')): break

def show():
    st, mos = call('GET', '/api/input/workorder/?format=json')
    if not isinstance(mos, list): print(st, mos); return
    print(len(mos), '件。項目:', sorted(mos[0].keys()) if mos else '')
    for m in sorted(mos, key=lambda m: (str(m.get('startdate')), str(m.get('operation')))):
        print(m.get('reference'), '|', m.get('operation'), '|', m.get('startdate'), '→', m.get('enddate'), '|', m.get('quantity'), m.get('status'), '| 受注', list((m.get('plan') or {}).get('pegging', {}).keys()), '| 資源', [r.get('resource') if isinstance(r, dict) else r for r in (m.get('resources') or [])], '| 遅れ', m.get('delay'))

if __name__ == '__main__':
    {'load': load, 'plan': plan, 'show': show}[sys.argv[1]]()
