# Kurage Factory Desk（kfactorydesk）

受注生産の工場の、受注 → 工程の計画と実績 → 棚 → 出荷を、受注番号を軸にして1つにつなぐシステムです。
計画の変更が入ったら「組み直す」を押すと、どの工程が前と後でどう動いたかが一覧で出ます。現場はバーコードを読んで、実績・棚・積み込みを入れます。
Laravel 13 ＋ Filament 5（どちらも MIT）で作り、PHP 8.3 と SQLite で動きます（Kurage 勤怠管理・Kurage Order Desk と同じ作り）。自社のサーバーに置いて使います。

- 作り始め: 2026-12-28（名前はユーザーが kfactorydesk／Kurage Factory Desk に決定）
- ログイン・社員マスタ・部署・アカウント・記録・AI の入口は、Kurage 勤怠管理（kattend）の作りをそのまま使っている

## 考え方

- **受注番号が鍵**。品番×数量で在庫を持つのではなく「この受注の何箱目がどの棚か」で持つ。看板・ラベル・棚・出荷は、受注番号でつながる。
- **計画のエンジンは差しかえられる**。本体は受注・工程・機械を持ち、エンジンには「動かしてよい工程の開始と終了」だけを出させる。
  - 内蔵（`builtin`）: 前詰め・有限能力。これだけで動く。
  - frePPLe（`frepple`）: 別に動かしている frePPLe Community Edition（MIT）に REST API でつなぐ。frePPLe のコードは入れていない。
  - OR-Tools（`ortools`）: `solver/` の小さなサービスで、機械ごとの順番を決める。
  - frePPLe＋OR-Tools（`frepple_ortools`）: 材料は frePPLe、機械の順番は OR-Tools。主に使うのはこれ。
- **組み直しは必ず差分を残す**。組み直すたびに、動いた工程の前と後の時刻を記録する（`plan_runs`・`plan_changes`）。
- **着手・完了・確定の工程は動かさない**。確定は、計画ボードで帯を選んで付け外しする。
- 呼び方は frePPLe に当てはめやすくしてある（受注が demand／工程が operation／機械が resource に当たる）。

## できること

- **受注**: 受注番号・得意先・品名・数量・納期・出荷予定日・運送便・箱数・優先度。工程の型を選ぶと工程が写り、受注ごとに直せる。まだ着手していない受注は消せる。進んだ受注は取り消しにして残す。
- **工程**: 受注ごとに、順番・機械（か外注先）・段取り（分）・1個あたり（秒）・外注の引取日。かかる時間は「段取り＋数量×1個あたり」。
- **計画ボード**: 機械ごとに、工程がいつからいつまで入っているかを帯で見せる（稼働の時間だけを横に並べる）。期限に遅れる受注は赤。
  - 「組み直す」: 理由を書いて組み直す。動いた工程が、機械・受注番号・前・後・ずれで並ぶ。
  - 「機械を止める」: 故障・点検の時間を入れる。組み直すと、その時間を避けて並べ直す。
  - 帯を選ぶと、確定にする・外す。
  - **手直し**: 「まだ」の帯をつかんで動かす（左右＝時刻・上下＝代わりに使える機械）。帯を選んで、機械と時刻を欄に入れても動かせる。置いた工程は確定になり、まわりの工程を「なるべく動かさない」で組み直す。組めない位置なら元に戻して理由を出す。
- **休みの日**: マスタ「休みの日」に、祝日・会社の休みと、休みの曜日に出る日（臨時の出勤日）を入れる。計画・期限・ガントの横軸が、その日をよける。
- **代わりに使える機械**: 工程（型・受注）に、いつもの機械のほかに使える機械を入れておくと、計画のエンジンが空いている機械へ振り分ける。機械が変わった工程は、組み直しの記録に「印刷機 1号 → 印刷機 2号」と出る。
- **人・金型**: マスタ「人・金型」に、機械のほかに工程が使うもの（担当・班・資格のある人、金型・抜型・版）と「同時に使える数」を入れる。工程（型・受注）の「使う人・金型」で選ぶと、計画はその数を超えて工程を重ねない（1人が2台を見ているなら、その2台の工程は同時に置かれない）。計画ボードの下に、人・金型ごとの行が出る。
- **分納・ロット**: 受注の画面の「ロットに分ける（分納）」で、数量を 2〜10 のロットに分け、ロットごとに納期・出荷予定日・箱数を決める。工程はロットごとに流れ（看板は 受注番号＋工程の番号。2つ目のロットは番号が 1 大きい: 10 → 11）、計画はロットごとの出荷予定日に間に合わせる。できあがったロットから箱ができ、出荷の予定にはロットごとの行が出る。先のロットを積んでも、受注は全部のロットを出すまで出荷済みにならない。
- **交替勤務・機械ごとの稼働時間**: マスタ「稼働の型（交替）」に、交替（名前・始まり・終わり・曜日）をいくつでも入れ、機械に付ける。終わりが始まりより早い交替は、次の日の朝までの夜勤。型を付けない機械は、工場の稼働で動く。計画は機械ごとの稼働で組み、ガントの横軸はいちばん早い始まりからいちばん遅い終わりまでに広がり、その機械が動いていない時間は灰色になる。組み直しの時間（見本の受注16件・frePPLe を呼ばないとき）は、どの機械も同じ稼働なら 0.6 秒ほど、機械ごとに違うと 2 秒ほど。
- **材料**: 材料ごとに、在庫・仕入先・発注から入るまでの日数・発注の最小の数と単位・入荷の予定（発注済み）。工程の型に「製品1個あたり」を入れておくと、受注に数量を掛けて写る。最初の工程に着手すると、その受注の分が在庫から引かれる。
- **材料の手配**: 材料ごとの過不足（在庫＋入荷の予定−これから使う数）、発注の案、入荷の予定。入荷は「受け入れる」で在庫に足す。
  - 発注の案は、計画のエンジンが frePPLe のときに、組み直しのたびに出る（いつまでに・いくつ・どの受注の分か）。「発注して、入荷の予定にする」を押すと、次の組み直しから発注済みとして数える。
  - 内蔵のエンジンは材料を見ない（過不足の数だけ見せる）。
- **frePPLe＋OR-Tools（主のエンジン）**: frePPLe が、材料の在庫・入荷の予定・仕入先の日数から「どの受注が、どの在庫・入荷・発注の案を使うか」を出し、OR-Tools が、材料がそろう時刻より前には着手させない条件で、機械ごとの順番を決める（なるべく動かさない／段取りを減らす・代わりの機械へ振り分ける）。発注の案の日付は、決まった計画に合わせて付ける。材料に関わる中身が前と同じなら frePPLe を呼ばないので、手直しのあとの組み直しは1秒かからない（見本の49工程で 0.3〜0.6秒。材料が変わった組み直しは15秒ほど）。
- **エンジンを1回ごとに選ぶ**: つながるエンジンが2つ以上あると、「組み直す」の窓に「計画のエンジン」が出る（はじめに選ばれているのは `.env` の `KFACTORYDESK_ENGINE`）。場所が設定してあって、つながるものだけが並ぶ（つながるかは30秒おぼえる）。コマンドは `kfactorydesk:replan --engine=`。
- **組み直し方（計画のエンジンが OR-Tools のとき）**: 「組み直す」で選ぶ。どちらも、期限に遅れないことを先にする。
  - なるべく動かさない: 前の計画から動かす工程の数と、ずらす時間を小さくする。飛び込みの受注や納期の変更で、当たる所だけが動く。
  - 段取りを減らして並べ直す: 工程に「段取りの組」（用紙・色・抜型など）と「同じ組が続くときの段取り（分）」を入れておくと、同じ機械で同じ組を続けるように並べ直す。減った分が出る。
- **組み直しの記録**: いつ・だれが・理由・エンジン・動いた工程の数・遅れる受注の数。
- **出荷の予定**: 日ごとに、受注が完成したか・箱がどの棚に何箱あるか・何箱積んだか。出荷予定日を過ぎて積んでいない受注は一番上。
- **現場（バーコード）**: スマホの幅で使える。バーコードリーダー（キーボードとして番号と Enter を送るもの）をそのまま使える。
  - 調べる: 棚番・現物のラベル・看板・受注番号を読むと、いまの状態が出る。
  - 棚に入れる・移す: 棚番を読んでから、現物のラベルを続けて読む。
  - 工程の実績: 看板を読んで、着手・完了を押す。最後の工程を完了にすると受注が完成になり、箱の数だけ現物ができる。
  - 積み込み: 現物のラベルを読む。受注の箱が全部そろうと出荷済みになる。
- **棚の現物**: どの棚に何があるかの一覧（棚・受注番号・得意先・出荷予定で絞る）。工程の途中で棚に置くパレットなどは、「中間品を登録」で受注と数量を入れて現物にする（ラベルは 受注番号＋W＋連番。受注の「看板・ラベル」のページで印刷し、現場の画面で棚に入れる）。次の工程に入れたら、現場の画面の「調べる」でラベルを読んで「使い切った」を押す（一覧の「使い切った」でも同じ）。棚から外れる。
- **看板・ラベル・棚番の印刷**: CODE39 のバーコードつき。看板＝受注番号＋工程の番号2桁／製品ラベル＝受注番号＋箱番2桁。
- **マスタ**: 機械・外注先／工程の型／材料／得意先／棚。
- **立場**: 担当（現場の読み取り・見るだけ）／責任者（受注・工程・計画・マスタ）／管理者（社員・アカウント・記録）。
- **記録**: 受注・計画の組み直し・工程の実績・棚・出荷・社員とアカウントの変更を、時刻と名前つきで残す（消せない）。移動の記録も消せない。
- **AI の入口（MCP）**: 読むだけ。`factory_orders`・`factory_order`・`factory_where`・`factory_shipments`・`factory_plan_runs`・`factory_materials`。

### 倉庫管理とつなぐ（つないだときだけ）

Kurage Warehouse Desk（kwarehousedesk・倉庫管理）の連携の口につなぐと、完成した受注が倉庫管理の入荷の予定に、出荷予定日のある受注が出荷の指示に入り、倉庫管理で出荷済みになった受注がこちらでも出荷済みになる。材料の在庫は、品番が同じものを倉庫管理の数に合わせる。設定しなければ何も変わらない。処理は `app/app/Services/WarehouseLink.php`、送ったものの控えは `warehouse_links`、試験は `scripts/warehouse_link_test.sh`（手元に2つのコンテナがあるとき。16項目）。

## まだ無いもの（2026-12-29）

- 稼働の型は機械に付ける。人ごとの勤務時間（シフト・休み）は無く、人・金型は「同時に使える数」だけを見る。夜の停止をまたぐ工程は、止まっている間も人・金型を持ったままの扱い。「frePPLe だけ」のエンジンは休みの日を丸ごと止めるので、休みの日の朝まで続く夜勤が本体の稼働と少し違う（主のエンジン「frePPLe＋OR-Tools」は本体の稼働どおり）。
- ロットに分けられるのは、まだ着手していない受注だけ（着手のあとの分け直しは無い）。材料は受注ごとにまとめて持ち、最初の着手で全部を在庫から引く。工程の途中の出来高（一部の数量だけの完了）、不良・やり直しは無い。
- 材料の棚卸し・ロット・仕入先への注文書。
- 内蔵と「OR-Tools だけ」のエンジンは材料を見ない。「frePPLe だけ」のエンジンは、段取りと代わりの機械を見ない（いつもの機械に置く）。ロットに分けた受注は、ロットごとの出荷予定日に間に合わせる。3つは、比べるためと、片方につながらないときのために残してある。
- frePPLe の見立ては「どの受注が、どの在庫・入荷・発注を使うか」まで。発注の案は、きょう発注したら日数のあとの次の朝にそろう、として計画に入れる。
- 手直しで動かせるのは「まだ」の工程だけ。機械は、その工程の「代わりに使える機械」の中だけ。外注先とは入れかえない。
- 受注が千件を超える規模での時間は測っていない（段取りの並べかえは、1台に120件を超えると行わない）。
- 元の基幹システムとの取り込み（CSV・API）。
- iPhone のカメラでの読み取り（カメラは、ブラウザが BarcodeDetector を持つ Android の Chrome などだけ。iPhone はリーダーか手入力）。
- 自動の試験（`php artisan test`）。いまあるのは、画面を操作する試験 `scripts/flow_test.py`（3つのエンジンにつながる所で 66 項目）と、ソルバーの `solver/test_model.py`（16例）、計画が決まりを守っているかの点検 `php artisan kfactorydesk:check-plan`（機械の重なり・人と金型の数・工程の順番・休みの日・機械の稼働の時間）。

## 設定（.env）

```
KFACTORYDESK_WORK_START=08:00        # 稼働の時間（計画はこの中にだけ置く）
KFACTORYDESK_WORK_END=17:00
KFACTORYDESK_WORKDAYS=1,2,3,4,5      # 0=日 … 6=土
KFACTORYDESK_ENGINE=frepple_ortools  # frepple_ortools=frePPLe＋OR-Tools（主）／builtin=内蔵／ortools／frepple
KFACTORYDESK_FREPPLE_URL=            # 例 http://127.0.0.1:18410
KFACTORYDESK_FREPPLE_USER=
KFACTORYDESK_FREPPLE_PASSWORD=
```

## コマンド

```sh
php artisan kfactorydesk:make-admin A0001 "山田 太郎" admin@example.co.jp   # 最初の管理者を作る（パスワードは1回だけ表示）
php artisan kfactorydesk:demo-seed [--fresh]     # 架空の紙器の工場「くらげ紙器」の見本を入れる（--fresh は全部消して入れ直す。デモ専用）
php artisan kfactorydesk:replan [--reason=…] [--show]   # 計画を組み直す（--show で機械ごとの計画を出す）
php artisan kfactorydesk:replan --ping           # 設定してある frePPLe と OR-Tools につながるか（合言葉も）を確かめる
php artisan kfactorydesk:check-plan              # 計画が決まりを守っているかを点検する
php artisan kfactorydesk:mcp-call                # AI の入口（SSH）
php artisan kfactorydesk:warehouse-sync [--ping]   # 倉庫管理（Kurage Warehouse Desk）と同期（つないだときだけ）
```

## 配布

- kappstore: https://kappstore.exbridge.jp/app.php?id=510d8b6ef7d9ed68 （出品名は変えない。売るものの置き場は `kfactorydesk-sales/`・手元の git のみ）
- 配布用の zip は `bash deploy/build_kit.sh`（`outputs/kfactorydesk-kit-YYYYMMDD.zip`）。導入の手順は `INSTALL.md`

## デモ

https://proto.exbridge.jp/kfactorydesk/ （架空の紙器の工場「くらげ紙器」のデータ・1時間ごとに元に戻る）

`bash deploy/deploy_demo.sh` で置く（本体 `~/kfactorydesk_demo_app`・ログインの値は `aixec/.env` の `KFACTORYDESK_DEMO_PASSWORD`）。
デモのいつものエンジンは frePPLe＋OR-Tools。OR-Tools と frePPLe は、このサーバー（0.3）で動いているものに、heteml の出口の番地からだけ通す入口（`deploy/nginx-kfactorydesk-engines.conf` → `/etc/nginx/conf.d/kfactorydesk-engines.conf`・18414 と 18415）でつなぎ、「組み直す」の窓で選ぶ。接続先と合言葉は `aixec/.env` の `KFACTORYDESK_DEMO_ORTOOLS_*`・`KFACTORYDESK_DEMO_FREPPLE_*`。入口やサービスが止まっているときは選択に出ず、内蔵だけで動く。frePPLe は手元の開発と同じ1つを使うので、手元で frePPLe の試験をしている間にデモで frePPLe を選ぶと、計画が混ざることがある。
kdeck のゴール `kfactorydesk-demo-reset`（`kurage_web/backend/kfactorydesk_demo_reset_jobs.py`）が1時間ごとに見本へ戻す。
説明ページの画面は、見本を入れ直した直後に `/usr/bin/python3 scripts/demo_screens.py <URL> <デモのパスワード>` で撮り直す（`demo/img/`）。

## 開発

手元の PHP は 8.1 なので、Docker で動かす（イメージは kattend と同じ `deploy/dev.Dockerfile`）。

```sh
docker build -t kexpense-dev -f deploy/dev.Dockerfile deploy
R="docker run --rm -u $(id -u):$(id -g) --network host -v $PWD/app:/app -w /app kexpense-dev"
$R composer install
$R php artisan migrate:fresh --force
$R php artisan kfactorydesk:demo-seed --fresh
docker run -d --name kfactorydesk-dev -u $(id -u):$(id -g) --network host -v $PWD/app:/app -w /app kexpense-dev php artisan serve --host=127.0.0.1 --port=18412
/usr/bin/python3 scripts/flow_test.py http://127.0.0.1:18412 <デモのパスワード>   # 画面を操作して確かめる（3つのエンジンにつながる所で 66 項目）。画面は outputs/screens/
```

## OR-Tools（計画のエンジン・入れるときだけ）

`solver/` に、OR-Tools（Google・Apache 2.0）の CP-SAT で組み直しを解く小さなサービスがある（Python。入口は `POST /solve` と `GET /health`）。

```sh
cd solver && python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
printf 'SOLVER_HOST=127.0.0.1\nSOLVER_PORT=18413\nSOLVER_TOKEN=%s\n' "$(openssl rand -hex 24)" > .env && chmod 600 .env
cp kfactorydesk-solver.service ~/.config/systemd/user/ && systemctl --user enable --now kfactorydesk-solver   # Docker で動かすなら solver/Dockerfile
.venv/bin/python test_model.py    # 式の確かめ（16例）
```

本体の `.env`: `KFACTORYDESK_ENGINE=ortools`・`KFACTORYDESK_ORTOOLS_URL=http://127.0.0.1:18413`・`KFACTORYDESK_ORTOOLS_TOKEN=`（ソルバーの SOLVER_TOKEN と同じ）・`KFACTORYDESK_ORTOOLS_SECONDS=15`（解くのにかけてよい秒）。
`KFACTORYDESK_ENGINE_FALLBACK=true` にすると、ソルバーや frePPLe につながらないときに内蔵で組み、そのことを組み直しの記録に残す。

- 時間は「稼働の分」（いまから、稼働している時間だけを数えた分）に直して渡す。夜と休みは本体が外すので、ソルバーの中は1本の続いた時間。
- ねらいは重みの足し算（`solver/model.py` の先頭）: 遅れ1分 1000（優先度が急ぎの受注は2倍）／段取り1分 20／動かした工程1件 300・ずらした1分 4（なるべく動かさない、のとき）／受注の終わり1分 1。
- 段取りの並べかえは、機械ごとの並び順（circuit）で解く。1台に 120 件より多い工程があるときは、その機械では並べかえない。
- 着手・完了・確定の工程は動かさない。確定の工程より前にある工程は、確定の工程が始まるまでに終わらせる（受注の期限の10倍の重みで見る）。手直しでは、前の工程がいちばん早く進んでも終わらない時刻には置けない。組み直したあとに、確定の工程へ前の工程が間に合っていない所が残ったら（機械が止まった・前の工程が遅れた）、計画ボードと組み直しの記録に、どの工程かを出す。外注は能力を数えず、引取日より前に次の工程を置かない。
- 2026-12-28 に見本（受注16件・動かせる工程 約30件）で確かめたこと:
  - 急ぎの受注を1件足して組み直すと、動いた工程は 内蔵 30 件／OR-Tools（なるべく動かさない）11 件（うち4件は足した受注の工程）。どちらも遅れ 0 件。
  - 何も変えずにもう一度組み直すと、動く工程は 0 件。
  - 印刷機を1日止めたときは、内蔵と同じ 26 件が動いた（計画が前に詰まっていて、止めた分がそのまま後ろへ伝わるため）。
  - 段取りを減らして並べ直すと、段取りの合計が減る（見本で 120 分）。解く時間は15秒まで。
- 別のサーバーの本体から使うときは、TLS の入口を前に置く（例 `deploy/nginx-kfactorydesk-engines.conf`）。合言葉は必ず入れる。

## frePPLe（計画のエンジン・入れるときだけ）

`frepple/docker-compose.yml` で、frePPLe Community Edition と PostgreSQL を動かす（入口は 127.0.0.1 だけ）。

```sh
cd frepple && printf 'FREPPLE_DB_PASSWORD=%s\n' "$(openssl rand -hex 16)" > .env && docker compose up -d
```

- frePPLe の管理者（admin）のはじめのパスワードは admin。動かしたらすぐ変える。
- frePPLe の `/etc/frepple/djangosettings.py` の SECRET_KEY は、配られているイメージの既定の値。外から見える所に出すなら変える（このサーバーの分は 2026-12-28 に乱数に変えた）。
- 2026-12-28 に frePPLe 10.0 で確かめたこと（`frepple/spike/spike1.py`）:
  - 工程ごとの計画は `/api/input/workorder/` で読める（機械・開始・終了・どの受注のぶんか）。
  - 工程の並び（routing）を先に入れないと、工程（子）が入らない。
  - 機械の割り当て（operationresource）は、まとめて送ると重複と誤って判定される。1件ずつ送る。
  - まとめての PUT は、あるものの上書きだけ（無いものは作らない）。新しく作るのは POST。
  - 空にするのは `/execute/api/empty/?all=1`。設定の値（parameter）も消える。
- 2026-12-28 に材料で確かめたこと（`frepple/spike/spike2.py`・`spike2b.py`）:
  - 在庫（buffer の onhand）・仕入先の日数（itemsupplier の leadtime・sizeminimum・sizemultiple）・受注ごとの必要量（operationmaterial・数はマイナス・type=start）を送ると、材料が入る日より前には工程を置かず、足りない分を発注の案（status=proposed の purchaseorder）にする。案の `plan.pegging` で、どの受注の分かが分かる。
  - 入荷の予定（status=confirmed の purchaseorder）は、API の POST では作れない（500「column "startdate" specified more than once」）。CSV を `/execute/uploadtofolder/0/` に上げて、`/execute/api/importfromfolder/` のタスクで入れる。時刻は落ちて日付だけになる。
  - 工程の fence（この時刻より前に始めさせない）は、稼働の時間で数えられる。暦の時間で渡すと、そのぶん遅くなる（外注の引取日で実測）。
  - 遅れの理由は `/constraint/?format=json` で読める（材料か、製造の時間か）。
- 速さ（2026-12-28・見本の受注16件）: はじめは1回の組み直しに 66 秒かかった。うち 39 秒は、データを送る 86 回の要求（1回 0.44 秒）。frePPLe がユーザーとパスワードを要求のたびに確かめ直すため。
  - `KFACTORYDESK_FREPPLE_SECRET` に frePPLe の SECRET_KEY を入れると、署名つきのトークン（JWT・HS256・`{"exp":…,"user":…}`）で入り、返ってきたセッションのクッキーであとの要求を通す（トークンを毎回付けると、frePPLe が要求のたびにログインとして扱って裏で接続を開き、全部送り直しで PostgreSQL の接続が 300 近くまで増えて計画が空で返った。セッションなら 30 まで。5分ごとに取り直すので、長い計画でも期限が切れない）。1回 0.01 秒になり、送る時間は 39 秒 → 2 秒、全体は 66 秒 → 約 30 秒（このあと、変わった分だけ送る作りで 約 15 秒）。
  - トークンで通すと、書き込みに CSRF の印（同じ値をクッキー `csrftoken` とヘッダー `X-CSRFToken` に）が要る。
  - 残りの約 30 秒は、frePPLe がタスクごとにプログラムを起動する時間（空にする 6 秒・入荷予定の取り込み 5 秒・計画 17 秒。計画の計算そのものは 3 秒）。段階ごとの時間は `frepple/spike/timing.py` で数える。
  - さらに、変わった分だけ送る作りにした（同日）。前に送った中身の控え（受注ごとの要約・機械の稼働・在庫・入荷の予定）をキャッシュに持ち、違う所だけを消して入れ直す。空にするタスク（6 秒）と、入荷の予定が同じときの取り込みのタスク（5 秒）が要らなくなる。`plan.webservice=false`（計画を frePPLe の中に常駐させない）で、計画のタスクは 17 秒 → 11 秒。
    - 実測（見本の受注16件）: はじめの1回（全部送る）24〜27 秒／2回目から 約 15 秒（何も変えない・急ぎの受注を1件足す・機械を止める・入荷を受け入れる、のどれも）。残りは、ほぼ計画のタスクの時間。
    - 控えを消して全部送り直しても、同じ計画になる（動いた工程 0 件）ことを確かめた。`php artisan cache:forget kfactorydesk.frepple.state` で、次の1回を全部送り直しにできる。
    - 全部送り直すのは: 控えが無い／frePPLe 側の印（parameter `kfactorydesk.sync`）が控えと違う（ほかから空にされた・別の本体が同じ frePPLe を使った）／稼働の時間・機械・材料のマスタが変わった／途中で失敗した、とき。
    - 消し方（`frepple/spike/spike3.py`・`3b`・`3c`）: 品目を消すと受注と工程の並びも消えるが、工程（子）は残るので先に消す。工程を消すと機械の割り当ても消える。在庫（buffer）は上書きできない（PATCH 500・PUT 404）ので、消して作り直す。機械の稼働の付けかえは、まとめての PUT で通る。
    - 空にした直後の計画が「Sanity check on the database」で失敗することがある（frePPLe が既定の期間の区切りを作り直すところで重複のエラー）。変わった分だけ送る作りでは空にしないので、起きにくい。起きたときは、もう一度押せば通る。
  - SECRET_KEY を持つ者は frePPLe のどのユーザーにもなれる。本体の `.env` は 600 にして、外に出さない。
- 本体のデータが正。frePPLe には、組み直しのたびに、前と違う分だけを送る。frePPLe はこのシステム専用に1つ動かす。
- 外注の引取日は、外注の次の工程を「引取日の始業より前には置かせない」形で渡す。
- 確かめ方: `.env` を `KFACTORYDESK_ENGINE=frepple` にして見本を入れ直し、`scripts/flow_test.py` を通す。

## ライセンス

MIT（[LICENSE](LICENSE)）。
