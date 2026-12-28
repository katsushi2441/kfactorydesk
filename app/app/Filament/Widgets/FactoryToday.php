<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Shipments;
use App\Models\Order;
use App\Models\OrderStep;
use App\Models\PlanRun;
use Filament\Widgets\Widget;

/** ホーム: 今日と次の稼働日の出荷・期限に遅れる受注・いま着手している工程・直近の組み直し */
class FactoryToday extends Widget
{
    protected string $view = 'filament.widgets.factory-today';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 1;

    protected function getViewData(): array
    {
        $with = ['customer', 'steps.resource', 'packages.rack'];
        $today = now()->toDateString();
        $ship = Shipments::between($today, $today);
        // 次の出荷の日（ロットに分けた受注は、ロットの出荷予定日）
        $nextDay = collect([Order::where('status', '!=', 'cancelled')->whereDoesntHave('lots')->where('ship_date', '>', $today)->min('ship_date'),
            \App\Models\OrderLot::whereHas('order', fn ($q) => $q->where('status', '!=', 'cancelled'))->where('ship_date', '>', $today)->min('ship_date')])
            ->filter()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->toDateString())->min();
        $next = $nextDay ? Shipments::between($nextDay, $nextDay) : collect();
        return [
            'ship' => $ship, 'next' => $next, 'nextDay' => $nextDay ? \Illuminate\Support\Carbon::parse($nextDay) : null,
            'overdue' => Shipments::overdue($today)->count(),
            'late' => Order::with(['steps.lot', 'customer', 'lots', 'packages'])->whereIn('status', ['open', 'making'])->get()->filter(fn (Order $o) => $o->isLate())->values(),
            'started' => OrderStep::with(['order', 'resource'])->where('status', 'started')->orderBy('actual_start')->get(),
            'run' => PlanRun::orderByDesc('id')->first(),
        ];
    }
}
