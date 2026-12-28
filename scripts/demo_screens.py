#!/usr/bin/env python3
"""デモの説明ページに載せる画面を撮る（2026-12-28）。見本を入れ直した直後に動かす。
  /usr/bin/python3 scripts/demo_screens.py <base_url> <デモのパスワード>  → demo/img/board.png・shipments.png・floor.png・og.png"""
import datetime, io, os, sys, urllib.request
from PIL import Image, ImageDraw, ImageFont
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'demo', 'img'); os.makedirs(OUT, exist_ok=True)
import json as _json, pathlib as _pl
_HOL = {h['date'] for h in _json.loads((_pl.Path(__file__).resolve().parent.parent / 'app/database/data/demo_holidays.json').read_text())}
def workday(d):
    # 見本の工場の稼働日（平日で、休みの日でない）
    return d.weekday() < 5 and d.strftime('%Y-%m-%d') not in _HOL

def login(b, lid, w=1400, h=1000):
    pg = b.new_page(viewport={'width': w, 'height': h}, locale='ja-JP')
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[autocomplete=username]', lid); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin'); pg.wait_for_load_state('networkidle')
    return pg
def scan(pg, code):
    pg.fill('#floor-code', code); pg.press('#floor-code', 'Enter'); pg.wait_for_timeout(900)
with sync_playwright() as p:
    b = p.chromium.launch()
    pg = login(b, 'F1001'); pg.goto(BASE + '/admin/plan-board'); pg.wait_for_load_state('networkidle')
    # 印刷機 1号を次の稼働日に1日止めて、組み直す
    d = datetime.datetime.now()
    while True:
        d += datetime.timedelta(days=1)
        if workday(d): break
    pg.click('button:has-text("機械を止める")'); pg.wait_for_timeout(700)
    pg.locator('.fi-modal select').first.select_option(index=1)
    ins = pg.locator('.fi-modal input[type="datetime-local"]'); ins.nth(0).fill(d.strftime('%Y-%m-%dT08:00')); ins.nth(1).fill(d.strftime('%Y-%m-%dT17:00'))
    pg.locator('.fi-modal input[type="text"]').last.fill('定期点検')
    pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_timeout(1500)
    pg.click('button:has-text("組み直す")'); pg.wait_for_timeout(700)
    pg.locator('.fi-modal input[type="text"]').first.fill('印刷機 1号の定期点検')
    pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_timeout(4000); pg.wait_for_load_state('networkidle')
    pg.wait_for_timeout(6500)   # 知らせが消えるのを待つ
    pg.screenshot(path=os.path.join(OUT, 'board.png'))
    pg.goto(BASE + '/admin/shipments'); pg.wait_for_load_state('networkidle'); pg.screenshot(path=os.path.join(OUT, 'shipments.png')); pg.close()
    pg = login(b, 'F1003', 430, 900); pg.goto(BASE + '/admin/floor'); pg.wait_for_load_state('networkidle')
    no = datetime.datetime.now().strftime('%Y%m')
    scan(pg, no + '0003'); pg.click('button:has-text("棚に入れる・移す")'); pg.wait_for_timeout(600); scan(pg, '09001'); scan(pg, no + '000301')
    pg.screenshot(path=os.path.join(OUT, 'floor.png')); pg.close(); b.close()
# OGP: 探される言葉（生産管理システム）を一番大きく。マスコットは縦横比を変えずに置く
W, H = 1200, 630
F = lambda s, bold=True: ImageFont.truetype('/usr/share/fonts/opentype/noto/NotoSansCJK-%s.ttc' % ('Bold' if bold else 'Regular'), s)
im = Image.new('RGB', (W, H), (255, 255, 255)); d = ImageDraw.Draw(im)
d.rectangle([0, 0, W, 14], fill=(10, 154, 143))
d.text((70, 62), 'Kurage Factory Desk', font=F(40), fill=(15, 118, 110))
d.text((66, 138), '生産管理システム', font=F(118), fill=(17, 24, 39))
d.text((70, 296), '受注生産の工場向け', font=F(64), fill=(17, 24, 39))
d.text((70, 410), '計画を組み直すと、動いた工程が分かる', font=F(36, False), fill=(55, 65, 81))
d.text((70, 465), 'バーコードで 工程の実績・棚・出荷', font=F(36, False), fill=(55, 65, 81))
d.text((70, 560), '株式会社エクスブリッジ', font=F(26, False), fill=(75, 85, 99))
m = Image.open(io.BytesIO(urllib.request.urlopen(urllib.request.Request('https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png', headers={'User-Agent': 'Mozilla/5.0'}), timeout=30).read())).convert('RGBA')
m.thumbnail((230, 230)); im.paste(m, (W - m.width - 50, H - m.height - 40), m)
im.save(os.path.join(OUT, 'og.png'))
print('ok', sorted(os.listdir(OUT)))
