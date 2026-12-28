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
import json as _json, pathlib as _pl
_HOL = {h['date'] for h in _json.loads((_pl.Path(__file__).resolve().parent.parent / 'app/database/data/demo_holidays.json').read_text())}
def workday(d):
    # 見本の工場の稼働日（平日で、休みの日でない）
    return d.weekday() < 5 and d.strftime('%Y-%m-%d') not in _HOL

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
        if workday(d): break
    ins = pg.locator('.fi-modal input[type="datetime-local"]')
    e = d; k = 0   # 稼働日で3日止める（frePPLe は期限の直前に置くので、あした1日だけ止めても動く工程が無いことがある）
    while k < 2:
        e += datetime.timedelta(days=1)
        if workday(e): k += 1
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
    # 手直し: 印刷機 1号の「まだ」の帯をつかんで、印刷機 2号の行へ落とす（代わりに使える機械）→ 確定になって、まわりが組み直る
    go(pg, '/admin/plan-board')
    rows = pg.locator('[data-row]'); bars = rows.nth(0).locator('[data-drag]')
    if bars.count():
        bar = bars.last; sid = bar.get_attribute('data-drag'); bb = bar.bounding_box(); rb = rows.nth(1).bounding_box()
        pg.mouse.move(bb['x'] + 6, bb['y'] + 10); pg.mouse.down(); pg.mouse.move(bb['x'] + 40, bb['y'] + 30, steps=4); pg.mouse.move(bb['x'] + 46, rb['y'] + 25, steps=6); pg.mouse.up()
        try: pg.wait_for_function("() => document.body.innerText.includes('理由: 手で動かした')", timeout=120000)
        except Exception: pass
        pg.wait_for_timeout(1500); body = pg.inner_text('body')
        ok('手直し: 帯をつかんで別の機械へ動かすと、確定になる', '置いて確定にしました' in body and rows.nth(1).locator('[data-drag="%s"]' % sid).count() == 1 and '確定を外す' in body, re.findall(r'理由: [^\n]*', body)[:1])
        ok('手直し: 機械が変わったことが記録に出る', re.search(r'印刷機 1号 →\s*印刷機 2号', body) is not None); shot(pg, '15_drag')
        # 欄から: 同じ工程を、次の稼働日の 13:00 へ
        import datetime
        d = datetime.datetime.now()
        while True:
            d += datetime.timedelta(days=1)
            if workday(d): break
        pg.locator('[data-move-at]').fill(d.strftime('%Y-%m-%dT13:00')); pg.click('button:has-text("ここに置いて組み直す")')
        try: pg.wait_for_function("() => document.body.innerText.includes('%d/%d 13:00 へ')" % (d.month, d.day), timeout=120000)
        except Exception: pass
        pg.wait_for_timeout(1500); body = pg.inner_text('body')
        ok('手直し: 欄から時刻を決めて動かせる', '計画 %d/%d 13:00' % (d.month, d.day) in body, re.findall(r'計画 [^\n]*', body)[:1])
        # いまより前へは動かせない
        pg.locator('[data-move-at]').fill((datetime.datetime.now() - datetime.timedelta(days=3)).strftime('%Y-%m-%dT09:00')); pg.click('button:has-text("ここに置いて組み直す")'); pg.wait_for_timeout(2500)
        ok('手直し: いまより前へは動かせない', 'いまより前には動かせません' in pg.inner_text('body'))
        pg.click('button:has-text("確定を外す")'); pg.wait_for_timeout(1200)
    else:
        ok('手直し: 印刷機 1号に動かせる帯がある', False)
    # 休みの日: 次の稼働日を会社の休みにして組み直すと、その日が横軸から消え、その日に工程が置かれない
    import datetime
    d = datetime.datetime.now()
    while True:
        d += datetime.timedelta(days=1)
        if workday(d): break
    head = '%d/%d（' % (d.month, d.day)
    had = head in pg.inner_text('body')
    ok('休みの日: 一覧に祝日がある', go(pg, '/admin/holidays') == 200 and '元日' in pg.inner_text('body'))
    go(pg, '/admin/holidays/create'); pg.locator('input[type="date"]').first.fill(d.strftime('%Y-%m-%d')); pg.locator('input[type="text"]').last.fill('臨時の休み（試験）')
    pg.get_by_role('button', name='作成', exact=True).click(); pg.wait_for_timeout(2000)
    go(pg, '/admin/plan-board')
    pg.click('button:has-text("組み直す")'); pg.wait_for_timeout(900)
    pg.locator('.fi-modal input[type="text"]').last.fill('臨時の休み（試験）')
    pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_function("() => document.body.innerText.includes('理由: 臨時の休み（試験）')", timeout=240000); pg.wait_for_timeout(1500)
    body = pg.inner_text('body'); tail = body[body.find('理由: 臨時の休み（試験）'):]
    m = re.search(r'動いた\s*(\d+)\s*件', body)
    ok('休みの日: 休みにした日が計画の横軸から消える', had and head not in body, head)
    ok('休みの日: 休みにした日に工程が置かれない', m and int(m.group(1)) > 0 and ('%d/%d 0' % (d.month, d.day)) not in tail.split('このままだと')[0].replace('〜', ' ').split('前')[-1] if m else False, m.group(0) if m else '')
    shot(pg, '16_holiday')
    # 人・金型: マスタにあり、計画ボードに行が出る。同時に1つだけの人・金型の行では、帯が重ならない
    ok('人・金型: マスタに並ぶ', go(pg, '/admin/side-resources') == 200 and '打抜・貼りの担当' in pg.inner_text('body') and '特色のローラー' in pg.inner_text('body'))
    go(pg, '/admin/plan-board')
    side = pg.evaluate("""() => [...document.querySelectorAll('[data-side-row]')].map(r => { const bs = [...r.querySelectorAll('button')].map(b => [parseFloat(b.style.left), parseFloat(b.style.left) + parseFloat(b.style.width)]).sort((a, b) => a[0] - b[0]); let ov = 0; for (let i = 1; i < bs.length; i++) if (bs[i][0] < bs[i - 1][1] - 0.3) ov++; return [bs.length, ov]; })""")
    ok('人・金型: 計画ボードに行が出て、同時に1つの人・金型は重ならない', len(side) == 3 and side[0][0] > 0 and side[0][1] == 0 and side[2][1] == 0, side); shot(pg, '17_side')
    # 分納: 見本の受注 0016 は2ロット。出荷の予定にロットごとの行が出る。受注の画面にロットが並ぶ
    go(pg, '/admin/shipments?from=' + datetime.datetime.now().strftime('%Y-%m-%d')); pg.wait_for_timeout(500)
    seen = set()
    for _ in range(4):
        body = pg.inner_text('body')
        for k in ('ロット1（分納）', 'ロット2（分納）'):
            if k in body: seen.add(k)
        if len(seen) == 2: break
        pg.click('button:has-text("次の週")'); pg.wait_for_timeout(1200)
    ok('分納: 出荷の予定に、ロットごとの行が出る（出荷の日はロットごと）', len(seen) == 2, sorted(seen)); shot(pg, '18_lots_ship')
    # 受注 0015 を、画面からロットに分ける（半分ずつ）→ 工程がロットごとに増え、計画に入る → やめて元に戻す
    go(pg, '/admin/orders/15/edit')
    n0 = pg.locator('input[id*="steps"][id$="name"]').count()
    pg.click('button:has-text("ロットに分ける（分納）")'); pg.wait_for_timeout(900)
    pg.locator('.fi-modal button[type=submit]').first.click()
    try: pg.wait_for_function("() => document.body.innerText.includes('ロットに分けました')", timeout=120000)
    except Exception: pass
    pg.wait_for_timeout(2500); go(pg, '/admin/orders/15/edit'); body = pg.inner_text('body')
    n1 = pg.locator('input[id*="steps"][id$="name"]').count()
    ok('分納: 画面からロットに分けると、工程がロットごとになる', 'ロット（分納）' in body and n0 > 0 and n1 == n0 * 2 and pg.locator('button:has-text("ロットをやめる")').count() == 1, (n0, n1))
    go(pg, '/admin/plan-board?order=' + ym + '0015'); ok('分納: 分けたロットの工程が計画に入る', pg.locator('[data-row] button[title*="' + ym + '0015"][title*="（ロット2）"]').count() >= 1)
    go(pg, '/admin/orders/15/edit'); pg.click('button:has-text("ロットをやめる")'); pg.wait_for_timeout(900)
    pg.locator('.fi-modal button[type=submit]').first.click()
    try: pg.wait_for_function("() => document.body.innerText.includes('1つの受注に戻しました')", timeout=120000)
    except Exception: pass
    pg.wait_for_timeout(2500); go(pg, '/admin/orders/15/edit')
    ok('分納: ロットをやめると、1つの流れに戻る', pg.locator('input[id*="steps"][id$="name"]').count() == n0 and 'ロット（分納）' not in pg.inner_text('body'))
    # 稼働の型（交替勤務）: 印刷機 1号は2交替（22:00 まで）。計画ボードの横軸が 22:00 までになり、ほかの機械の夕方は灰色になる
    ok('稼働の型: マスタに並ぶ', go(pg, '/admin/work-patterns') == 200 and '2交替（日勤・夕勤）' in pg.inner_text('body') and '夜勤' in pg.inner_text('body'))
    go(pg, '/admin/plan-board'); body = pg.inner_text('body')
    offs = pg.evaluate("""() => [...document.querySelectorAll('[data-row]')].map(r => r.querySelectorAll('div[title="この機械が動いていない時間"]').length)""")
    ok('稼働の型: 横軸が一番遅い終わりまでになり、動いていない時間が機械ごとに灰色になる', '08:00〜22:00' in body and offs[0] == 0 and offs[2] > 0, offs)
    # 打抜機に「3交替（夜勤あり）」を付けて組み直す → 横軸が 24時間になり、計画ができる。そのあと元に戻す
    def pattern(label, reason):
        go(pg, '/admin/machines/3/edit')
        sel = pg.locator('select').filter(has=pg.locator('option', has_text='3交替（夜勤あり）')).first
        sel.select_option(label=label) if label else sel.select_option(index=0)
        pg.get_by_role('button', name='保存', exact=True).click(); pg.wait_for_timeout(1800)
        go(pg, '/admin/plan-board'); pg.click('button:has-text("組み直す")'); pg.wait_for_timeout(900)
        pg.locator('.fi-modal input[type="text"]').last.fill(reason)
        pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_function("() => document.body.innerText.includes('理由: %s')" % reason, timeout=240000); pg.wait_for_timeout(1500)
        return pg.inner_text('body')
    body = pattern('3交替（夜勤あり）', '打抜機を3交替に（試験）')
    night = pg.evaluate("""() => [...document.querySelectorAll('[data-row]')][2].querySelectorAll('div[title="この機械が動いていない時間"]').length""")
    ok('稼働の型: 夜勤ありの型を機械に付けて組み直せる（横軸が 24時間になる）', '00:00〜24:00' in body and '打抜機を3交替に（試験）' in body and '組めません' not in body, night); shot(pg, '20_shift')
    body = pattern(None, '打抜機を元の稼働に（試験）')
    ok('稼働の型: 外すと、工場の決まった稼働に戻る', '08:00〜22:00' in body)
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
    # 分納: 受注 0016 のロット1（工程 10・20・30・40）を完了にすると、ロット1の箱だけができる。積むとロット1だけ出荷済みで、受注は出荷済みにならない
    go(pg, '/admin/floor')
    pg.click('button:has-text("調べる")'); pg.wait_for_timeout(600)
    scan(pg, ym + '001611'); ok('分納: 2つ目のロットの看板を読める', 'ロット2' in pg.inner_text('body') and '5,000' in pg.inner_text('body'))
    pg.click('button:has-text("工程の実績")'); pg.wait_for_timeout(600)
    for q in ('10', '20', '30', '40'):
        scan(pg, ym + '0016' + q); pg.locator('button:has-text("完了")').last.click(); pg.wait_for_timeout(1100)
    pg.click('button:has-text("調べる")'); pg.wait_for_timeout(600)
    scan(pg, ym + '001601'); b1 = pg.inner_text('body'); scan(pg, ym + '001602'); b2 = pg.inner_text('body')
    ok('分納: できあがったロットの箱だけができる', 'ラベル ' + ym + '001601' in b1 and 'ロット1' in b1 and '登録がありません' in b2)
    pg.click('button:has-text("積み込み")'); pg.wait_for_timeout(600); scan(pg, ym + '001601')
    pg.click('button:has-text("調べる")'); pg.wait_for_timeout(600); scan(pg, ym + '0016'); body = pg.inner_text('body')
    ok('分納: 先のロットだけ出荷済みになり、受注は残る', re.search(r'ロット1: [^\n]*出荷済み', body) is not None and re.search(r'ロット2: [^\n]*(受注|製造中)', body) is not None and '・製造中' in body, [l for l in body.split('\n') if 'ロット' in l][:2]); shot(pg, '19_lot_shipped')
    ok('担当は計画を直すボタンが出ない', go(pg, '/admin/plan-board') == 200 and pg.locator('button:has-text("組み直す")').count() == 0)
    ok('担当はマスタに入れない', go(pg, '/admin/machines') == 403)
    # 中間品: 棚の現物の画面で登録 → 現場の画面で読める → 使い切りにする
    go(pg, '/admin/packages'); pg.click('button:has-text("中間品を登録")'); pg.wait_for_timeout(900)
    pg.locator('.fi-modal select').first.select_option(index=1); pg.locator('.fi-modal input[type="number"]').first.fill('300')
    pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_timeout(1500); body = pg.inner_text('body')
    m = re.search(r'中間品を登録しました: (\S+)', body); find = lambda code: (pg.locator('.fi-ta input[type=search]').first.fill(code), pg.wait_for_timeout(1500))   # 一覧は何ページかあるので、ラベルで探す
    if m: find(m.group(1))
    ok('中間品を登録できる', m is not None and m.group(1) in pg.inner_text('table'), m.group(1) if m else body[:200])
    if m:
        go(pg, '/admin/floor'); pg.click('button:has-text("調べる")'); pg.wait_for_timeout(600); scan(pg, m.group(1)); ok('中間品のラベルを現場の画面で読める', '中間品' in pg.inner_text('body'))
        use = pg.locator('button:has-text("使い切った")'); ok('現場の画面で中間品を読むと「使い切った」が出る', use.count() == 1)
        go(pg, '/admin/packages'); pg.click('button:has-text("中間品を登録")'); pg.wait_for_timeout(900)
        pg.locator('.fi-modal select').first.select_option(index=1); pg.locator('.fi-modal input[type="number"]').first.fill('200')
        pg.locator('.fi-modal button[type=submit]').first.click(); pg.wait_for_timeout(1500); m2 = re.search(r'中間品を登録しました: (\S+)', pg.inner_text('body'))
        if m2:
            go(pg, '/admin/floor'); pg.click('button:has-text("調べる")'); pg.wait_for_timeout(600); scan(pg, m2.group(1))
            pg.once('dialog', lambda d: d.accept())
            pg.click('button:has-text("使い切った")'); pg.wait_for_timeout(1200); body = pg.inner_text('body'); scan(pg, m2.group(1))
            ok('現場の画面で中間品を使い切りにできる', 'を使い切りにしました' in body and '使い切った（' in pg.inner_text('body') and pg.locator('button:has-text("使い切った")').count() == 0)
        go(pg, '/admin/packages'); find(m.group(1)); row = pg.locator('tr', has_text=m.group(1)); row.locator('button:has-text("使い切った")').click(); pg.wait_for_timeout(700)
        pg.locator('.fi-modal button:visible:has-text("確定")').last.click(); pg.wait_for_timeout(1500)
        ok('中間品を使い切りにできる', '使い切りにしました' in pg.inner_text('body') and m.group(1) not in pg.inner_text('table'))
    pg.close(); b.close()
print('%d / %d 通過' % (sum(res), len(res))); sys.exit(0 if all(res) else 1)
