<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderStep;
use App\Models\Package;
use App\Models\Rack;

/**
 * 現場で読んだバーコードが何かを見分ける。
 *  - 棚番（棚マスタにある番号）
 *  - 現物のラベル（製品=受注番号＋箱番2桁／中間品=登録した番号）
 *  - 看板（受注番号＋工程の番号2桁）
 *  - 受注番号
 * 同じ番号が2つに当たるときは、上の順で先に当たったものにする。
 */
class Floor
{
    /** @return array{type: string, code: string, rack?: Rack, package?: Package, step?: OrderStep, order?: Order} */
    public static function identify(string $raw, ?string $want = null): array
    {
        $code = strtoupper(preg_replace('/[\s*]+/', '', mb_convert_kana($raw, 'a')));
        if ($code === '') {
            return ['type' => 'empty', 'code' => ''];
        }
        if ($r = Rack::where('code', $code)->first()) {
            return ['type' => 'rack', 'code' => $code, 'rack' => $r];
        }
        // 工程の実績の画面では看板を先に見る（ロットに分けた受注は、先のロットの箱番と、後のロットの工程の番号が同じ番号になることがある）
        if ($want === 'step' && ($hit = self::kanban($code)) && $hit['step']->status !== 'done') {
            return $hit;
        }
        if ($p = Package::with(['order.customer', 'rack'])->where('label', $code)->first()) {
            return ['type' => 'package', 'code' => $code, 'package' => $p, 'order' => $p->order];
        }
        if ($hit = self::kanban($code)) {
            return $hit;
        }
        if ($o = Order::with(['customer', 'steps.resource', 'packages.rack'])->where('no', $code)->first()) {
            return ['type' => 'order', 'code' => $code, 'order' => $o];
        }
        return ['type' => 'unknown', 'code' => $code];
    }

    /** 看板（受注番号＋工程の番号2桁）に当たる工程 */
    private static function kanban(string $code): ?array
    {
        if (strlen($code) <= 2 || ! ctype_digit(substr($code, -2))) {
            return null;
        }
        $o = Order::where('no', substr($code, 0, -2))->first();
        $s = $o ? OrderStep::with(['order.customer', 'resource', 'lot'])->where('order_id', $o->id)->where('seq', (int) substr($code, -2))->first() : null;
        return $s ? ['type' => 'step', 'code' => $code, 'step' => $s, 'order' => $o] : null;
    }
}
