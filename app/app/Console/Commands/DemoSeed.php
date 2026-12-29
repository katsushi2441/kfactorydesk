<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Order;
use App\Models\OrderStep;
use App\Models\Package;
use App\Models\Rack;
use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialArrival;
use App\Models\OrderMaterial;
use App\Models\RoutingMaterial;
use App\Models\Routing;
use App\Models\RoutingStep;
use App\Models\User;
use App\Services\Planner;
use App\Services\WorkCalendar;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 見本のデータを作る（2026-12-28）。架空の紙器（化粧箱）の工場「くらげ紙器」の、機械・工程の型・得意先・受注・棚・現物を入れる。
 * 会社・人の名前はすべて作りもの。日付は「動かした日」から数えるので、いつ作り直しても同じ形になる。
 *   php artisan kfactorydesk:demo-seed          … 受注が1件も無いときだけ入れる
 *   php artisan kfactorydesk:demo-seed --fresh  … すべて消してから入れ直す（デモの初期化。記録も消す）
 */
class DemoSeed extends Command
{
    protected $signature = 'kfactorydesk:demo-seed {--fresh : すべて消してから入れ直す}';

    protected $description = '架空の工場「くらげ紙器」の見本を入れる';

    private const TABLES = ['warehouse_links', 'work_patterns', 'order_lots', 'side_resources', 'holidays', 'material_plans', 'material_arrivals', 'order_materials', 'routing_materials', 'materials', 'plan_changes', 'plan_runs', 'package_moves', 'packages', 'racks', 'order_steps', 'orders', 'routing_steps', 'routings',
        'resource_stops', 'resources', 'customers', 'audit_logs', 'mcp_logs', 'users', 'employees', 'departments', 'sessions'];

    public function handle(Planner $planner): int
    {
        if ($this->option('fresh')) {
            // 記録は画面やモデルからは消せないので、デモの初期化だけは表ごと空にする
            foreach (self::TABLES as $t) {
                DB::table($t)->delete();
            }
            if (DB::getDriverName() === 'sqlite') {
                DB::statement("delete from sqlite_sequence where name in ('".implode("','", self::TABLES)."')");
            }
            \Illuminate\Support\Facades\Cache::flush();
        } elseif (Order::query()->exists()) {
            $this->error('受注がすでにあります。見本と混ざらないように止めました（消して入れ直すなら --fresh）。');
            return self::FAILURE;
        }
        // 休みの日（祝日・会社の休み）。先に入れて、見本の日付がこの休みをよけるようにする
        foreach (json_decode((string) file_get_contents(database_path('data/demo_holidays.json')), true) as $h) {
            \App\Models\Holiday::firstOrCreate(['date' => $h['date']], ['name' => $h['name'], 'kind' => 'off']);
        }
        WorkCalendar::forgetHolidays();
        $cal = new WorkCalendar();
        $now = now()->second(0);
        $today = $now->copy()->startOfDay();
        // 稼働日で n 日ずらした日（マイナスは前）
        $wd = function (int $n) use ($today, $cal): Carbon {
            $d = $today->copy();
            for ($i = 0; $i < abs($n);) {
                $d->addDays($n < 0 ? -1 : 1);
                if ($cal->isWorkday($d)) {
                    $i++;
                }
            }
            return $d;
        };

        $seisan = Department::create(['code' => 'SEISAN', 'name' => '生産管理課']);
        $seizo = Department::create(['code' => 'SEIZO', 'name' => '製造課']);
        $souko = Department::create(['code' => 'SOUKO', 'name' => '受渡課']);
        $mk = fn ($no, $name, $kana, $dept, $title) => Employee::create(['no' => $no, 'name' => $name, 'kana' => $kana, 'department_id' => $dept->id,
            'title' => $title, 'email' => strtolower($no).'@example.com', 'joined_on' => '2018-04-01', 'status' => 'active']);
        $emps = [
            'F9001' => $mk('F9001', '海野 さくら', 'うみの さくら', $seisan, '部長'),
            'F1001' => $mk('F1001', '潮田 健一', 'しおた けんいち', $seisan, '課長'),
            'F1002' => $mk('F1002', '磯部 拓海', 'いそべ たくみ', $seizo, '課長'),
            'F1003' => $mk('F1003', '波多野 あおい', 'はたの あおい', $souko, null),
            'F1004' => $mk('F1004', '渚 誠', 'なぎさ まこと', $seizo, null),
        ];
        $seisan->update(['manager_employee_id' => $emps['F1001']->id]);
        $seizo->update(['manager_employee_id' => $emps['F1002']->id]);
        $demoPw = Hash::make((string) (config('kfactorydesk.demo_password') ?: Str::random(24)));
        $roles = ['F9001' => 'admin', 'F1001' => 'chief', 'F1002' => 'chief'];
        $demo = array_flip(array_values((array) config('kfactorydesk.demo_users')));
        $users = [];
        foreach ($emps as $no => $e) {
            $users[$no] = User::create(['name' => $e->name, 'login_id' => $no, 'email' => $e->email, 'role' => $roles[$no] ?? 'staff', 'employee_id' => $e->id, 'active' => true,
                'password' => isset($demo[$no]) ? $demoPw : Hash::make(Str::random(32))]);
        }

        $res = [];
        foreach ([['P1', '印刷機 1号', 'machine'], ['P2', '印刷機 2号', 'machine'], ['D1', '打抜機', 'machine'], ['G1', '貼り機', 'machine'], ['K1', '検品・梱包', 'machine'], ['X1', '箔押し（外注）', 'outside']] as $i => [$c, $n, $k]) {
            $res[$c] = Machine::create(['code' => $c, 'name' => $n, 'kind' => $k, 'sort' => $i + 1]);
        }
        // 稼働の型: 印刷機 1号は2交替（日勤のあと、夕勤が 22:00 まで動かす）。ほかの機械は工場の決まった稼働。3交替は、型だけ入れてある
        $two = \App\Models\WorkPattern::create(['name' => '2交替（日勤・夕勤）', 'shifts' => [['name' => '日勤', 'start' => '08:00', 'end' => '17:00', 'days' => [1, 2, 3, 4, 5]], ['name' => '夕勤', 'start' => '17:00', 'end' => '22:00', 'days' => [1, 2, 3, 4, 5]]]]);
        \App\Models\WorkPattern::create(['name' => '3交替（夜勤あり）', 'shifts' => [['name' => '日勤', 'start' => '08:00', 'end' => '16:00', 'days' => [1, 2, 3, 4, 5]], ['name' => '夕勤', 'start' => '16:00', 'end' => '00:00', 'days' => [1, 2, 3, 4, 5]],
            ['name' => '夜勤', 'start' => '00:00', 'end' => '08:00', 'days' => [2, 3, 4, 5, 6]]], 'note' => '月曜の朝から土曜の朝まで続けて動かす']);
        $res['P1']->update(['work_pattern_id' => $two->id]);
        \App\Services\WorkCalendar::forget();
        // 人・金型: 打抜機と貼り機は同じ1人が見る（2台を同時には動かせない）。検品は2人の班。特色のローラーは1組だけ（印刷機 1号・2号で同時に特色は刷れない）
        $side = [];
        foreach ([['H1', '打抜・貼りの担当', 'person', 1], ['H2', '検品の班', 'person', 2], ['T1', '特色のローラー', 'die', 1]] as $i => [$c, $n, $k, $capa]) {
            $side[$c] = \App\Models\SideResource::create(['code' => $c, 'name' => $n, 'kind' => $k, 'capacity' => $capa, 'sort' => $i + 1]);
        }
        $sideOf = fn (string $step, ?string $key = null) => match (true) {
            in_array($step, ['打抜', '貼り'], true) => [$side['H1']->id],
            $step === '検品・梱包' => [$side['H2']->id],
            $step === '印刷' && $key === '4色＋特色' => [$side['T1']->id],
            default => null,
        };
        // 工程の型: [名前, 機械, 段取り（分）, 1個あたりの秒]。外注は、段取りの欄に「出してから戻るまでの稼働の時間（分）」を入れる（1080分＝稼働日で2日）
        $types = [
            '化粧箱' => [['印刷', 'P1', 60, 0.6], ['打抜', 'D1', 40, 0.4], ['貼り', 'G1', 30, 0.5], ['検品・梱包', 'K1', 10, 0.3]],
            '化粧箱（箔押し）' => [['印刷', 'P2', 60, 0.6], ['箔押し', 'X1', 1080, 0], ['打抜', 'D1', 40, 0.4], ['貼り', 'G1', 30, 0.5], ['検品・梱包', 'K1', 10, 0.3]],
            '台紙' => [['印刷', 'P2', 45, 0.4], ['打抜', 'D1', 30, 0.3], ['検品・梱包', 'K1', 10, 0.2]],
        ];
        // 材料: [コード, 名前, 単位, 在庫, 仕入先, 入るまでの日数, 発注の最小, 発注の単位]
        $mats = [];
        foreach ([['M001', 'コートボール 350g（L判）', '枚', 40000, 'みさき紙販売', 3, 5000, 1000], ['M002', 'コートボール 310g（L判）', '枚', 30000, 'みさき紙販売', 3, 5000, 1000],
            ['M003', '貼り用の糊', 'kg', 180, 'いりえ化成', 2, 20, 20]] as [$c, $n, $u, $oh, $sup, $lead, $min, $mul]) {
            $mats[$c] = Material::create(['code' => $c, 'name' => $n, 'unit' => $u, 'on_hand' => $oh, 'supplier' => $sup, 'lead_days' => $lead, 'order_min' => $min, 'order_multiple' => $mul]);
        }
        // 工程の型で使う材料（製品1個あたり。ロスの分を見込む）
        $typeMats = ['化粧箱' => [['M001', 1.03], ['M003', 0.002]], '化粧箱（箔押し）' => [['M001', 1.03], ['M003', 0.002]], '台紙' => [['M002', 1.02]]];
        MaterialArrival::create(['material_id' => $mats['M001']->id, 'quantity' => 20000, 'due_date' => $wd(2), 'note' => '定期の発注分']);
        foreach ($types as $name => $steps) {
            $r = Routing::create(['name' => $name]);
            foreach ($typeMats[$name] as [$mc, $per]) {
                RoutingMaterial::create(['routing_id' => $r->id, 'material_id' => $mats[$mc]->id, 'quantity_per' => $per]);
            }
            foreach ($steps as $i => [$sn, $rc, $setup, $per]) {
                RoutingStep::create(['routing_id' => $r->id, 'seq' => ($i + 1) * 10, 'name' => $sn, 'resource_id' => $res[$rc]->id, 'setup_minutes' => $setup, 'seconds_per_unit' => $per,
                    'side_resource_ids' => $sideOf($sn),
                    'resource_options' => in_array($rc, ['P1', 'P2'], true) ? [$res['P1']->id, $res['P2']->id] : null]);   // 印刷は、1号と2号のどちらでも刷れる
            }
        }
        $cus = [];
        foreach ([['C001', 'あおぞら製菓', '愛知県 一宮市'], ['C002', 'みなと化粧品', '大阪府 堺市'], ['C003', 'はまかぜ食品', '静岡県 浜松市'], ['C004', 'しおさい薬局', '岐阜県 大垣市'], ['C005', 'なぎさ雑貨', '東京都 大田区']] as [$c, $n, $to]) {
            $cus[$c] = Customer::create(['code' => $c, 'name' => $n, 'ship_to' => $to]);
        }
        $racks = [];
        foreach ([['01', '製品倉庫', 12], ['02', '中間品置き場', 4], ['09', '出荷場', 2]] as [$z, $zn, $cnt]) {
            for ($i = 1; $i <= $cnt; $i++) {
                $code = $z.sprintf('%03d', $i);
                $racks[$code] = Rack::create(['code' => $code, 'zone' => $zn]);
            }
        }

        // 受注: [得意先, 品名, 数量, 工程の型, 出荷予定（稼働日で今日から）, 箱数, 優先度, 進み具合]
        //   進み具合: done=完成して棚にある／shipped=出荷済み／n=はじめの n 工程が完了・次が着手／0=まだ
        $ym = $now->format('Ym');
        $rows = [
            ['C001', 'クッキー詰合せ 化粧箱 S', 6000, '化粧箱', -1, 3, 5, 'shipped'],
            ['C002', 'ハンドクリーム 化粧箱', 8000, '化粧箱（箔押し）', 0, 4, 5, 'done'],
            ['C003', 'だしパック 台紙', 20000, '台紙', 0, 2, 5, 'done'],
            ['C001', 'クッキー詰合せ 化粧箱 M', 9000, '化粧箱', 1, 4, 5, 'done'],
            ['C004', 'のど飴 化粧箱', 12000, '化粧箱', 1, 5, 5, 3],
            ['C005', 'アロマキャンドル 化粧箱', 5000, '化粧箱（箔押し）', 2, 2, 5, 3],
            ['C003', 'ふりかけ 台紙', 30000, '台紙', 2, 3, 5, 1],
            ['C002', '美容液 化粧箱', 7000, '化粧箱（箔押し）', 3, 3, 5, 1],
            ['C001', 'チョコレート 化粧箱 L', 10000, '化粧箱', 3, 4, 5, 0],
            ['C004', '絆創膏 化粧箱', 15000, '化粧箱', 4, 5, 5, 0],
            ['C005', '入浴剤 化粧箱', 8000, '化粧箱', 4, 3, 5, 0],
            ['C003', 'みそ汁 台紙', 25000, '台紙', 5, 3, 5, 0],
            ['C002', '口紅 化粧箱', 6000, '化粧箱（箔押し）', 6, 2, 5, 0],
            ['C001', 'ギフト 化粧箱 特大', 4000, '化粧箱', 6, 4, 5, 0],
            ['C004', '目薬 化粧箱', 18000, '化粧箱', 7, 5, 5, 0],
            ['C005', 'せっけん 化粧箱', 9000, '化粧箱', 8, 3, 5, 0],
        ];
        // 段取りの組: 印刷は色（同じ色が続けば、洗いが要らないので 60分 → 20分）、貼りは貼り方（30分 → 10分）。受注の順に、わざと交互に入れてある
        $group = fn (string $step, int $i) => match ($step) {
            '印刷' => ['setup_key' => ['4色', '4色＋特色', '4色＋ニス'][$i % 3], 'setup_minutes_same' => 20],
            '貼り' => ['setup_key' => ['サイド貼り', '底貼り'][$i % 2], 'setup_minutes_same' => 10],
            default => [],
        };
        $orders = [];
        foreach ($rows as $i => [$c, $name, $qty, $type, $ship, $boxes, $prio, $prog]) {
            $shipDate = $wd($ship);
            $o = Order::create(['no' => $ym.sprintf('%04d', $i + 1), 'customer_id' => $cus[$c]->id, 'item_name' => $name, 'quantity' => $qty, 'unit' => '枚',
                'due_date' => $wd($ship + 1), 'ship_date' => $shipDate, 'carrier' => $i % 3 === 0 ? '自社便' : ($i % 3 === 1 ? '路線便' : 'チャーター便'), 'boxes' => $boxes, 'priority' => $prio]);
            foreach ($types[$type] as $k => [$sn, $rc, $setup, $per]) {
                OrderStep::create(['order_id' => $o->id, 'seq' => ($k + 1) * 10, 'name' => $sn, 'resource_id' => $res[$rc]->id, 'setup_minutes' => $setup, 'seconds_per_unit' => $per,
                    'resource_options' => in_array($rc, ['P1', 'P2'], true) ? [$res['P1']->id, $res['P2']->id] : null,
                    'side_resource_ids' => $sideOf($sn, $group($sn, $i)['setup_key'] ?? null),
                    'pickup_date' => $rc === 'X1' ? $wd(max(1, $ship - 2)) : null] + $group($sn, $i));
            }
            // 材料: まだ手を付けていない受注は、これから使う。進んでいる受注は、もう在庫から引いてある
            foreach ($typeMats[$type] as [$mc, $per]) {
                OrderMaterial::create(['order_id' => $o->id, 'material_id' => $mats[$mc]->id, 'quantity' => ceil($per * $qty * 100) / 100, 'issued_at' => $prog === 0 ? null : $wd(-8)]);
            }
            $orders[] = [$o, $prog];
        }

        // 終わった工程・着手した工程の実績（きのうまでに終わった形にする）
        $past = $cal->add($wd(-8), 0);
        $inUse = [];   // 着手した工程が使っている人・金型（同時に使える数を超える着手は作らない）
        foreach ($orders as [$o, $prog]) {
            $steps = $o->steps()->get();
            $n = in_array($prog, ['done', 'shipped'], true) ? $steps->count() : (int) $prog;
            foreach ($steps as $k => $s) {
                if ($k < $n) {
                    $st = $past->copy();
                    $en = $cal->add($st, min(90, $s->minutes()));
                    $s->update(['status' => 'done', 'plan_start' => $st, 'plan_end' => $en, 'actual_start' => $st, 'actual_end' => $en, 'started_by' => $users['F1004']->id, 'done_by' => $users['F1004']->id]);
                    $past = $cal->add($en, 10);
                } elseif ($k === $n && $n > 0 && ! in_array($prog, ['done', 'shipped'], true) && $s->resource?->kind !== 'outside'
                    && ! collect($s->sideIds())->contains(fn ($id) => ($inUse[$id] ?? 0) >= (\App\Models\SideResource::find($id)?->capacity ?? 1))) {
                    foreach ($s->sideIds() as $id) {
                        $inUse[$id] = ($inUse[$id] ?? 0) + 1;
                    }
                    // 着手した工程: 直近の稼働日の朝に始めた形にする
                    $st = $cal->align(($cal->isWorkday($today) && $now->gt($cal->align($today->copy())->addHour()) ? $today : $wd(-1))->copy())->addMinutes(20 + $k * 5);
                    $s->update(['status' => 'started', 'actual_start' => $st, 'plan_start' => $st, 'plan_end' => $cal->add($st, $s->minutes()), 'started_by' => $users['F1004']->id]);
                }
            }
            $o->refreshStatus();
        }

        // 完成した受注は、箱を棚に入れる。出荷済みは積み込みまで
        $slot = 1;
        foreach ($orders as [$o, $prog]) {
            if (! in_array($prog, ['done', 'shipped'], true)) {
                continue;
            }
            $o = $o->fresh();
            $o->ensurePackages();
            foreach ($o->packages()->get() as $p) {
                $p->moveTo($racks['01'.sprintf('%03d', (($slot++ - 1) % 12) + 1)], $users['F1003']);
                if ($prog === 'shipped') {
                    $p->ship($users['F1003']);
                }
            }
        }
        // 中間品の現物（打抜まで終わって貼りを待っている受注の、仕掛かりのパレット）
        $wip = $orders[4][0];
        Package::create(['label' => $wip->no.'W1', 'order_id' => $wip->id, 'kind' => 'wip', 'box_no' => 1, 'quantity' => $wip->quantity])->moveTo($racks['02001'], $users['F1004']);

        // 分納: 最後の受注（9,000枚）を、先に 4,000枚・あとから 5,000枚 の2ロットに分ける
        [$lo] = end($orders);
        $lo = $lo->fresh();
        $lo->split([['quantity' => 4000, 'boxes' => 1, 'due_date' => $wd(6), 'ship_date' => $wd(5)], ['quantity' => $lo->quantity - 4000, 'boxes' => max(1, $lo->boxes - 1), 'due_date' => $lo->due_date, 'ship_date' => $lo->ship_date]], $users['F1001']);

        $run = $planner->replan('見本のデータを入れた', $users['F1001'], $now);
        $this->info('見本を入れました: 受注 '.Order::count().' 件・工程 '.OrderStep::count().' 件・棚 '.Rack::count().'・現物 '.Package::count().' 件。計画（'.$run->engineLabel().'）: '.$run->status.' '.$run->message);
        // 元に戻すジョブ（kdeck）が読む1行
        $this->line(json_encode(['orders' => Order::count(), 'steps' => OrderStep::count(), 'racks' => Rack::count(), 'packages' => Package::count(), 'materials' => Material::count(), 'plan' => $run->status]));
        return $run->status === 'done' ? self::SUCCESS : self::FAILURE;
    }
}
