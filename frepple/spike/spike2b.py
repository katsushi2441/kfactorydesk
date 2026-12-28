#!/usr/bin/env python3
"""下調べ2b: 入荷の予定（発注済みの purchaseorder）の送り方。spike2.py のあとに動かす。"""
import os
s = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), 'spike2.py')).read()
exec(s[:s.index("task('/execute/api/empty")])
base = {'item': 'M-BOARD', 'supplier': '紙問屋', 'location': 'factory', 'quantity': 500, 'status': 'confirmed'}
for i, v in enumerate([
    [dict(base, reference='ARR-2', enddate='2026-12-29T08:00:00')],
    dict(base, reference='ARR-3', startdate='2026-12-26T08:00:00', enddate='2026-12-29T08:00:00'),
    [dict(base, reference='ARR-4', startdate='2026-12-26T08:00:00', enddate='2026-12-29T08:00:00')],
]):
    print(i, call('POST', '/api/input/purchaseorder/', v))
