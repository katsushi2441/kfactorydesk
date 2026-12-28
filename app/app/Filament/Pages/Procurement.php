<?php

namespace App\Filament\Pages;

use App\Models\AuditLog;
use App\Models\Material;
use App\Models\MaterialArrival;
use App\Models\MaterialPlan;
use App\Models\PlanRun;
use App\Services\Planner;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * 材料の手配。材料ごとの「在庫＋入荷の予定−これから使う数」と、入荷の予定、発注の案を並べる。
 * 発注の案は、計画のエンジンが frePPLe のときに、組み直しのたびに出る（材料が入る日に合わせて工程を置いたうえで、足りない分をいつまでに発注するか）。
 * 内蔵のエンジンは材料を見ないので、過不足の数だけを見せる。
 */
class Procurement extends Page
{
    protected string $view = 'filament.pages.procurement';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $navigationLabel = '材料の手配';

    protected static ?string $title = '材料の手配';

    protected static ?int $navigationSort = 25;

    protected static ?string $slug = 'procurement';

    public function canAct(): bool { return (bool) auth()->user()?->canPlan(); }

    /** 入荷を受け入れる（在庫に足す） */
    public function receive(int $id): void
    {
        if (! $this->canAct()) {
            return;
        }
        try {
            MaterialArrival::findOrFail($id)->receive(auth()->user());
            Notification::make()->title('受け入れて、在庫に足しました')->success()->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();
        }
    }

    /** 発注の案を、入荷の予定（発注済み）にする。次の組み直しから、この入荷を当てにして計画する */
    public function adopt(int $id): void
    {
        if (! $this->canAct() || ! ($p = MaterialPlan::with('material')->find($id))) {
            return;
        }
        MaterialArrival::create(['material_id' => $p->material_id, 'quantity' => $p->quantity, 'due_date' => $p->arrive_at->toDateString(), 'note' => '発注の案から（'.now()->format('n/j').'）']);
        AuditLog::note('material', '発注の案を入荷の予定にした: '.$p->material->label().' '.Material::num($p->quantity).' '.$p->material->unit.'・'.$p->arrive_at->format('n/j').' に入る', auth()->user(), 'material:'.$p->material_id);
        $p->delete();
        Notification::make()->title('入荷の予定に入れました')->body('仕入先への発注は、いつもの方法で行ってください。')->success()->send();
    }

    protected function getViewData(): array
    {
        $rows = Material::where('active', true)->with('arrivals')->orderBy('code')->get()->map(function (Material $m) {
            $need = $m->need();
            $in = (float) $m->arrivals->sum('quantity');
            return ['m' => $m, 'need' => $need, 'incoming' => $in, 'balance' => $m->on_hand + $in - $need];
        });
        $run = PlanRun::where('status', 'done')->orderByDesc('id')->first();
        $plans = $run ? MaterialPlan::with('material')->where('plan_run_id', $run->id)->orderBy('order_at')->get() : collect();
        return ['rows' => $rows, 'arrivals' => MaterialArrival::with('material')->whereNull('received_at')->orderBy('due_date')->get(),
            'planRun' => $run, 'plans' => $plans, 'engine' => app(Planner::class)->engineName(), 'canAct' => $this->canAct()];
    }
}
