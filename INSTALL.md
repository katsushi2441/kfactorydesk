# Kurage Factory Desk の置き方

## 要るもの

- PHP 8.3 以上（拡張: pdo_sqlite・mbstring・intl・fileinfo・openssl）
- Apache（.htaccess と mod_rewrite が使えること）。データベースは SQLite（ファイル1つ）
- SSH で入れること（最初の設定でコマンドを動かす）
- 計画のエンジンを足すとき（入れなくても、内蔵のエンジンで動く）
  - OR-Tools: Python 3.10 以上が動くサーバー（`solver/`）
  - frePPLe: Docker が動くサーバー（`frepple/`）

本体と計画のエンジンは、別のサーバーに置ける。本体はレンタルサーバー、エンジンは社内のサーバー、という置き方ができる。

## 置く

1. `app/` を、公開フォルダの**外**に置く（例: `~/kfactorydesk_app`）。データベースがこの中に入るので、ブラウザから直接見える場所に置かない
2. `app/public/` の中身を、公開フォルダの中の好きな場所に置く（例: `~/web/example.co.jp/kfactorydesk/`）
3. 置いた `index.php` の中の `__DIR__.'/../` を、1 の場所を指すように直す（例: `__DIR__.'/../../../kfactorydesk_app/'`。3か所）
4. 部品を入れる（zip の配布物には入っている）: `composer install --no-dev --optimize-autoloader`、`php artisan filament:assets`

## 設定する

```sh
cd ~/kfactorydesk_app
cp .env.example .env          # APP_URL を公開する URL に、SESSION_PATH をその道筋（例 /kfactorydesk）に直す
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force
php artisan kfactorydesk:make-admin A0001 "山田 太郎" admin@example.co.jp
php artisan optimize
```

`.env` は 600 にする（`chmod 600 .env`）。

## 使い始める

1. 表示されたパスワードで `<公開する URL>/admin` に社員番号（例 A0001）で入り、パスワードを変える
2. 「機械・外注先」に機械と外注先を入れる。`.env` の `KFACTORYDESK_WORK_START`・`KFACTORYDESK_WORK_END`・`KFACTORYDESK_WORKDAYS` が工場の稼働の時間
3. 交替勤務・夜勤のある機械は、「稼働の型（交替）」に交替を入れて、機械に付ける。祝日・会社の休みは「休みの日」に入れる
4. 「工程の型」に、よくある工程の並び（機械・段取りの分・1個あたりの秒・使う材料・代わりに使える機械・使う人や金型）を入れる
5. 「材料」「得意先」「棚」「人・金型」を入れる。棚番のバーコードは棚の画面から印刷する
6. 「受注」で受注を入れ、工程の型を選ぶ。「計画ボード」で「組み直す」を押すと、計画ができる
7. 受注の「看板・ラベル」を印刷し、現場で「現場（バーコード）」の画面を開いて読む

先に見本で試すときは `php artisan kfactorydesk:demo-seed --fresh`（架空の紙器の工場「くらげ紙器」のデータを入れる。**いまのデータを、社員とアカウントも含めて全部消す**ので、本番のデータを入れたあとは使わない。見本のあとで自社のデータを入れるときは、`make-admin` で管理者を作り直す）。

## 計画のエンジン

`.env` の `KFACTORYDESK_ENGINE` で、いつも使うエンジンを決める。つながるエンジンが2つ以上あると、「組み直す」の窓でも1回ごとに選べる。

| 値 | 中身 | 要るもの |
| --- | --- | --- |
| `builtin` | 内蔵（前から詰める）。材料は見ない | なし |
| `ortools` | 段取りを減らす・代わりの機械・なるべく動かさない | `solver/` |
| `frepple` | 材料の発注の案 | `frepple/` |
| `frepple_ortools` | 上の2つを組み合わせる（勧める） | `solver/` と `frepple/` |

### OR-Tools（solver/）

```sh
cd solver && python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
printf 'SOLVER_HOST=127.0.0.1\nSOLVER_PORT=18413\nSOLVER_TOKEN=%s\n' "$(openssl rand -hex 24)" > .env && chmod 600 .env
.venv/bin/python test_model.py                  # 式の確かめ。最後に ok と出る
cp kfactorydesk-solver.service ~/.config/systemd/user/   # 中の道筋を、置いた場所に直す
systemctl --user enable --now kfactorydesk-solver
```

Docker で動かすなら `solver/Dockerfile`。本体の `.env` に、`KFACTORYDESK_ORTOOLS_URL=http://127.0.0.1:18413` と `KFACTORYDESK_ORTOOLS_TOKEN=`（ソルバーの SOLVER_TOKEN と同じ値）を書く。

### frePPLe（frepple/）

```sh
cd frepple && printf 'FREPPLE_DB_PASSWORD=%s\n' "$(openssl rand -hex 16)" > .env && chmod 600 .env && docker compose up -d
```

- 管理者（admin）のはじめのパスワードは admin。動かしたらすぐ変える
- コンテナの中の `/etc/frepple/djangosettings.py` の SECRET_KEY を、自分で作った乱数に変えて、コンテナを起動し直す
- 本体の `.env` に、`KFACTORYDESK_FREPPLE_URL=http://127.0.0.1:18410`・`KFACTORYDESK_FREPPLE_USER=admin`・`KFACTORYDESK_FREPPLE_PASSWORD=` を書く。`KFACTORYDESK_FREPPLE_SECRET=` に上の SECRET_KEY を書くと、組み直しが速くなる
- frePPLe は、このシステム専用に1つ動かす（本体のデータが正で、組み直しのたびに変わった分を送る）
- `docker-compose.yml` の最後の `networks:` は、番地を決めたいときだけ残す（要らなければ消す）

本体とエンジンを別のサーバーに置くときは、エンジンの入口を、本体のサーバーの番地からだけ通す（nginx の `allow` と `deny all` など）。エンジンの入口を、だれでも届く所に出さない。

`.env` を直したら `php artisan optimize`。つながるかは `php artisan kfactorydesk:replan --ping` で確かめる（設定してある frePPLe と OR-Tools の両方。OR-Tools は合言葉が合っているかも見る）。`KFACTORYDESK_ENGINE_FALLBACK=true` にすると、エンジンにつながらないときに内蔵で組み、そのことを組み直しの記録に残す。

計画が決まりを守っているか（機械の重なり・人と金型の数・工程の順番・休みの日・機械の稼働の時間）は、`php artisan kfactorydesk:check-plan` で点検できる。

## 倉庫管理とつなぐ（任意）

Kurage Warehouse Desk（倉庫管理）を別に置いてあるとき、`.env` に次の2つを書くとつながる。書かなければ何も変わらず、棚と現物はこのシステムの中で持つ。

```
KFACTORYDESK_WAREHOUSE_URL=https://example.co.jp/kwarehousedesk     # 倉庫管理の公開する URL
KFACTORYDESK_WAREHOUSE_TOKEN=（倉庫管理の KWAREHOUSEDESK_LINK_TOKEN と同じ合言葉）
KFACTORYDESK_WAREHOUSE_CODE=                                          # 倉庫の番号。空なら倉庫管理の最初の倉庫
```

`php artisan optimize` のあと、`php artisan kfactorydesk:warehouse-sync --ping` でつながるか確かめ、cron で数分ごとに `php artisan kfactorydesk:warehouse-sync` を動かす（「出荷の予定」の画面の「倉庫管理と同期」でも動く）。同期のたびに、次の4つをする。

- 完成した受注（ロット）を、倉庫管理の「入荷の予定」に入れる。倉庫の人が、現場の画面で受け入れて棚に入れる
- 出荷予定日のある受注（ロット）を、倉庫管理の「出荷の指示」に入れる。出荷先は、得意先の番号と名前で入る
- 倉庫管理で出荷済みになった受注（ロット）を、こちらも出荷済みにする
- 材料の在庫を、品番が同じものだけ、倉庫管理の「いまある数」に合わせる

品番は、受注に品番があればその品番、別注（品番が空）は `FD-受注番号` で倉庫管理に入る。取引先と品目は、番号が同じなら同じものとして扱う。同じ受注を2回送っても、倉庫管理の側は1件のまま。**送ったあとに受注の数量・出荷予定日を変えても、倉庫管理の側は変わらない**（倉庫管理の画面で直す）。

## Google Workspace／Microsoft 365 で入る（任意）

`.env` の `KFACTORYDESK_AUTH` を `google` か `microsoft` にし、`KFACTORYDESK_OIDC_CLIENT_ID`・`KFACTORYDESK_OIDC_CLIENT_SECRET` と、Google なら `KFACTORYDESK_GOOGLE_HD`（自社のドメイン）、Microsoft なら `KFACTORYDESK_MS_TENANT`（自社のテナント）を書く。自社のアカウントだけを通す。

## AI からつなぐ（任意）

MCP に対応した AI（Claude Code など）から、受注の状態・現物がどの棚にあるか・出荷の予定・組み直しの記録・材料の過不足を読める。読むだけで、書き込む道具は無い。

- **SSH でつなぐ（勧める）**: AI を動かすパソコンから、このサーバーに SSH で入って `php artisan kfactorydesk:mcp-call` を動かす。
  ```sh
  claude mcp add kfactorydesk -s user -- ssh -p <ポート> <ユーザー>@<サーバー> "cd ~/kfactorydesk_app && php artisan kfactorydesk:mcp-call"
  ```
  パスワードで入るサーバーなら、配布物の `mcp/kfactorydesk_mcp_ssh.php`（接続先とパスワードを同じフォルダの kfactorydesk_mcp.env から読む中継）も使える。
- **HTTP でつなぐ**: `.env` の `KFACTORYDESK_MCP_TOKEN` に長い合言葉を書き、`POST <公開する URL>/mcp` に `Authorization: Bearer <合言葉>` で JSON-RPC を送る。空にしておけば、HTTP の入口は閉じたまま。

## 控えを取る

`database/database.sqlite` を毎日ほかの場所に写す。frePPLe の側は控えが要らない（本体から送り直せる）。

## 新しい版に替える

`app/` を上書きする（`.env`・`database/*.sqlite`・`storage/app` は残す）→ `php artisan migrate --force` → `php artisan optimize`。`solver/` を替えたら `systemctl --user restart kfactorydesk-solver`。
