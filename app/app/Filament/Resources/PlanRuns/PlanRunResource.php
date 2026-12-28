<?php

namespace App\Filament\Resources\PlanRuns;

use App\Filament\Resources\PlanRuns\Pages;
use App\Models\PlanRun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 組み直しの記録（いつ・だれが・なぜ・何件動いたか）。読むだけ */
class PlanRunResource extends Resource
{
    protected static ?string $model = PlanRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?string $modelLabel = '組み直しの記録';

    protected static ?string $pluralModelLabel = '組み直しの記録';

    protected static ?string $navigationLabel = '組み直しの記録';

    protected static ?int $navigationSort = 25;

    protected static ?string $slug = 'plan-runs';

    public static function canCreate(): bool { return false; }

    public static function canEdit(Model $record): bool { return false; }

    public static function canDelete(Model $record): bool { return false; }

    public static function form(Schema $schema): Schema { return $schema; }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('at')->label('いつ')->dateTime('n/j H:i')->sortable(),
            TextColumn::make('user_name')->label('だれが')->placeholder('—'),
            TextColumn::make('reason')->label('理由')->placeholder('—')->wrap(),
            TextColumn::make('engine')->label('エンジン')->formatStateUsing(fn ($state) => PlanRun::ENGINES[$state] ?? $state)->badge()->color('gray'),
            TextColumn::make('steps_moved')->label('動いた工程')->alignEnd()->suffix(' 件'),
            TextColumn::make('orders_late')->label('遅れる受注')->alignEnd()->suffix(' 件')->color(fn ($state) => $state > 0 ? 'danger' : null),
            TextColumn::make('status')->label('結果')->badge()->formatStateUsing(fn ($state) => $state === 'done' ? '済み' : '失敗')->color(fn ($state) => $state === 'done' ? 'success' : 'danger')
                ->description(fn (PlanRun $r) => $r->status === 'failed' ? mb_substr((string) $r->message, 0, 120) : null),
        ])->defaultSort('id', 'desc')
            ->recordActions([Action::make('open')->label('動いた工程を見る')->icon('heroicon-o-eye')->color('gray')->url(fn (PlanRun $r) => url('/admin/plan-board?run='.$r->id))->visible(fn (PlanRun $r) => $r->steps_moved > 0)]);
    }

    public static function getPages(): array { return ['index' => Pages\ListPlanRuns::route('/')]; }
}
