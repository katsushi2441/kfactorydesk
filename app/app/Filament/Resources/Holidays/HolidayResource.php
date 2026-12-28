<?php

namespace App\Filament\Resources\Holidays;

use App\Filament\Resources\Holidays\Pages;
use App\Models\Holiday;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 休みの日（祝日・会社の休み）と臨時の出勤日。直したら、計画ボードで組み直す */
class HolidayResource extends Resource
{
    protected static ?string $model = Holiday::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static ?string $modelLabel = '休みの日';

    protected static ?string $pluralModelLabel = '休みの日';

    protected static ?string $navigationLabel = '休みの日';

    protected static string|\UnitEnum|null $navigationGroup = 'マスタ';

    protected static ?int $navigationSort = 45;

    protected static ?string $slug = 'holidays';

    public static function canAccess(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate(); }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            DatePicker::make('date')->label('日付')->required()->unique(ignoreRecord: true),
            Select::make('kind')->label('種類')->options(Holiday::KINDS)->default('off')->required()->selectablePlaceholder(false),
            TextInput::make('name')->label('名前')->maxLength(60)->placeholder('元日・夏休み・棚卸し など'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('date')->label('日付')->date('Y/n/j（D）')->sortable(),
            TextColumn::make('kind')->label('種類')->badge()->formatStateUsing(fn ($state) => $state === 'work' ? '出勤' : '休み')->color(fn ($state) => $state === 'work' ? 'info' : 'gray'),
            TextColumn::make('name')->label('名前')->placeholder('—'),
        ])->defaultSort('date')->recordActions([EditAction::make(), DeleteAction::make()])
            ->description('計画は、休みの日には置きません。足したり消したりしたら、計画ボードで「組み直す」を押してください。');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListHolidays::route('/'), 'create' => Pages\CreateHoliday::route('/create'), 'edit' => Pages\EditHoliday::route('/{record}/edit')];
    }
}
