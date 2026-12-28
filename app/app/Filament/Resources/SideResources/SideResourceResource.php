<?php

namespace App\Filament\Resources\SideResources;

use App\Filament\Resources\SideResources\Pages;
use App\Models\SideResource;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 人・金型（機械のほかに工程が使うもの）。工程の型・受注の工程の「使う人・金型」で選ぶ */
class SideResourceResource extends Resource
{
    protected static ?string $model = SideResource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = '人・金型';

    protected static ?string $pluralModelLabel = '人・金型';

    protected static ?string $navigationLabel = '人・金型';

    protected static string|\UnitEnum|null $navigationGroup = 'マスタ';

    protected static ?int $navigationSort = 42;

    protected static ?string $slug = 'side-resources';

    public static function canAccess(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return false; }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextInput::make('code')->label('コード')->required()->maxLength(20)->unique(ignoreRecord: true),
            TextInput::make('name')->label('名前')->required()->maxLength(60)->placeholder('打抜・貼りの担当／抜型 K-01 など'),
            Select::make('kind')->label('種類')->options(SideResource::KINDS)->default('person')->required()->selectablePlaceholder(false),
            TextInput::make('capacity')->label('同時に使える数')->numeric()->required()->default(1)->minValue(1)->maxValue(99)->helperText('1人の担当・1枚の型なら 1。2人の班なら 2'),
            TextInput::make('sort')->label('並び順')->numeric()->default(0),
            TextInput::make('note')->label('メモ')->maxLength(200)->columnSpan(2),
            Toggle::make('active')->label('使う')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('コード')->weight('bold')->sortable(),
            TextColumn::make('name')->label('名前')->searchable(),
            TextColumn::make('kind')->label('種類')->formatStateUsing(fn ($state) => SideResource::KINDS[$state] ?? $state),
            TextColumn::make('capacity')->label('同時に使える数')->alignEnd(),
            IconColumn::make('active')->label('使う')->boolean(),
        ])->defaultSort('sort')->recordActions([EditAction::make()])
            ->description('機械のほかに、工程がはじめから終わりまで使うものです。計画は、同時に使える数を超えて工程を重ねません。直したら、計画ボードで「組み直す」を押してください。');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSideResources::route('/'), 'create' => Pages\CreateSideResource::route('/create'), 'edit' => Pages\EditSideResource::route('/{record}/edit')];
    }
}
