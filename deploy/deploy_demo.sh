#!/usr/bin/env bash
# Kurage Factory Desk の公開デモを proto.exbridge.jp/kfactorydesk/ に置く（2026-12-28）。
#   本体: ~/kfactorydesk_demo_app（公開フォルダの外。本番の ~/kfactorydesk_app とは別）
#   入口: ~/web/proto_exbridge_jp/kfactorydesk/（public/ の中身＋ demo/img → demo-img/）
# データは架空の紙器の工場「くらげ紙器」。毎時 kdeck のゴール kfactorydesk-demo-reset が `kfactorydesk:demo-seed --fresh` で元に戻す。
# デモのログインは役割ごとに3つ（config/kfactorydesk.php の demo_users）。パスワード（公開する）は aixec/.env の KFACTORYDESK_DEMO_PASSWORD。
# storage/app は送らない。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . /home/kojima/work/aixec/.env; set +a
: "${KFACTORYDESK_DEMO_PASSWORD:?aixec/.env に KFACTORYDESK_DEMO_PASSWORD が無い}"
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
PHP=/home/users/1/exbridge/bin/php
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/app/*' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:kfactorydesk_demo_app/"
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/../../../kfactorydesk_demo_app/#g" "$TMP/index.php"
# デモの説明ページ（/kfactorydesk/）は検索に載せる。管理画面（/kfactorydesk/admin…）だけ noindex
python3 - "$TMP/.htaccess" <<'PY'
import sys
p = sys.argv[1]; s = open(p).read()
s = s.replace('  Header always set X-Robots-Tag "noindex, nofollow"\n',
              '  <If "%{THE_REQUEST} =~ m#^[A-Z]+ /kfactorydesk/(admin|livewire)#">\n    Header always set X-Robots-Tag "noindex, nofollow"\n  </If>\n')
assert '/kfactorydesk/(admin|livewire)#' in s
open(p, 'w').write(s)
PY
mkdir -p "$TMP/demo-img"; cp -a ../demo/img/. "$TMP/demo-img/" 2>/dev/null || true
rsync -az -e "$SSH" "$TMP/" "$DEST:web/proto_exbridge_jp/kfactorydesk/"
rm -rf "$TMP"
$SSH "$DEST" bash -s <<REMOTE
set -e
cd ~/kfactorydesk_demo_app
mkdir -p storage/app/private storage/logs storage/framework/sessions storage/framework/cache/data storage/framework/views bootstrap/cache
if [ ! -f .env ]; then
  cat > .env <<ENV
APP_NAME="Kurage Factory Desk"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://proto.exbridge.jp/kfactorydesk
APP_TIMEZONE=Asia/Tokyo
APP_LOCALE=ja
APP_FALLBACK_LOCALE=ja
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=sqlite
SESSION_DRIVER=file
SESSION_PATH=/kfactorydesk
CACHE_STORE=file
QUEUE_CONNECTION=sync
MAIL_MAILER=log
KFACTORYDESK_DEMO=true
KFACTORYDESK_ADMIN_EMAILS=
ENV
  $PHP artisan key:generate --force >/dev/null
fi
# 鍵が空のまま残っていたら作る（初回が途中で止まったときのため）
grep -q '^APP_KEY=base64:' .env || { $PHP artisan config:clear >/dev/null; $PHP artisan key:generate --force >/dev/null; }
# デモのパスワードは毎回 aixec/.env の値に合わせる
grep -v -E '^(KFACTORYDESK_DEMO_PASSWORD|KFACTORYDESK_STORE_URL|KFACTORYDESK_ENGINE|KFACTORYDESK_ENGINE_FALLBACK|KFACTORYDESK_ORTOOLS_[A-Z]+|KFACTORYDESK_FREPPLE_[A-Z]+)=' .env > .env.tmp
printf 'KFACTORYDESK_DEMO_PASSWORD=%s\n' '${KFACTORYDESK_DEMO_PASSWORD}' >> .env.tmp
# 計画のエンジン: いつもは内蔵。OR-Tools と frePPLe は、このサーバーの入口（deploy/nginx-kfactorydesk-engines.conf）につなぎ、「組み直す」の窓で選ぶ。
# つながらないときは内蔵で組む（毎時の初期化は内蔵なので、入口が止まっていてもデモは動く）
printf 'KFACTORYDESK_ENGINE=frepple_ortools\nKFACTORYDESK_ENGINE_FALLBACK=true\nKFACTORYDESK_ORTOOLS_URL=%s\nKFACTORYDESK_ORTOOLS_TOKEN=%s\nKFACTORYDESK_ORTOOLS_SECONDS=10\nKFACTORYDESK_FREPPLE_URL=%s\nKFACTORYDESK_FREPPLE_USER=%s\nKFACTORYDESK_FREPPLE_PASSWORD=%s\nKFACTORYDESK_FREPPLE_SECRET=%s\n' '${KFACTORYDESK_DEMO_ORTOOLS_URL:-}' '${KFACTORYDESK_DEMO_ORTOOLS_TOKEN:-}' '${KFACTORYDESK_DEMO_FREPPLE_URL:-}' '${KFACTORYDESK_DEMO_FREPPLE_USER:-}' '${KFACTORYDESK_DEMO_FREPPLE_PASSWORD:-}' '${KFACTORYDESK_DEMO_FREPPLE_SECRET:-}' >> .env.tmp
mv .env.tmp .env; chmod 600 .env
touch database/database.sqlite
$PHP artisan migrate --force >/dev/null
$PHP artisan kfactorydesk:demo-seed --fresh
$PHP artisan optimize >/dev/null
REMOTE
code=$(curl -s -o /dev/null -w '%{http_code}' https://proto.exbridge.jp/kfactorydesk/)
echo "published: https://proto.exbridge.jp/kfactorydesk/ (HTTP $code)"
