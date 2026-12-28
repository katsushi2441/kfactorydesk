<?php

namespace App\Filament\Pages;

use App\Models\Order;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/**
 * 出荷の予定。日ごとに、出す受注が「完成したか・箱がどの棚にあるか・何箱積んだか」を並べる。
 * 出荷予定日を過ぎても積み込んでいない受注は、いちばん上に出す。
 */
class Shipments extends Page
{
    protected string $view = 'filament.pages.shipments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = '出荷の予定';

    protected static ?string $title = '出荷の予定';

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'shipments';

    #[Url]
    public ?string $from = null;

    public int $days = 7;

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->from)) {
            $this->from = now()->toDateString();
        }
    }

    public function shift(int $n): void { $this->from = Carbon::parse($this->from)->addDays($n)->toDateString(); }

    public function today(): void { $this->from = now()->toDateString(); }

    public static function row(Order $o): array
    {
        $prod = $o->packages->where('kind', 'product');
        $racks = $prod->whereNotNull('rack_id')->groupBy(fn ($p) => $p->rack->code)->map->count();
        return ['o' => $o, 'lot' => $o->lotPart()?->label(), 'boxes' => (int) $o->boxes, 'in_rack' => $prod->whereNotNull('rack_id')->count(), 'shipped' => $prod->whereNotNull('shipped_at')->count(),
            'racks' => $racks, 'late' => $o->isLate(), 'plan_end' => $o->planEnd(), 'next' => $o->steps->firstWhere('status', '!=', 'done')];
    }

    private const WITH = ['customer', 'steps.resource', 'steps.lot', 'packages.rack', 'lots'];

    /** 出荷予定日がこの期間の受注（ロットに分けた受注は、ロットごとに1行）。出荷予定日・受注番号・ロットの順 */
    public static function between(string $from, string $to): \Illuminate\Support\Collection
    {
        return Order::with(self::WITH)->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereBetween('ship_date', [$from, $to])->orWhereHas('lots', fn ($l) => $l->whereBetween('ship_date', [$from, $to])))->orderBy('no')->get()
            ->flatMap(fn (Order $o) => $o->parts())->filter(fn (Order $p) => $p->ship_date && $p->ship_date->toDateString() >= $from && $p->ship_date->toDateString() <= $to)
            ->sortBy(fn (Order $p) => $p->ship_date->toDateString().'|'.$p->no.'|'.sprintf('%02d', $p->lotPart()?->lot_no ?? 0))->values()->map(fn (Order $p) => self::row($p));
    }

    /** 出荷予定日を過ぎて、まだ積み込んでいない受注（ロット） */
    public static function overdue(string $before): \Illuminate\Support\Collection
    {
        return Order::with(self::WITH)->whereIn('status', ['open', 'making', 'made'])
            ->where(fn ($q) => $q->where('ship_date', '<', $before)->orWhereHas('lots', fn ($l) => $l->where('ship_date', '<', $before)))->orderBy('no')->get()
            ->flatMap(fn (Order $o) => $o->parts())->filter(fn (Order $p) => in_array($p->status, ['open', 'making', 'made'], true) && $p->ship_date && $p->ship_date->toDateString() < $before)
            ->sortBy(fn (Order $p) => $p->ship_date->toDateString().'|'.$p->no)->values()->map(fn (Order $p) => self::row($p));
    }

    protected function getViewData(): array
    {
        $from = Carbon::parse($this->from)->startOfDay();
        $to = $from->copy()->addDays($this->days - 1);
        $overdue = self::overdue(min($from->toDateString(), now()->toDateString()));
        $byDay = self::between($from->toDateString(), $to->toDateString())->groupBy(fn ($r) => $r['o']->ship_date->toDateString());
        return ['overdue' => $overdue, 'byDay' => $byDay, 'fromDate' => $from, 'toDate' => $to];
    }
}
