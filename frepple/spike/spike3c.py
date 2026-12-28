#!/usr/bin/env python3
"""下調べ3c: 在庫（buffer）の直し方。上書きは通らない（3b）ので、消して作り直す。"""
import os
s = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'spike3.py')).read()
exec(s[:s.index("d = call('GET', '/api/input/demand/")])
bf = call('GET', '/api/input/buffer/?format=json')[1][0]
print('DELETE', call('DELETE', '/api/input/buffer/%s/' % bf['id'])[0], 'POST', call('POST', '/api/input/buffer/', {'item': bf['item'], 'location': bf['location'], 'onhand': 39000}),
      [(x['id'], x['onhand']) for x in call('GET', '/api/input/buffer/?format=json')[1] if x['item'] == bf['item']])
