#!/bin/bash
# 倉庫管理（Kurage Warehouse Desk）との連携の確かめ。手元の共有の入口（コンテナ devgate・http://127.0.0.1:18401/<製品>/）に2つとも載っているときに動かす。
# 2つとも見本を入れ直す → 同期 → 倉庫管理の側で受け入れ・引当・ピッキング・積み込み → 同期 → 受注が出荷済みになる、までを見る。
# 終わったら、2つとも見本を入れ直し、生産管理の .env の連携の設定を外す。
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; WH="$ROOT/../kwarehousedesk"
ENVF="$ROOT/app/.env"
TOKEN=$(grep '^KWAREHOUSEDESK_LINK_TOKEN=' "$WH/app/.env" | cut -d= -f2-)
[ -n "$TOKEN" ] || { echo '倉庫管理の合言葉がありません'; exit 1; }
clean() { sed -i '/^KFACTORYDESK_WAREHOUSE_/d' "$ENVF"; }
trap 'clean; rm -f "$ROOT"/app/storage/wl_*.php "$WH"/app/storage/wl_*.php' EXIT
clean; printf 'KFACTORYDESK_WAREHOUSE_URL=http://127.0.0.1:18401/kwarehousedesk\nKFACTORYDESK_WAREHOUSE_TOKEN=%s\n' "$TOKEN" >> "$ENVF"
F="docker exec -w $ROOT/app devgate php artisan"; W="docker exec -w $(cd "$WH" && pwd)/app devgate php artisan"
$F kfactorydesk:demo-seed --fresh >/dev/null; $W kwarehousedesk:demo-seed --fresh >/dev/null
ok=0; ng=0; t() { if [ "$2" = "1" ]; then ok=$((ok+1)); echo "ok   $1  ${3:-}"; else ng=$((ng+1)); echo "NG   $1  ${3:-}"; fi; }
out=$($F kfactorydesk:warehouse-sync --ping); t 'つながる' "$([[ "$out" == *つながります* ]] && echo 1 || echo 0)" "$out"
# 材料と同じ品番の品目を、倉庫管理に在庫つきで作っておく
cat > "$ROOT/app/storage/wl_a.php" <<'P'
<?php
$m = App\Models\Material::where('active', true)->orderBy('code')->first();
$made = App\Models\Order::with('lots')->where('status', 'made')->get()->flatMap(fn ($o) => $o->parts())->filter(fn ($p) => $p->status === 'made' && $p->ship_date)->first();
echo 'WL '.json_encode(['mat' => $m->code, 'mat_name' => $m->name, 'on_hand' => (float) $m->on_hand, 'made_no' => $made?->no, 'lot' => $made?->lotPart()?->lot_no, 'qty' => $made?->quantity,
    'parts_ship' => App\Models\Order::with('lots')->whereIn('status', ['open', 'making', 'made'])->get()->flatMap(fn ($o) => $o->parts())->filter(fn ($p) => in_array($p->status, ['open', 'making', 'made']) && $p->ship_date)->count(),
    'parts_made' => App\Models\Order::with('lots')->whereIn('status', ['open', 'making', 'made'])->get()->flatMap(fn ($o) => $o->parts())->filter(fn ($p) => $p->status === 'made')->count()])."\n";
P
A=$($F tinker storage/wl_a.php | grep '^WL ' | cut -c4-); echo "   生産管理: $A"
j() { /usr/bin/python3 -c "import json,sys; d=json.loads(sys.argv[1]); print(d.get(sys.argv[2]) if d.get(sys.argv[2]) is not None else '')" "$1" "$2"; }
MAT=$(j "$A" mat); MADE=$(j "$A" made_no); LOT=$(j "$A" lot); NSHIP=$(j "$A" parts_ship); NMADE=$(j "$A" parts_made)
REF="$MADE"; [ -n "$LOT" ] && REF="$MADE-$LOT"
cat > "$WH/app/storage/wl_b.php" <<P
<?php
\$i = App\Models\Item::create(['code' => '$MAT', 'name' => '材料（連携の試験）', 'unit' => '枚', 'active' => true]);
App\Services\Inventory::receive(\$i, App\Models\Location::where('code', 'A-02-2')->first(), 777, '', null, null);
echo "WL ok\n";
P
$W tinker storage/wl_b.php | grep '^WL ok' >/dev/null
out=$($F kfactorydesk:warehouse-sync || true); echo "   $out"
t '1回目: 出荷予定日のある受注が、出荷の指示に入る' "$([[ "$out" == *"出荷の指示 $NSHIP 件"* ]] && echo 1 || echo 0)" "$NSHIP 件"
t '1回目: 完成した受注が、入荷の予定に入る' "$([[ "$out" == *"入荷の予定 $NMADE 件"* ]] && echo 1 || echo 0)" "$NMADE 件"
t '1回目: 材料の在庫が、倉庫管理の数に合う' "$([[ "$out" == *"材料の在庫 1 件"* ]] && echo 1 || echo 0)"
out=$($F kfactorydesk:warehouse-sync || true)
t '2回目: 同じものは送らない' "$([[ "$out" == *"入荷の予定 0 件・出荷の指示 0 件を送り、出荷済み 0 件"*"材料の在庫 0 件"* ]] && echo 1 || echo 0)" "$out"
# 倉庫管理の側で、完成品を受け入れ → 引当 → ピッキング → 積み込み
cat > "$WH/app/storage/wl_c.php" <<P
<?php
use App\Services\Inventory;
\$in = App\Models\Inbound::where('ext_ref', 'FD-IN-$REF')->firstOrFail();
\$o = App\Models\Outbound::where('ext_ref', 'FD-OUT-$REF')->firstOrFail();
\$all = ['in' => App\Models\Inbound::where('source', 'link')->count(), 'out' => App\Models\Outbound::where('source', 'link')->count()];
foreach (\$in->lines as \$l) { Inventory::receive(\$l->item, App\Models\Location::where('code', 'B-02-2')->first(), \$l->left(), '', \$l, null); }
\$short = Inventory::allocate(\$o, null);
foreach (\$o->allocations()->get() as \$a) { Inventory::pick(\$a, null); }
Inventory::ship(\$o->fresh(), null);
echo 'WL '.json_encode(\$all + ['short' => \$short, 'status' => \$o->fresh()->status, 'item' => \$in->lines[0]->item->code, 'partner' => \$o->partner?->name])."\n";
P
C=$($W tinker storage/wl_c.php | grep '^WL ' | cut -c4-); echo "   倉庫管理: $C"
t '倉庫管理: 連携で入った件数が合う' "$([ "$(j "$C" in)" = "$NMADE" ] && [ "$(j "$C" out)" = "$NSHIP" ] && echo 1 || echo 0)"
t '倉庫管理: 受け入れ → 引当 → ピッキング → 積み込みが通る' "$([ "$(j "$C" status)" = "shipped" ] && echo 1 || echo 0)"
t '倉庫管理: 出荷先が入っている' "$([ -n "$(j "$C" partner)" ] && echo 1 || echo 0)" "$(j "$C" partner)"
out=$($F kfactorydesk:warehouse-sync || true); echo "   $out"
t '3回目: 出荷済みを受け取る' "$([[ "$out" == *"出荷済み 1 件"* ]] && echo 1 || echo 0)"
cat > "$ROOT/app/storage/wl_d.php" <<P
<?php
\$o = App\Models\Order::with('lots')->where('no', '$MADE')->first(); \$lot = '$LOT' !== '' ? \$o->lots->firstWhere('lot_no', (int) '$LOT') : null;
echo 'WL '.json_encode(['status' => \$lot ? \$lot->status : \$o->status, 'order' => \$o->status, 'pk_left' => \$o->packages()->where('kind', 'product')->whereNull('shipped_at')->when(\$lot, fn (\$q) => \$q->where('lot_id', \$lot->id))->count(),
    'mat' => (float) App\Models\Material::where('code', '$MAT')->value('on_hand'), 'audit' => App\Models\AuditLog::where('action', 'warehouse')->count()])."\n";
P
D=$($F tinker storage/wl_d.php | grep '^WL ' | cut -c4-); echo "   生産管理: $D"
t '生産管理: 受注（ロット）が出荷済みになる' "$([ "$(j "$D" status)" = "shipped" ] && echo 1 || echo 0)"
t '生産管理: その現物が、積み込み済みになる' "$([ "$(j "$D" pk_left)" = "0" ] && echo 1 || echo 0)"
t '生産管理: 材料の在庫が 777 になる' "$([[ "$(j "$D" mat)" =~ ^777(\.0)?$ ]] && echo 1 || echo 0)" "$(j "$D" mat)"
t '生産管理: 記録に残る' "$([ "$(j "$D" audit)" -ge 2 ] && echo 1 || echo 0)"
out=$($F kfactorydesk:warehouse-sync || true)
t '4回目: 出荷済みは、もう一度は受け取らない' "$([[ "$out" == *"出荷済み 0 件"* ]] && echo 1 || echo 0)"
sed -i 's#^KFACTORYDESK_WAREHOUSE_TOKEN=.*#KFACTORYDESK_WAREHOUSE_TOKEN=wrong#' "$ENVF"
out=$($F kfactorydesk:warehouse-sync --ping 2>&1 || true); t '合言葉が違うと、つながらないと言う' "$([[ "$out" == *合言葉が違います* ]] && echo 1 || echo 0)" "$out"
clean
out=$($F kfactorydesk:warehouse-sync); t '設定を外すと、何もしない' "$([[ "$out" == *何もしません* ]] && echo 1 || echo 0)"
$F kfactorydesk:demo-seed --fresh >/dev/null; $W kwarehousedesk:demo-seed --fresh >/dev/null
echo; echo "結果: ok $ok / NG $ng"; [ "$ng" = "0" ]
