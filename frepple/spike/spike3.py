#!/usr/bin/env python3
"""下調べ3（2026-12-28）: 変わった分だけ送るための、消し方・上書きの仕方と、計画のタスクの時間。直前に本体から frePPLe で1回組み直しておく。
  FREPPLE_SECRET=… /usr/bin/python3 frepple/spike/spike3.py"""
import os, json, time, hmac, hashlib, base64, urllib.request, urllib.error
URL = 'http://127.0.0.1:18410'
b = lambda x: base64.urlsafe_b64encode(x).rstrip(b'=').decode()
h = b(json.dumps({'alg': 'HS256', 'typ': 'JWT'}).encode()) + '.' + b(json.dumps({'exp': int(time.time()) + 3600, 'user': 'admin'}).encode())
JWT = h + '.' + b(hmac.new(os.environ['FREPPLE_SECRET'].encode(), h.encode(), hashlib.sha256).digest())
def call(m, path, body=None):
    req = urllib.request.Request(URL + path, method=m, data=None if body is None else json.dumps(body).encode(),
        headers={'Authorization': 'Bearer ' + JWT, 'Content-Type': 'application/json', 'Accept': 'application/json', 'Cookie': 'csrftoken=' + 'a' * 32, 'X-CSRFToken': 'a' * 32})
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            t = r.read().decode(); return r.status, (json.loads(t) if t.strip() else None)
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode()[:300]
def task(path):
    t0 = time.time(); tid = call('POST', path)[1]['taskid']
    while True:
        time.sleep(0.2); s = call('GET', '/execute/api/status/?id=%s' % tid)[1][str(tid)]
        if s['status'] in ('Done', 'Failed', 'Canceled'): return s['status'], round(time.time() - t0, 1), s.get('message')
cnt = lambda e, q='': len(call('GET', '/api/input/%s/?format=json%s' % (e, q))[1])
d = call('GET', '/api/input/demand/?format=json')[1]; no = d[-1]['name']; print('受注', no, '全', len(d))
print('前: operation', cnt('operation'), 'opres', cnt('operationresource'), 'opmat', cnt('operationmaterial'), 'demand', cnt('demand'), 'workorder', cnt('workorder'))
print('DELETE item', call('DELETE', '/api/input/item/%s/' % no))
print('後: operation', cnt('operation'), 'opres', cnt('operationresource'), 'opmat', cnt('operationmaterial'), 'demand', cnt('demand'), 'workorder', cnt('workorder'))
bf = call('GET', '/api/input/buffer/?format=json')[1][0]; print('buffer', {k: bf[k] for k in ('id', 'item', 'location', 'onhand')})
print('PUT buffer 一覧', call('PUT', '/api/input/buffer/', [{'item': bf['item'], 'location': bf['location'], 'onhand': 12345}])[0], call('GET', '/api/input/buffer/%s/?format=json' % bf['id'])[1]['onhand'])
print('PUT buffer 1件', call('PUT', '/api/input/buffer/%s/' % bf['id'], {'item': bf['item'], 'location': bf['location'], 'onhand': float(bf['onhand'])})[0])
print('PUT parameter', call('PUT', '/api/common/parameter/currentdate/', {'name': 'currentdate', 'value': '2026-12-29 08:00:00'})[0])
po = [p for p in call('GET', '/api/input/purchaseorder/?format=json')[1] if p['status'] == 'confirmed']; print('confirmed PO', [p['reference'] for p in po])
if po: print('DELETE PO', call('DELETE', '/api/input/purchaseorder/%s/' % po[0]['reference'])[0])
print('runplan（そのまま）', task('/execute/api/runplan/?constraint=capa,mfg_lt,po_lt&plantype=1&env=supply'))
print('plan.webservice=false', call('POST', '/api/common/parameter/', {'name': 'plan.webservice', 'value': 'false'})[0])
print('runplan（webservice なし）', task('/execute/api/runplan/?constraint=capa,mfg_lt,po_lt&plantype=1&env=supply'))
print('workorder', cnt('workorder'), 'proposed PO', cnt('purchaseorder', '&status=proposed'))
