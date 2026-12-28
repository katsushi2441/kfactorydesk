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
        return ['o' => $o, 'boxes' => (int) $o->boxes, 'in_rack' => $prod->whereNotNull('rack_id')->count(), 'shipped' => $prod->whereNotNull('shipped_at')->count(),
            'racks' => $racks, 'late' => $o->isLate(), 'plan_end' => $o->planEnd(), 'next' => $o->steps->firstWhere('status', '!=', 'done')];
    }

    protected function getViewData(): array
    {
        $from = Carbon::parse($this->from)->startOfDay();
        $to = $from->copy()->addDays($this->days - 1);
        $with = ['customer', 'steps.resource', 'packages.rack'];
        $overdue = Order::with($with)->whereIn('status', ['open', 'making', 'made'])->whereNotNull('ship_date')->where('ship_date', '<', min($from->toDateString(), now()->toDateString()))
            ->orderBy('ship_date')->orderBy('no')->get()->map(fn (Order $o) => self::row($o));
        $byDay = Order::with($with)->where('status', '!=', 'cancelled')->whereBetween('ship_date', [$from->toDateString(), $to->toDateString()])->orderBy('ship_date')->orderBy('no')->get()
            ->groupBy(fn (Order $o) => $o->ship_date->toDateString())->map(fn ($g) => $g->map(fn (Order $o) => self::row($o)));
        return ['overdue' => $overdue, 'byDay' => $byDay, 'fromDate' => $from, 'toDate' => $to];
    }
}
