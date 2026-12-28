#!/usr/bin/env python3
"""下調べ3b: 機械の稼働の付けかえ・在庫の上書き・工程の消し方。spike3.py のあとに動かす。"""
import os, urllib.parse
s = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'spike3.py')).read()
exec(s[:s.index("d = call('GET', '/api/input/demand/")])
q = urllib.parse.quote
r = call('GET', '/api/input/resource/?format=json')[1][0]; print('resource', r['name'], r.get('available'))
for m in ('PATCH', 'PUT'):
    print(m, 'resource 1件', call(m, '/api/input/resource/%s/' % q(r['name']), {'name': r['name'], 'location': 'factory', 'maximum': 1, 'available': 'worktime'})[0])
print('PUT resource 一覧', call('PUT', '/api/input/resource/', [{'name': r['name'], 'location': 'factory', 'available': 'worktime'}]))
bf = call('GET', '/api/input/buffer/?format=json')[1][0]
for m, path, body in (('PATCH', '/api/input/buffer/%s/' % bf['id'], {'onhand': 111}), ('PUT', '/api/input/buffer/', [{'id': bf['id'], 'item': bf['item'], 'location': bf['location'], 'onhand': 222}]),
                      ('POST', '/api/input/buffer/', {'item': bf['item'], 'location': bf['location'], 'onhand': 333})):
    print(m, path, call(m, path, body)[0], [(x['id'], x['onhand']) for x in call('GET', '/api/input/buffer/?format=json')[1] if x['item'] == bf['item']])
op = [o for o in call('GET', '/api/input/operation/?format=json')[1] if o.get('owner')][0]; print('operation', op['name'])
print('opres 前', cnt('operationresource'), 'DELETE（%2F）', call('DELETE', '/api/input/operation/%s/' % q(op['name'], safe=''))[0], 'opres 後', cnt('operationresource'))
print('DELETE 一覧（name=）', call('DELETE', '/api/input/operation/?name=' + q(op['name'], safe=''))[0], 'operation', cnt('operation'), 'opres', cnt('operationresource'))
