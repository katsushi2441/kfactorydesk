<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\AuditLog;
use Filament\Actions\Action;
use App\Services\Planner;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('labels')->label('看板・ラベルを印刷')->icon('heroicon-o-qr-code')->color('gray')->url(fn () => url('/labels/order/'.$this->record->id))->openUrlInNewTab(),
            Action::make('board')->label('計画ボードで見る')->icon('heroicon-o-calendar-days')->color('gray')->url(fn () => url('/admin/plan-board?order='.$this->record->no)),
            Action::make('split')->label('ロットに分ける（分納）')->icon('heroicon-o-scissors')->color('gray')
                ->visible(fn () => auth()->user()?->canPlan() && $this->record->status === 'open')
                ->modalHeading('ロットに分ける（分納）')
                ->modalDescription('数量を分けて、ロットごとに納期・出荷予定日・箱数を決めます。工程はロットごとに流れ、計画はロットごとの出荷予定日に間に合わせます。まだ着手していない受注だけ分けられます。')
                ->fillForm(function () {
                    $o = $this->record;
                    if ($o->lots()->exists()) {
                        return ['rows' => $o->lots()->get()->map(fn ($l) => ['quantity' => $l->quantity, 'boxes' => $l->boxes, 'due_date' => $l->due_date->toDateString(), 'ship_date' => $l->ship_date?->toDateString()])->all()];
                    }
                    $q1 = (int) ceil($o->quantity / 2);
                    $b1 = max(1, (int) ceil($o->boxes / 2));
                    $d = ['due_date' => $o->due_date?->toDateString(), 'ship_date' => $o->ship_date?->toDateString()];
                    return ['rows' => [['quantity' => $q1, 'boxes' => $b1] + $d, ['quantity' => $o->quantity - $q1, 'boxes' => max(1, $o->boxes - $b1)] + $d]];
                })
                ->schema([
                    Repeater::make('rows')->label('ロット（合計が受注の数量になるように）')->minItems(2)->maxItems(10)->columns(8)->addActionLabel('ロットを足す')->reorderable(false)->schema([
                        TextInput::make('quantity')->label('数量')->numeric()->required()->minValue(1)->columnSpan(2),
                        TextInput::make('boxes')->label('箱数')->numeric()->required()->minValue(1)->maxValue(99)->columnSpan(2),
                        DatePicker::make('due_date')->label('納期')->required()->columnSpan(2),
                        DatePicker::make('ship_date')->label('出荷予定日')->columnSpan(2),
                    ]),
                ])
                ->action(function (array $data) {
                    try {
                        $this->record->split($data['rows'] ?? [], auth()->user());
                        $run = app(Planner::class)->replan('ロットに分けた: '.$this->record->no, auth()->user());
                        Notification::make()->title('ロットに分けました')->body($run->status === 'done' ? '計画を組み直しました（動いた工程 '.$run->steps_moved.' 件・遅れる受注 '.$run->orders_late.' 件）。' : '計画は組み直せませんでした。計画ボードで「組み直す」を押してください: '.$run->message)->success()->send();
                        $this->redirect(OrderResource::getUrl('edit', ['record' => $this->record]));
                    } catch (\DomainException $e) {
                        Notification::make()->title('分けられませんでした')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('unsplit')->label('ロットをやめる')->icon('heroicon-o-arrows-pointing-in')->color('gray')
                ->visible(fn () => auth()->user()?->canPlan() && $this->record->status === 'open' && $this->record->lots()->exists())
                ->requiresConfirmation()->modalHeading('ロットをやめて、1つの受注に戻しますか')->modalDescription('2つ目からのロットの工程が消え、1つの流れに戻ります。納期・出荷予定日は、いまの受注の欄のものになります。')
                ->action(function () {
                    try {
                        $this->record->unsplit(auth()->user());
                        app(Planner::class)->replan('ロットをやめた: '.$this->record->no, auth()->user());
                        Notification::make()->title('1つの受注に戻しました')->success()->send();
                        $this->redirect(OrderResource::getUrl('edit', ['record' => $this->record]));
                    } catch (\DomainException $e) {
                        Notification::make()->title('戻せませんでした')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Action::make('cancel')->label('取り消す')->color('danger')->icon('heroicon-o-x-circle')
                ->visible(fn () => in_array($this->record->status, ['open', 'making'], true))
                ->requiresConfirmation()->modalHeading('この受注を取り消しますか')->modalDescription('取り消すと、計画から外れます。受注は消えずに残ります。')
                ->action(function () {
                    $this->record->update(['status' => 'cancelled']);
                    AuditLog::note('order', '受注を取り消した: '.$this->record->label(), null, 'order:'.$this->record->id);
                    $this->redirect(OrderResource::getUrl('index'));
                }),
            DeleteAction::make(),
        ];
    }
}
