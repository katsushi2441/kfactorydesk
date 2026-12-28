<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\AuditLog;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('labels')->label('看板・ラベルを印刷')->icon('heroicon-o-qr-code')->color('gray')->url(fn () => url('/labels/order/'.$this->record->id))->openUrlInNewTab(),
            Action::make('board')->label('計画ボードで見る')->icon('heroicon-o-calendar-days')->color('gray')->url(fn () => url('/admin/plan-board?order='.$this->record->no)),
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
