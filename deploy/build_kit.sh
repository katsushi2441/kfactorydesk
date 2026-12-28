#!/usr/bin/env bash
# 配布用の zip（kappstore で売るもの）を作る（2026-12-29・kattend/deploy/build_kit.sh と同じ型）。
#   outputs/kfactorydesk-kit-YYYYMMDD.zip … app/（vendor は本番用だけ・画面の css と js 入り）・solver/・frepple/・mcp/・INSTALL.md・LICENSE
# .env・データベース・ログ・テスト・frePPLe のデータ・ソルバーの .venv は入れない。composer は Docker の composer:2 で動かす。
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAMP=$(date +%Y%m%d)
WORK=$(mktemp -d)
KIT="$WORK/kfactorydesk"
mkdir -p "$KIT" "$ROOT/outputs"
rsync -a --exclude '.env' --exclude 'vendor' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  --exclude 'storage/app/private/*' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' \
  --exclude 'bootstrap/cache/*.php' --exclude 'CLAUDE.md' --exclude 'AGENTS.md' --exclude '.phpunit*' --exclude 'phpunit.xml' \
  "$ROOT/app/" "$KIT/app/"
docker run --rm -u "$(id -u)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$KIT/app:/app" -w /app composer:2 \
  composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --no-scripts
docker run --rm -u "$(id -u)" -e HOME=/tmp -v "$KIT/app:/app" -w /app composer:2 php artisan package:discover --ansi >/dev/null
rm -f "$KIT/app/bootstrap/cache/"*.php
cp "$ROOT/INSTALL.md" "$ROOT/LICENSE" "$KIT/"; mkdir -p "$KIT/mcp" "$KIT/solver" "$KIT/frepple"
# 計画のエンジン: ソルバーは式・入口・試験・常駐の見本、frePPLe は動かし方だけ（データ・鍵・試し書きは入れない）
cp "$ROOT/solver/model.py" "$ROOT/solver/server.py" "$ROOT/solver/test_model.py" "$ROOT/solver/requirements.txt" "$ROOT/solver/Dockerfile" "$KIT/solver/"
sed -e 's#%h/work/kfactorydesk/solver#/path/to/kfactorydesk/solver#g' "$ROOT/solver/kfactorydesk-solver.service" > "$KIT/solver/kfactorydesk-solver.service"
cp "$ROOT/frepple/docker-compose.yml" "$KIT/frepple/"
# AI の入口の SSH の中継は当社の置き場所を外して入れる（接続先は同じフォルダの kfactorydesk_mcp.env から読む）
sed -e "s#'/home/kojima/work/aixec/.env'#__DIR__ . '/kfactorydesk_mcp.env'#" -e "s#'/home/users/1/exbridge/bin/php'#'php'#" -e "s#aixec/.env#kfactorydesk_mcp.env#g" -e "s#/home/kojima/work/kfactorydesk/mcp/#/path/to/kfactorydesk/mcp/#g" \
  "$ROOT/mcp/kfactorydesk_mcp_ssh.php" > "$KIT/mcp/kfactorydesk_mcp_ssh.php"
printf '# kfactorydesk_mcp_ssh.php が読む接続先（このファイルは 600 にする）\nHETEML_SSH_HOST=server.example.co.jp\nHETEML_SSH_PORT=22\nHETEML_SSH_USER=user\nHETEML_SSH_PASS=\n' > "$KIT/mcp/kfactorydesk_mcp.env.example"
if grep -rn -E 'kojima|exbridge/bin' "$KIT/mcp" "$KIT/solver" "$KIT/frepple" "$KIT/INSTALL.md"; then echo '社内のパスが残っている' >&2; exit 1; fi
if find "$KIT" -name '.env' -o -name '*.sqlite' | grep .; then echo '.env かデータベースが入っている' >&2; exit 1; fi
OUT="$ROOT/outputs/kfactorydesk-kit-$STAMP.zip"
rm -f "$OUT"; (cd "$WORK" && zip -qr "$OUT" kfactorydesk)
rm -rf "$WORK"
ls -la "$OUT"; unzip -l "$OUT" | tail -1
