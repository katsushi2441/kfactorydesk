@php
    $url = 'https://proto.exbridge.jp/kfactorydesk/';
    $title = '受注生産の生産管理システム｜工程管理の計画の組み直し・バーコードで棚と出荷まで（Kurage Factory Desk デモ）';
    $desc = '受注生産の工場向けの生産管理システムです。受注ごとの工程を機械に割り付け、納期の変更や機械の故障が入ったら計画を組み直して、どの工程が前と後でどう動いたかを一覧で出します。現場はバーコードを読んで工程の実績・棚・積み込みを入れ、出荷の予定の画面で、完成したか・どの棚に何箱あるかが分かります。自社のサーバーに置いて使います。';
    $share = "【Kurage Factory Desk】受注生産の工場向けの生産管理システム。計画を組み直すと、動いた工程が前と後の時刻で並びます。現場はバーコードで実績・棚・積み込みを入れ、出荷の日にどの棚に何箱あるかが分かります。\n".$url.'#ref=x';
    $users = config('kfactorydesk.demo_users');
@endphp
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="{{ $desc }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kurage Factory Desk">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $desc }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $url }}demo-img/og.png">
<meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="https://exbridge.jp/images/logo-mark-128.png">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'Kurage Factory Desk', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'PHP が動くサーバー', 'description' => $desc, 'url' => $url, 'image' => $url.'demo-img/og.png', 'inLanguage' => 'ja', 'publisher' => ['@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script>
<style>
:root{--ink:#1f2937;--sub:#4b5563;--line:#e5e7eb;--acc:#d97706;--teal:#0f766e;--bg:#fafaf9}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:-apple-system,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.8}
a{color:var(--teal)}
header.top{background:#fff;border-bottom:1px solid var(--line)}
.wrap{max-width:1040px;margin:0 auto;padding:0 16px}
header.top .wrap{display:flex;align-items:center;gap:10px;height:58px}
header.top img{width:32px;height:32px}
header.top a.brand{font-weight:700;color:var(--ink);text-decoration:none;font-size:17px}
header.top .by{margin-left:auto;font-size:12.5px;color:var(--sub)}
.hero{background:#fff;border-bottom:1px solid var(--line)}
.hero .wrap{display:grid;grid-template-columns:1fr 200px;gap:24px;align-items:center;padding:34px 16px 30px}
.hero h1{font-size:clamp(23px,4vw,34px);line-height:1.35;margin:0 0 12px}
.hero p{margin:0;color:var(--sub);font-size:15.5px}
.hero img.mascot{width:100%;max-width:200px;height:auto;object-fit:contain}
.share{display:flex;flex-wrap:wrap;gap:8px;padding:12px 0}
.share a,.share button{font:inherit;font-size:13px;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 14px;color:var(--ink);text-decoration:none;cursor:pointer}
.login{background:#fff;border:2px solid var(--acc);border-radius:12px;padding:18px 20px;margin:8px 0 26px;display:grid;grid-template-columns:1fr auto;gap:16px;align-items:center}
.login h2{margin:0 0 4px;font-size:18px}
.login dl{display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:8px 0 0;font-size:14.5px}
.login dt{color:var(--sub)} .login dd{margin:0;font-family:ui-monospace,Menlo,monospace;word-break:break-all}
.btn{display:inline-block;background:var(--acc);color:#fff;font-weight:700;border-radius:8px;padding:12px 22px;text-decoration:none;white-space:nowrap}
section.s{margin:0 0 34px}
section.s h2{font-size:21px;margin:0 0 12px;padding-left:10px;border-left:5px solid var(--acc);line-height:1.4}
.shot{background:#fff;border:1px solid var(--line);border-radius:10px;padding:8px;margin:12px 0}
.shot img{width:100%;height:auto;display:block;border-radius:6px}
.shot figcaption{font-size:13px;color:var(--sub);padding:6px 4px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.card h3{margin:0 0 6px;font-size:16px}
.card p{margin:0;font-size:14.5px;color:var(--sub)}
.flow{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 4px;padding:0;list-style:none}
.flow li{background:#fff;border:1px solid var(--line);border-radius:8px;padding:4px 10px;font-size:13.5px}
.flow li b{font-weight:600;color:var(--teal)}
ol.steps{padding-left:1.3em;margin:0} ol.steps li{margin:0 0 6px}
.note{font-size:13.5px;color:var(--sub)}
footer{border-top:1px solid var(--line);background:#fff;font-size:13px;color:var(--sub);padding:18px 0;margin-top:20px}
@media (max-width:720px){header.top .by{display:none}header.top a.brand{white-space:nowrap}.hero .wrap{grid-template-columns:1fr}.hero img.mascot{max-width:120px}.login{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top"><div class="wrap">
  <img src="https://exbridge.jp/images/logo-mark-128.png" alt="エクスブリッジ" width="32" height="32">
  <a class="brand" href="{{ $url }}">Kurage Factory Desk</a>
  <span class="by">株式会社エクスブリッジ（名古屋）</span>
</div></header>

<div class="hero"><div class="wrap">
  <div>
    <h1>受注生産の生産管理システム。計画の組み直しから、棚と出荷まで、受注番号でつなぐ</h1>
    <p>Kurage Factory Desk は、受注生産の工場のためのシステムです。受注ごとの工程を機械に割り付けて計画を作り、納期の変更・飛び込みの受注・機械の故障が入ったら、ボタン1つで組み直します。組み直すたびに、どの工程が前と後でどう動いたかが一覧で残ります。現場はスマホやバーコードリーダーで看板とラベルを読み、工程の実績・棚・積み込みを入れます。自社のサーバーに置いて使います。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png" alt="Kurage のマスコット" width="200" height="200">
</div></div>

<main class="wrap">
  <div class="share">
    <a href="https://x.com/intent/post?text={{ rawurlencode($share) }}" target="_blank" rel="noopener">Xで共有</a>
    <button type="button" data-copy="{{ $share }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='コピーしました'})">紹介文とURLをコピー</button>
  </div>

  <div class="login">
    <div>
      <h2>デモを触る</h2>
      <div class="note">架空の紙器（化粧箱）の工場「くらげ紙器」の、機械・受注・工程・棚が入っています。会社と人の名前はすべて作りものです。中身は1時間ごとに元に戻ります。3つの立場で入れます。</div>
      <dl>
        <dt>担当（現場・受渡）</dt><dd>{{ $users['staff'] }}</dd>
        <dt>責任者（生産管理）</dt><dd>{{ $users['chief'] }}</dd>
        <dt>管理者</dt><dd>{{ $users['admin'] }}</dd>
        <dt>パスワード</dt><dd>{{ config('kfactorydesk.demo_password') }}</dd>
      </dl>
    </div>
    <a class="btn" href="{{ url('/admin') }}">デモを開く</a>
  </div>

  <section class="s">
    <h2>流れ：受注 → 計画 → 工程の実績 → 棚 → 出荷</h2>
    <ul class="flow">
      <li>受注と工程を入れる <b>生産管理</b></li><li>計画を組む・組み直す <b>生産管理</b></li><li>看板を読んで着手・完了 <b>製造</b></li><li>ラベルを読んで棚に入れる <b>受渡</b></li><li>ラベルを読んで積み込む <b>受渡</b></li>
    </ul>
    <p class="note">どの画面も、受注番号でつながっています。看板は「受注番号＋工程の番号」、製品のラベルは「受注番号＋箱の番号」のバーコードです。</p>
    <figure class="shot"><img src="demo-img/board.png" alt="計画ボードの画面。機械ごとの行に、工程がいつからいつまで入っているかが帯で並ぶ。下に、組み直しで動いた工程が、機械・受注番号・品名・工程・前の時刻・後の時刻・ずれの列で並ぶ" width="1400" height="1000"><figcaption>計画ボード。印刷機を1日止めて組み直したところ。動いた工程が、前と後の時刻で下に並びます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>できること</h2>
    <div class="grid">
      <div class="card"><h3>計画を組み直すと、動いた工程が分かる</h3><p>「組み直す」を押すと、機械が重ならないように工程を並べ直します。動いた工程は、前の時刻・後の時刻・何時間ずれたかで一覧になります。理由も書いて残せるので、あとから「いつ・なぜ変えたか」をたどれます。</p></div>
      <div class="card"><h3>動かしたくない工程は「確定」にする</h3><p>着手した工程と、確定にした工程は、組み直しても動きません。あしたの朝いちばんの分を確定にしておけば、残りだけが並び直ります。</p></div>
      <div class="card"><h3>機械を止める時間を入れる</h3><p>故障や点検で使えない時間を入れて組み直すと、その時間を避けて並べ直します。期限に間に合わなくなる受注は、赤で出ます。</p></div>
      <div class="card"><h3>受注ごとに工程を持つ</h3><p>受注を入れるときに工程の型を選ぶと、工程が入ります。別注で工程が違うときは、その受注だけ直せます。外注に出す工程は、引取日を入れます。</p></div>
      <div class="card"><h3>現場はバーコードを読むだけ</h3><p>看板を読んで着手・完了。棚番を読んでからラベルを読むと、棚に入ります。スマホの幅で使えて、キーボードとして番号を送るバーコードリーダーや、リーダー一体型の端末をそのまま使えます。</p></div>
      <div class="card"><h3>出荷の日に、どの棚に何箱あるか</h3><p>出荷の予定を日ごとに並べ、受注ごとに、完成したか・箱がどの棚に何箱あるか・何箱積んだかを出します。出荷予定日を過ぎて積んでいない受注は、いちばん上に出ます。</p></div>
      <div class="card"><h3>看板・ラベル・棚番を印刷する</h3><p>受注ごとに、工程の看板と、箱ごとの製品ラベルをバーコードつきで印刷します。棚番のラベルもまとめて印刷できます。</p></div>
      <div class="card"><h3>記録が残る</h3><p>受注の変更・計画の組み直し・工程の実績・棚の移動・積み込みを、時刻と名前つきで残します。移動の記録は、だれも書き換えも削除もできません。</p></div>
      <div class="card"><h3>材料の過不足が分かる</h3><p>材料ごとに、在庫と入荷の予定から、これから使う数を引いて、足りるかどうかを出します。最初の工程に着手すると、その受注の分が在庫から引かれます。入荷は「受け入れる」で在庫に足します。</p></div>
      <div class="card"><h3>材料と機械を、いっしょに見て組む</h3><p>計画は、2つのオープンソースを組み合わせて作ります。生産スケジューラの frePPLe が、材料の在庫・入荷の予定・仕入先の日数から、どの受注の材料がいつそろうかを出します。Google の OR-Tools が、材料がそろう前には着手させない条件で、機械ごとの順番を決めます。足りない材料は「いつまでに・いくつ発注するか」の案になって出ます。</p></div>
      <div class="card"><h3>なるべく動かさない組み直し・段取りを減らす並べ方</h3><p>組み直し方を選べます。「なるべく動かさない」は、飛び込みの受注や納期の変更で、当たる工程だけを動かします。「段取りを減らして並べ直す」は、同じ用紙・色・抜型の工程を続けて、段取りの時間を減らします。どちらも、期限に遅れないことを先にします。</p></div>
      <div class="card"><h3>ガントを手で直す</h3><p>計画ボードの帯をつかんで、時刻や機械を動かせます。置いた工程は確定になり、ほかの工程がよけて、まわりだけが組み直ります。組み直しはサーバーで計算するので、手元のパソコンの速さに左右されません。</p></div>
      <div class="card"><h3>代わりの機械・休みの日</h3><p>工程に「代わりに使える機械」を入れておくと、空いている機械へ振り分けます。祝日・会社の休み・臨時の出勤日を入れると、計画と期限がその日をよけます。</p></div>
      <div class="card"><h3>人・金型も数に入れる</h3><p>機械が空いていても、見る人や金型が足りなければ作れません。担当・班・金型・版と「同時に使える数」を入れておくと、その数を超えて工程を重ねない計画になります。計画ボードで、人・金型がいつ使われるかも見られます。</p></div>
      <div class="card"><h3>分納・ロット</h3><p>1つの受注を、数量と出荷の日でロットに分けられます。工程はロットごとに流れ、計画はロットごとの出荷の日に間に合わせます。先にできたロットから箱ができ、出荷の予定にもロットごとに並びます。</p></div>
      <div class="card"><h3>交替勤務・機械ごとの稼働時間</h3><p>日勤だけの機械、2交替の機械、夜勤のある機械を、機械ごとに決められます。計画は機械ごとの稼働で組み、ガントでは動いていない時間が灰色になります。</p></div>
      <div class="card"><h3>AI から読める（MCP）</h3><p>Claude Code などの AI が、受注・工程の計画と実績・棚にある現物・出荷の予定・組み直しの記録を読めます。受注の登録や計画の組み直しなど、書きかえる道具はありません。</p></div>
    </div>
    <figure class="shot"><img src="demo-img/shipments.png" alt="出荷の予定の画面。日ごとに、受注番号・得意先と品名・数量・運送便・製造の状態・箱がある棚と箱の数・積み込んだ箱の数が並ぶ" width="1400" height="1000"><figcaption>出荷の予定。完成した受注は、箱がどの棚に何箱あるかが出ます。</figcaption></figure>
    <figure class="shot" style="max-width:420px"><img src="demo-img/floor.png" alt="現場の画面（スマホの幅）。調べる・棚に入れる・工程の実績・積み込みの4つのボタンと、バーコードを読む欄、読んだ結果、この画面で読んだものの一覧" width="430" height="900"><figcaption>現場の画面。棚番を読んでから、製品のラベルを読んだところ。</figcaption></figure>
  </section>

  <section class="s">
    <h2>デモで試せること</h2>
    <ol class="steps">
      <li>「責任者」で入り、「計画ボード」を開く。「機械を止める」で印刷機 1号にあしたの時間を入れ、「組み直す」を押す。下に、動いた工程が並ぶ</li>
      <li>もう一度「組み直す」を押し、組み直し方で「段取りを減らして並べ直す」を選ぶ。組み直すと、減った段取りの時間が出る。「材料の手配」には、足りない材料の発注の案が出る</li>
      <li>計画ボードで、印刷の「まだ」の帯をつかんで、印刷機 1号から 2号の行へ動かす。置いた工程が確定になり、下に「印刷機 1号 → 印刷機 2号」と動いた工程が並ぶ</li>
      <li>「受注」で、まだ着手していない受注を開き、「ロットに分ける（分納）」を押す。数量と出荷の日を2つに分けると、工程がロットごとになり、「出荷の予定」にロットごとの行が出る</li>
      <li>「マスタ」の「人・金型」で「打抜・貼りの担当」を開く。打抜機と貼り機を同じ1人が見ているので、計画ボードの下の行で、打抜と貼りが重ならずに並んでいる</li>
      <li>「マスタ」の「休みの日」に日付を足して「組み直す」を押す。その日がガントの横軸から消え、工程がよける</li>
      <li>「マスタ」の「機械」で打抜機を開き、稼働の型に「3交替（夜勤あり）」を選んで保存し、「組み直す」を押す。ガントの横軸が 24 時間に広がり、ほかの機械の夜は灰色のままになる</li>
      <li>動いた工程の行を押して「確定にする」を押す。もう一度組み直して、その工程が動かないことを確かめる</li>
      <li>「受注」で受注を開き、「看板・ラベルを印刷」でバーコードを出す。受注を足して、工程の型を選ぶ</li>
      <li>「担当」で入り、「現場（バーコード）」を開く。看板やラベルの番号を手で打って Enter を押すと、読んだときと同じ動きをする。棚番は 01001〜01012 です</li>
      <li>「材料の手配」で、足りない材料を見る。「受け入れる」を押して、入荷を在庫に足す</li>
      <li>「出荷の予定」で、きょうとあしたの出荷が、どの棚に何箱あるかを見る</li>
    </ol>
    <p class="note">デモでは、社員マスタ・部署・アカウントは見るだけです。</p>
  </section>

  <section class="s">
    <h2>関連するページ</h2>
    <ul>
      <li><a href="https://kappstore.exbridge.jp/app.php?id=510d8b6ef7d9ed68#ref=kfactorydesk-demo">Kurage Factory Desk の販売ページ（Kurage App Store・ソースコード一式）</a></li>
      <li><a href="https://exbridge.jp/vibeblog/2026-12-29-oss-seisan-kanri-system-frepple-or-tools.html#ref=kfactorydesk-demo">オープンソースで生産管理システムを開発（設計の記事）</a></li>
      <li><a href="https://proto.exbridge.jp/korderdesk/#ref=kfactorydesk-demo">Kurage Order Desk のデモ（見積依頼から出荷まで、いま誰待ちかが分かる受発注）</a></li>
      <li><a href="https://proto.exbridge.jp/kattend/#ref=kfactorydesk-demo">Kurage 勤怠管理のデモ（打刻・申請と承認・月の締め）</a></li>
      <li><a href="https://proto.exbridge.jp/kbarcode/#ref=kfactorydesk-demo">Kurage バーコード照合のデモ（スマホで撮って、登録した番号と照合）</a></li>
    </ul>
  </section>
</main>
<footer><div class="wrap">Kurage Factory Desk ・ 株式会社エクスブリッジ（名古屋） ・ <a href="https://exbridge.jp/#ref=kfactorydesk-demo">exbridge.jp</a></div></footer>
</body>
</html>
