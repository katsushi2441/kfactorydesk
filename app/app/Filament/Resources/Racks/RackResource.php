<?php

namespace App\Filament\Resources\Racks;

use App\Filament\Resources\Racks\Pages;
use App\Models\Rack;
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

/** 棚（置き場所）。棚番のバーコードを貼り、現物を入れるときに読む */
class RackResource extends Resource
{
    protected static ?string $model = Rack::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $modelLabel = '棚';

    protected static ?string $pluralModelLabel = '棚';

    protected static ?string $navigationLabel = '棚';

    protected static string|\UnitEnum|null $navigationGroup = 'マスタ';

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'racks';

    public static function canAccess(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate() && \App\Models\Package::where('rack_id', $record->id)->count() === 0; }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('code')->label('棚番（バーコードの番号）')->required()->unique(ignoreRecord: true)->maxLength(20)->regex('/^[A-Z0-9\-]{1,20}$/')
                ->validationMessages(['regex' => '棚番は半角の英大文字・数字・ハイフン20文字までです（バーコードにできる字）。']),
            TextInput::make('zone')->label('区画')->maxLength(40)->helperText('製品倉庫・中間品置き場・出荷場 など'),
            TextInput::make('name')->label('メモ')->maxLength(100),
            Toggle::make('active')->label('使う')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('棚番')->badge()->sortable()->searchable(),
            TextColumn::make('zone')->label('区画')->placeholder('—'),
            TextColumn::make('packages_count')->label('いまある現物')->counts('packages')->alignEnd(),
            IconColumn::make('active')->label('使う')->boolean(),
        ])->defaultSort('code')->filters([SelectFilter::make('zone')->label('区画')->options(fn () => \App\Models\Rack::whereNotNull('zone')->distinct()->pluck('zone', 'zone')->all())])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRacks::route('/'), 'create' => Pages\CreateRack::route('/create'), 'edit' => Pages\EditRack::route('/{record}/edit')];
    }
}
