#!/usr/bin/env bash
# Kurage Factory Desk を heteml に置く。
#   本体: ~/kfactorydesk_app（公開フォルダの外）
#   入口: ~/web/exbridge_jp/kfactorydesk/（public/ の中身。index.php だけ本体の場所を指すように書き換える）
# .env・storage の中身・データベースは送らない（サーバー側のものを使う）。
# 置き先の公開フォルダは KFACTORYDESK_WEB_DIR（既定 web/exbridge_jp/kfactorydesk）。
set -euo pipefail
cd "$(dirname "$0")/../app"
set -a; . /home/kojima/work/aixec/.env; set +a
export SSHPASS="$HETEML_SSH_PASS"
SSH="sshpass -e ssh -o StrictHostKeyChecking=no -p $HETEML_SSH_PORT"
DEST="$HETEML_SSH_USER@$HETEML_SSH_HOST"
rsync -az --delete -e "$SSH" \
  --exclude '.env' --exclude 'storage/app/*' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  ./ "$DEST:kfactorydesk_app/"
# 入口（public の中身）。index.php は本体を ../../../kfactorydesk_app から読む
TMP=$(mktemp -d); cp -a public/. "$TMP/"
sed -i "s#__DIR__.'/../#__DIR__.'/../../../kfactorydesk_app/#g" "$TMP/index.php"
rsync -az -e "$SSH" "$TMP/" "$DEST:${KFACTORYDESK_WEB_DIR:-web/exbridge_jp/kfactorydesk}/"
rm -rf "$TMP"
echo "deployed"
