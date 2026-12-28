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
        $ship = Order::with($with)->where('status', '!=', 'cancelled')->whereDate('ship_date', $today)->orderBy('no')->get()->map(fn (Order $o) => Shipments::row($o));
        $nextDay = Order::where('status', '!=', 'cancelled')->where('ship_date', '>', $today)->min('ship_date');
        $next = $nextDay ? Order::with($with)->where('status', '!=', 'cancelled')->whereDate('ship_date', $nextDay)->orderBy('no')->get()->map(fn (Order $o) => Shipments::row($o)) : collect();
        return [
            'ship' => $ship, 'next' => $next, 'nextDay' => $nextDay ? \Illuminate\Support\Carbon::parse($nextDay) : null,
            'overdue' => Order::whereIn('status', ['open', 'making', 'made'])->whereNotNull('ship_date')->where('ship_date', '<', $today)->count(),
            'late' => Order::with(['steps', 'customer'])->whereIn('status', ['open', 'making'])->get()->filter(fn (Order $o) => $o->isLate())->values(),
            'started' => OrderStep::with(['order', 'resource'])->where('status', 'started')->orderBy('actual_start')->get(),
            'run' => PlanRun::orderByDesc('id')->first(),
        ];
    }
}
