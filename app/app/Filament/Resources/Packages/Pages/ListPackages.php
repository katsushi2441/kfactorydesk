<?php

namespace App\Filament\Resources\Packages\Pages;

use App\Filament\Resources\Packages\PackageResource;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Package;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListPackages extends ListRecords
{
    protected static string $resource = PackageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // 中間品（仕掛かりのパレットなど）の現物を登録する。ラベルの番号は 受注番号＋W＋連番（製品のラベル・看板の番号と重ならない）
            Action::make('wip')->label('中間品を登録')->icon('heroicon-o-plus')->color('gray')
                ->modalDescription('工程の途中で棚に置くパレットなどを、現物として登録します。ラベルは、受注の「看板・ラベル」のページに出ます。棚に入れるのは「現場（バーコード）」の画面です。')
                ->schema([
                    Select::make('order_id')->label('受注')->required()
                        ->options(fn () => Order::whereIn('status', ['open', 'making'])->orderByDesc('id')->limit(300)->get()->mapWithKeys(fn (Order $o) => [$o->id => $o->no.' '.$o->item_name])),
                    TextInput::make('quantity')->label('数量')->numeric()->minValue(1)->required(),
                ])
                ->action(function (array $data): void {
                    $o = Order::findOrFail($data['order_id']);
                    $p = Package::registerWip($o, (int) $data['quantity'], auth()->user());
                    Notification::make()->title('中間品を登録しました: '.$p->label)->body('受注の「看板・ラベル」のページでラベルを印刷し、現場の画面で棚に入れてください。')->success()->send();
                }),
        ];
    }
}
