<?php

namespace App\Filament\Resources\Packages;

use App\Filament\Resources\Packages\Pages;
use App\Models\Package;
use App\Models\Rack;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 現物（箱・パレット）がどの棚にあるか。読むだけ（動かすのは「現場」の画面でバーコードを読む） */
class PackageResource extends Resource
{
    protected static ?string $model = Package::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?string $modelLabel = '棚の現物';

    protected static ?string $pluralModelLabel = '棚の現物';

    protected static ?string $navigationLabel = '棚の現物';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'packages';

    public static function canCreate(): bool { return false; }

    public static function canEdit(Model $record): bool { return false; }

    public static function canDelete(Model $record): bool { return false; }

    public static function form(Schema $schema): Schema { return $schema; }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['order.customer', 'rack']))
            ->columns([
                TextColumn::make('rack.code')->label('棚')->badge()->placeholder('棚に無い')->sortable()->description(fn (Package $p) => $p->rack?->zone),
                TextColumn::make('label')->label('ラベル')->searchable()->fontFamily('mono'),
                TextColumn::make('kind')->label('種類')->formatStateUsing(fn ($state) => Package::KINDS[$state] ?? $state)->badge()->color(fn ($state) => $state === 'wip' ? 'warning' : 'gray'),
                TextColumn::make('order.no')->label('受注番号')->searchable()->weight('bold')->description(fn (Package $p) => $p->order->item_name),
                TextColumn::make('order.customer.name')->label('得意先')->placeholder('—'),
                TextColumn::make('quantity')->label('数量')->numeric()->alignEnd(),
                TextColumn::make('order.ship_date')->label('出荷予定')->date('n/j（D）')->sortable(),
                TextColumn::make('stored_at')->label('棚に入れた')->dateTime('n/j H:i')->placeholder('—'),
                TextColumn::make('shipped_at')->label('積み込み')->dateTime('n/j H:i')->placeholder('—')->description(fn (Package $p) => $p->kind === 'wip' && $p->shipped_at ? '使い切った' : null),
            ])
            ->filters([
                SelectFilter::make('rack_id')->label('棚')->options(fn () => Rack::orderBy('code')->get()->mapWithKeys(fn ($r) => [$r->id => $r->label()]))->searchable(),
                TernaryFilter::make('shipped')->label('積み込み')->placeholder('まだのもの')->trueLabel('積み込み済み')->falseLabel('まだのもの')
                    ->queries(true: fn ($query) => $query->whereNotNull('shipped_at'), false: fn ($query) => $query->whereNull('shipped_at'), blank: fn ($query) => $query->whereNull('shipped_at')),
            ])
            ->recordActions([
                \Filament\Actions\Action::make('useUp')->label('使い切った')->color('gray')->requiresConfirmation()
                    ->modalDescription('この中間品を、次の工程に入れて使い切ったものとして、棚から外します。')
                    ->visible(fn (Package $p) => $p->kind === 'wip' && ! $p->shipped_at)
                    ->action(function (Package $p): void {
                        $p->useUp(auth()->user());
                        \Filament\Notifications\Notification::make()->title('使い切りにしました: '.$p->label)->success()->send();
                    }),
            ])
            ->defaultSort('label');
    }

    public static function getPages(): array { return ['index' => Pages\ListPackages::route('/')]; }
}
