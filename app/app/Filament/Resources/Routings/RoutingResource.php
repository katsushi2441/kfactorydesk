<?php

namespace App\Filament\Resources\Routings;

use App\Filament\Resources\Routings\Pages;
use App\Models\Routing;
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

/** 工程の型（よく使う工程の並び）。受注を入れるときに選ぶと、工程が写る */
class RoutingResource extends Resource
{
    protected static ?string $model = Routing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static ?string $modelLabel = '工程の型';

    protected static ?string $pluralModelLabel = '工程の型';

    protected static ?string $navigationLabel = '工程の型';

    protected static string|\UnitEnum|null $navigationGroup = 'マスタ';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'routings';

    public static function canAccess(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate(); }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('型の名前')->required()->maxLength(60),
            Repeater::make('steps')->label('工程')->relationship()->orderColumn(false)->columns(10)->defaultItems(1)->addActionLabel('工程を足す')->schema([
                TextInput::make('seq')->label('順')->numeric()->required()->minValue(1)->columnSpan(1),
                TextInput::make('name')->label('工程')->required()->maxLength(40)->columnSpan(2),
                Select::make('resource_id')->label('機械・外注先')->options(fn () => \App\Models\Machine::where('active', true)->orderBy('sort')->get()->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name]))->columnSpan(3),
                TextInput::make('setup_minutes')->label('段取り（分）')->numeric()->default(0)->minValue(0)->columnSpan(2),
                TextInput::make('seconds_per_unit')->label('1個あたり（秒）')->numeric()->default(0)->minValue(0)->columnSpan(2),
                Select::make('resource_options')->label('代わりに使える機械')->multiple()->options(fn () => \App\Models\Machine::where('active', true)->where('kind', 'machine')->orderBy('sort')->get()->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name]))->columnSpan(6),
                Select::make('side_resource_ids')->label('使う人・金型')->multiple()->options(fn () => \App\Models\SideResource::options())->columnSpan(6),
                    TextInput::make('setup_key')->label('段取りの組')->maxLength(40)->placeholder('用紙・色・抜型など')->columnSpan(3),
                TextInput::make('setup_minutes_same')->label('同じ組が続くときの段取り（分）')->numeric()->minValue(0)->columnSpan(3),
            ])->helperText('かかる時間は「段取り＋数量×1個あたり」。外注先は、段取りの欄に、出してから戻るまでの稼働の時間（分）を入れます。'),
            Repeater::make('materials')->label('材料')->relationship()->columns(6)->defaultItems(0)->addActionLabel('材料を足す')->schema([
                Select::make('material_id')->label('材料')->options(fn () => \App\Models\Material::where('active', true)->orderBy('code')->get()->mapWithKeys(fn ($m) => [$m->id => $m->label().'（'.$m->unit.'）']))->required()->columnSpan(4),
                TextInput::make('quantity_per')->label('製品1個あたり')->numeric()->required()->minValue(0.0001)->columnSpan(2),
            ])->helperText('ロスの分を見込むなら、1.03 のように入れます。'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('型')->weight('bold'),
            TextColumn::make('flow')->label('工程')->state(fn (\App\Models\Routing $r) => $r->steps->pluck('name')->implode(' → ')),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRoutings::route('/'), 'create' => Pages\CreateRouting::route('/create'), 'edit' => Pages\EditRouting::route('/{record}/edit')];
    }
}
