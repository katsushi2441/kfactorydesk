#!/usr/bin/env python3
"""画面を実際に操作して、ひととおりの流れが通るかを確かめる（見本を入れ直した直後に動かす）。
  /usr/bin/python3 scripts/flow_test.py <base_url> <デモのパスワード>
ホーム → 受注 → 計画ボード → 機械を止めて組み直す（動いた工程が出る）→ 確定 → 出荷の予定 → 材料の手配 → 現場（実績・棚・積み込み・調べる）→ 看板とラベル。
画面は outputs/screens/ に残す。1つでも通らなければ 1 で終わる。"""
import os, re, sys
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'outputs', 'screens'); os.makedirs(OUT, exist_ok=True)
res = []
def ok(name, cond, note=''):
    res.append(bool(cond)); print(('OK  ' if cond else 'NG  ') + name + (('  ' + str(note)) if note else ''))
def login(b, lid, w=1400, h=950):
    pg = b.new_page(viewport={'width': w, 'height': h}, locale='ja-JP')
    pg.on('pageerror', lambda e: print('   JS エラー:', e))
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[autocomplete=username]', lid); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin'); pg.wait_for_load_state('networkidle')
    return pg
def shot(pg, name, full=True): pg.screenshot(path=os.path.join(OUT, name + '.png'), full_page=full)
def go(pg, path):
    r = pg.goto(BASE + path); pg.wait_for_load_state('networkidle'); return r.status
def scan(pg, code):
    pg.fill('#floor-code', code); pg.press('#floor-code', 'Enter'); pg.wait_for_timeout(900)

with sync_playwright() as p:
    b = p.chromium.launch()
    pg = login(b, 'F1001')
    body = pg.inner_text('body'); ok('ホーム（今日の出荷・計画）', '今日の出荷' in body and '計画' in body); shot(pg, '01_home')
    ok('受注の一覧', go(pg, '/admin/orders') == 200 and '受注番号' in pg.inner_text('body')); shot(pg, '02_orders')
    no = re.search(r'\b(\d{10})\b', pg.inner_text('body')).group(1); ym = no[:6]
    pg.click('text=' + ym + '0010'); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(800)
    ok('受注の画面（工程と材料が並ぶ）', '工程' in pg.inner_text('body') and pg.locator('input[id*="steps"]').count() >= 4 and pg.locator('input[id*="materials"]').count() >= 2, pg.locator('input[id*="steps"]').count()); shot(pg, '03_order_edit')
    ok('計画ボード', go(pg, '/admin/plan-board') == 200 and '印刷機 1号' in pg.inner_text('body'))
    bars = pg.locator('button[wire\\:click^="pick("]').count(); ok('計画ボードに工程の帯が出る', bars >= 15, bars); shot(pg, '04_plan_board')
    # 機械を止めて組み直す
    pg.click('button:has-text("機械を止める")'); pg.wait_for_timeout(700)
    pg.locator('.fi-modal select').first.select_option(index=1)
    import datetime
    d = datetime.datetime.now()
    while True:
        d += datetime.timedelta(days=1)
        if d.weekday() < 5: break
    ins = pg.locator('.fi-modal input[type="datetime-local"]')
    e = d; k = 0   # 稼働日で3日止める（frePPLe は期限の直前に置くので、あした1日だけ止めても動く工程が無いことがある）
    while k < 2:
        e += datetime.timedelta(days=1)
        if e.weekday() < 5: k += 1
    ins.nth(0).fill(d.strftime('%Y-%m-%dT08:00')); ins.nth(1).fill(e.strftime('%Y-%m-%dT17:00'))
    pg.locator('.fi-modal input[type="text"]').last.fill('点検（試験）')
    pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_timeout(1500)
    pg.click('button:has-text("組み直す")'); pg.wait_for_timeout(700)
    pg.locator('.fi-modal input[type="text"]').first.fill('印刷機の点検（試験）')
    pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_function("() => document.body.innerText.includes('理由: 印刷機の点検（試験）')", timeout=180000); pg.wait_for_timeout(1500)   # frePPLe は1分ほどかかる
    body = pg.inner_text('body'); m = re.search(r'動いた (\d+) 件', body)
    ok('止めて組み直すと、動いた工程が並ぶ', m and int(m.group(1)) > 0 and '後ろへ' in body, m.group(0) if m else body[-300:]); shot(pg, '05_replanned')
    # 「組み直す」の窓でエンジンを選ぶ（つながるエンジンが2つ以上あるときだけ出る）。OR-Tools があれば、段取りを減らして並べ直す
    pg.click('button:has-text("組み直す")'); pg.wait_for_timeout(900)
    eng = pg.locator('.fi-modal select:has(option[value="builtin"])')
    if eng.count() and pg.locator('.fi-modal select option[value="ortools"]').count():
        names = [t.strip() for t in eng.first.locator('option').all_inner_texts()]; ok('組み直す: エンジンを選べる', '内蔵' in names and 'OR-Tools' in names, names)
        eng.first.select_option('ortools'); pg.wait_for_timeout(1200)
        md = pg.locator('.fi-modal select:has(option[value="pack"])'); ok('OR-Tools を選ぶと、組み直し方が出る', md.count() == 1)
        md.first.select_option('pack'); pg.locator('.fi-modal input[type="text"]').first.fill('段取りを減らす（試験）')
        pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_function("() => document.body.innerText.includes('理由: 段取りを減らす（試験）')", timeout=180000); pg.wait_for_timeout(1500)
        body = pg.inner_text('body'); m = re.search(r'段取りの合計 [\d,]+ 分（同じ組を続けて [\d,]+ 分 減った）', body)
        ok('OR-Tools: 段取りを減らして並べ直すと、減った分が出る', m and '（OR-Tools・' in body and '段取りを減らして並べ直す' in body, m.group(0) if m else ''); shot(pg, '05b_packed')
    else:
        pg.keyboard.press('Escape'); pg.wait_for_timeout(700)
    # frePPLe がつながる所では、窓で frePPLe を選んで組み直す（1分ほど。材料の手配に発注の案が出る）
    pg.click('button:has-text("組み直す")'); pg.wait_for_timeout(900)
    eng = pg.locator('.fi-modal select:has(option[value="builtin"])')
    if eng.count() and pg.locator('.fi-modal select option[value="frepple"]').count():
        eng.first.select_option('frepple'); pg.wait_for_timeout(1200)
        ok('frePPLe を選ぶと、組み直し方は出ない', pg.locator('.fi-modal select:has(option[value="pack"])').count() == 0)
        pg.locator('.fi-modal input[type="text"]').first.fill('材料を見て組む（試験）')
        pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_function("() => document.body.innerText.includes('理由: 材料を見て組む（試験）')", timeout=240000); pg.wait_for_timeout(1500)
        ok('frePPLe: 窓から選んで組み直せる', '（frePPLe・' in pg.inner_text('body')); shot(pg, '05d_frepple')
    else:
        pg.keyboard.press('Escape'); pg.wait_for_timeout(700)
    # 確定
    pg.locator('tr[wire\\:click^="pick("]').first.click(); pg.wait_for_timeout(900)
    lk = pg.locator('button:has-text("確定にする")'); ok('動いた工程を選ぶと、確定のボタンが出る', lk.count() == 1)
    if lk.count(): lk.click(); pg.wait_for_timeout(1200); ok('確定にできる', pg.locator('button:has-text("確定を外す")').count() == 1); shot(pg, '06_locked', False)
    ok('組み直しの記録', go(pg, '/admin/plan-runs') == 200 and '印刷機の点検（試験）' in pg.inner_text('body')); shot(pg, '07_plan_runs')
    ok('出荷の予定', go(pg, '/admin/shipments') == 200 and '棚（箱の数）' in pg.inner_text('body')); shot(pg, '08_shipments')
    ok('棚の現物', go(pg, '/admin/packages') == 200 and '01001' in pg.inner_text('body')); shot(pg, '09_packages')
    # 材料: 過不足・発注の案（frePPLe のときだけ）・入荷の受け入れ
    pg.on('dialog', lambda d: d.accept())
    body = (go(pg, '/admin/procurement'), pg.inner_text('body'))
    ok('材料の手配: 過不足が出る', body[0] == 200 and 'M001' in body[1] and '72,100' in body[1] and '足りない 12,100' in body[1]); shot(pg, '15_procurement')
    adopt = pg.locator('button:has-text("発注して、入荷の予定にする")')
    if adopt.count():
        ok('材料の手配: 発注の案（frePPLe）に、どの受注の分かが出る', ym + '00' in pg.inner_text('body').split('発注の案')[1].split('入荷の予定（発注済み）')[0], adopt.count())
        adopt.first.click(); pg.wait_for_timeout(1500)
        ok('材料の手配: 案を入荷の予定にできる', '発注の案から' in pg.inner_text('body') and pg.locator('button:has-text("受け入れる")').count() == 2)
    else:
        ok('材料の手配: 内蔵のエンジンは案を出さないと書いてある', '内蔵のエンジンは、材料を見ずに計画します' in body[1])
    pg.locator('button:has-text("受け入れる")').first.click(); pg.wait_for_timeout(1500)
    ok('材料の手配: 受け入れると在庫に足される', '60,000 枚' in pg.inner_text('body')); shot(pg, '16_procurement_received')
    ok('マスタ /admin/materials', go(pg, '/admin/materials') == 200 and 'コートボール' in pg.inner_text('body'))
    for path, word in [('/admin/machines', '印刷機 1号'), ('/admin/routings', '化粧箱'), ('/admin/customers', 'あおぞら製菓'), ('/admin/racks', '製品倉庫')]:
        ok('マスタ ' + path, go(pg, path) == 200 and word in pg.inner_text('body'))
    ok('看板とラベルの印刷', go(pg, '/labels/order/9') == 200 and pg.locator('svg').count() >= 8, pg.locator('svg').count()); shot(pg, '10_labels')
    ok('棚番のラベル', go(pg, '/labels/racks') == 200 and pg.locator('svg').count() == 18, pg.locator('svg').count())
    pg.close()

    # 現場（スマホの幅）: 担当で入る
    pg = login(b, 'F1003', 430, 900)
    ok('現場の画面', go(pg, '/admin/floor') == 200 and pg.locator('#floor-code').count() == 1)
    scan(pg, ym + '0003'); ok('調べる: 受注番号で、工程と棚が出る', '受注 ' + ym + '0003' in pg.inner_text('body') and '棚 0' in pg.inner_text('body')); shot(pg, '11_floor_ask')
    scan(pg, '01001'); ok('調べる: 棚番で、棚の中身が出る', '棚 01001' in pg.inner_text('body'))
    scan(pg, 'XXXX9'); ok('調べる: 登録の無い番号は断る', '登録がありません' in pg.inner_text('body'))
    # 工程の実績: 受注 0005 の検品・梱包（着手中）を完了にする → 完成
    pg.click('button:has-text("工程の実績")'); pg.wait_for_timeout(600)
    scan(pg, ym + '000540'); ok('実績: 看板を読むと工程が出る', '検品・梱包' in pg.inner_text('body') and pg.locator('button:has-text("完了")').count() >= 1); shot(pg, '12_floor_step')
    pg.locator('button:has-text("完了")').last.click(); pg.wait_for_timeout(1200)
    ok('実績: 完了にすると、受注が完成になる', '全部の工程が終わりました' in pg.inner_text('body'))
    # 棚に入れる: 棚 01012 に、できた箱を入れる
    pg.click('button:has-text("棚に入れる・移す")'); pg.wait_for_timeout(600)
    scan(pg, ym + '000501'); ok('棚: 棚番を読む前のラベルは断る', '先に棚番' in pg.inner_text('body'))
    scan(pg, '01012'); scan(pg, ym + '000501'); ok('棚: 棚番 → ラベルで棚に入る', '棚 01012 に入れました' in pg.inner_text('body')); shot(pg, '13_floor_move')
    scan(pg, '09001'); scan(pg, ym + '000501'); ok('棚: 別の棚へ移せる', '棚 09001 に移しました' in pg.inner_text('body'))
    # 積み込み: 受注 0002（4箱）を全部積む
    pg.click('button:has-text("積み込み")'); pg.wait_for_timeout(600)
    for i in range(1, 5): scan(pg, ym + '0002%02d' % i)
    ok('積み込み: 全部の箱を積むと出荷済み', '全部積みました' in pg.inner_text('body')); shot(pg, '14_floor_ship')
    scan(pg, ym + '000201'); ok('積み込み: 同じ箱を2回は積めない', '積み込み済みです' in pg.inner_text('body'))
    # 材料: 最初の工程に着手すると、その受注の分が在庫から引かれる（受注 0009・10,000枚 × 1.03）
    pg.click('button:has-text("工程の実績")'); pg.wait_for_timeout(600)
    scan(pg, ym + '000910'); pg.locator('button:has-text("着手")').last.click(); pg.wait_for_timeout(1200)
    body = (go(pg, '/admin/procurement'), pg.inner_text('body'))
    ok('材料: 着手すると在庫から引かれる', body[0] == 200 and '49,700 枚' in body[1] and '61,800' in body[1] and pg.locator('button:has-text("受け入れる")').count() == 0, re.findall(r'M001[^\n]*\n?[^\n]*', body[1])[:1])
    ok('担当は計画を直すボタンが出ない', go(pg, '/admin/plan-board') == 200 and pg.locator('button:has-text("組み直す")').count() == 0)
    ok('担当はマスタに入れない', go(pg, '/admin/machines') == 403)
    pg.close(); b.close()
print('%d / %d 通過' % (sum(res), len(res))); sys.exit(0 if all(res) else 1)
