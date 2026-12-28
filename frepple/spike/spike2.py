#!/usr/bin/env python3
"""下調べ2（2026-12-28）: 材料（在庫・仕入先の日数・入荷の予定）を入れると、frePPLe が発注の案を出し、工程が材料待ちで後ろへ行くか。
  /usr/bin/python3 spike/spike2.py   （frepple/.env の FREPPLE_ADMIN_PASSWORD を読む）"""
import json, os, time, base64, urllib.request, urllib.error
HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
env = dict(l.strip().split('=', 1) for l in open(os.path.join(HERE, '.env')) if '=' in l)
URL = 'http://127.0.0.1:%s' % env.get('FREPPLE_PORT', '18410')
AUTH = 'Basic ' + base64.b64encode(('admin:' + env['FREPPLE_ADMIN_PASSWORD']).encode()).decode()
def call(m, path, body=None):
    req = urllib.request.Request(URL + path, method=m, data=None if body is None else json.dumps(body).encode(),
                                 headers={'Authorization': AUTH, 'Content-Type': 'application/json', 'Accept': 'application/json'})
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            t = r.read().decode(); return r.status, (json.loads(t) if t.strip() else None)
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()[:400]
def task(path):
    st, j = call('POST', path); tid = j['taskid']
    for _ in range(150):
        time.sleep(0.8); s = call('GET', '/execute/api/status/?id=%s' % tid)[1][str(tid)]
        if s['status'] in ('Done', 'Failed', 'Canceled'): return s['status'], s.get('message')
def post(e, body):
    st, j = call('POST', '/api/input/%s/' % e, body)
    print(' ', e, st, '' if st < 300 else j)
task('/execute/api/empty/?all=1')
print('param', call('POST', '/api/common/parameter/', {'name': 'currentdate', 'value': '2026-12-28 08:00:00'})[0])
post('calendar', [{'name': 'worktime', 'defaultvalue': 0}])
post('calendarbucket', {'calendar': 'worktime', 'value': 1, 'priority': 10, 'starttime': '08:00:00', 'endtime': '16:59:00',
     'monday': True, 'tuesday': True, 'wednesday': True, 'thursday': True, 'friday': True, 'saturday': False, 'sunday': False})
post('location', [{'name': 'factory', 'available': 'worktime'}])
post('customer', [{'name': 'customer'}])
post('supplier', [{'name': '紙問屋'}])
post('resource', [{'name': 'P1', 'location': 'factory', 'maximum': 1}])
post('item', [{'name': 'A001'}, {'name': 'A002'}, {'name': 'M-BOARD'}])
post('itemsupplier', {'item': 'M-BOARD', 'supplier': '紙問屋', 'location': 'factory', 'leadtime': '3 00:00:00', 'sizeminimum': 1000, 'sizemultiple': 500})
post('buffer', {'item': 'M-BOARD', 'location': 'factory', 'onhand': 1200})
post('operation', [{'name': 'A001', 'type': 'routing', 'item': 'A001', 'location': 'factory'}, {'name': 'A002', 'type': 'routing', 'item': 'A002', 'location': 'factory'}])
post('operation', [{'name': n + '/10', 'type': 'time_per', 'location': 'factory', 'owner': n, 'priority': 10, 'duration': '00:30:00', 'duration_per': '00:00:02'} for n in ('A001', 'A002')])
for n in ('A001', 'A002'):
    post('operationresource', {'operation': n + '/10', 'resource': 'P1', 'quantity': 1})
    post('operationmaterial', {'operation': n + '/10', 'item': 'M-BOARD', 'quantity': -1.05, 'type': 'start'})
post('demand', [{'name': 'A001', 'item': 'A001', 'location': 'factory', 'customer': 'customer', 'quantity': 1000, 'due': '2026-12-29T17:00:00', 'priority': 5, 'status': 'open'},
                {'name': 'A002', 'item': 'A002', 'location': 'factory', 'customer': 'customer', 'quantity': 2000, 'due': '2026-12-30T17:00:00', 'priority': 5, 'status': 'open'}])
# 入荷の予定（発注済み）
post('purchaseorder', {'reference': 'ARR-1', 'item': 'M-BOARD', 'supplier': '紙問屋', 'location': 'factory', 'quantity': 500, 'enddate': '2026-12-29T08:00:00', 'status': 'confirmed'})
print(task('/execute/api/runplan/?constraint=capa,mfg_lt,po_lt&plantype=1&env=supply'))
for w in call('GET', '/api/input/workorder/?format=json')[1]:
    print(' WO', w['operation'], w['quantity'], w['startdate'], w['enddate'], w['status'])
for p in call('GET', '/api/input/purchaseorder/?format=json')[1]:
    print(' PO', {k: p.get(k) for k in ('reference', 'item', 'supplier', 'quantity', 'startdate', 'enddate', 'status')}, 'pegging', (p.get('plan') or {}).get('pegging'))
for d in call('GET', '/api/input/demand/?format=json')[1]:
    print(' DEMAND', d['name'], d.get('due'), d.get('deliverydate'), d.get('delay'), d.get('plannedquantity'))
