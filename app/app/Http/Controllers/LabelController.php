<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Rack;

/** 看板・ラベル・棚番の印刷（ログインしている人だけ）。バーコードは CODE39 */
class LabelController extends Controller
{
    /** 受注1件ぶん: 工程ごとの看板と、箱ごとの製品ラベル */
    public function order(Order $order)
    {
        $order->load(['customer', 'steps.resource', 'steps.lot', 'packages', 'lots']);
        $boxes = [];
        // ロットに分けた受注は、箱番は受注の通しで、数量と出荷予定はロットのもの
        foreach ($order->parts() as $p) {
            for ($i = 1; $i <= max(1, (int) $p->boxes); $i++) {
                $n = count($boxes) + 1;
                $boxes[] = ['no' => $n, 'label' => $order->no.sprintf('%02d', $n), 'qty' => (int) ceil($p->quantity / max(1, (int) $p->boxes)), 'lot' => $p->lotPart()?->label(), 'ship' => $p->ship_date];
            }
        }
        return view('labels.order', ['o' => $order, 'boxes' => $boxes, 'wip' => $order->packages->where('kind', 'wip')]);
    }

    /** 棚番のラベル（全部か、区画ごと） */
    public function racks()
    {
        $q = Rack::where('active', true)->orderBy('code');
        if ($z = request('zone')) {
            $q->where('zone', $z);
        }
        return view('labels.racks', ['racks' => $q->get()]);
    }
}
