<?php

namespace App\Filament\Resources\Machines;

use App\Filament\Resources\Machines\Pages;
use App\Models\Machine;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 機械・ライン・外注先（計画で同時に1件しか受けられないもの） */
class MachineResource extends Resource
{
    protected static ?string $model = Machine::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $modelLabel = '機械・外注先';

    protected static ?string $pluralModelLabel = '機械・外注先';

    protected static ?string $navigationLabel = '機械・外注先';

    protected static string|\UnitEnum|null $navigationGroup = 'マスタ';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'machines';

    public static function canAccess(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate() && $record->steps()->count() === 0; }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('code')->label('記号')->required()->unique(ignoreRecord: true)->maxLength(20),
            TextInput::make('name')->label('名前')->required()->maxLength(100),
            Select::make('kind')->label('種類')->options(\App\Models\Machine::KINDS)->default('machine')->required()
                ->helperText('外注先は、同時に何件でも出せるものとして計画します。'),
            Select::make('work_pattern_id')->label('稼働の型')->options(fn () => \App\Models\WorkPattern::orderBy('name')->pluck('name', 'id'))
                ->placeholder('工場の決まった稼働（'.config('kfactorydesk.work_start').'〜'.config('kfactorydesk.work_end').'）')->helperText('交替勤務などで、この機械だけ稼働の時間が違うとき'),
            TextInput::make('sort')->label('並び順')->numeric()->default(0),
            Toggle::make('active')->label('使う')->default(true)->inline(false),
            Textarea::make('note')->label('備考')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('記号')->badge(),
            TextColumn::make('name')->label('名前')->weight('bold'),
            TextColumn::make('kind')->label('種類')->formatStateUsing(fn ($state) => \App\Models\Machine::KINDS[$state] ?? $state),
            TextColumn::make('workPattern.name')->label('稼働の型')->placeholder('工場の決まった稼働'),
            IconColumn::make('active')->label('使う')->boolean(),
        ])->defaultSort('sort')->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListMachines::route('/'), 'create' => Pages\CreateMachine::route('/create'), 'edit' => Pages\EditMachine::route('/{record}/edit')];
    }
}
