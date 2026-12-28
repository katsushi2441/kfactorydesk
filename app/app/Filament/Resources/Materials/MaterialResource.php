<?php

namespace App\Filament\Resources\Materials;

use App\Filament\Resources\Materials\Pages;
use App\Models\Material;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 材料。在庫・仕入先の日数・入荷の予定（発注済み）を持つ。過不足と発注の案は「材料の手配」で見る */
class MaterialResource extends Resource
{
    protected static ?string $model = Material::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $modelLabel = '材料';

    protected static ?string $pluralModelLabel = '材料';

    protected static ?string $navigationLabel = '材料';

    protected static string|\UnitEnum|null $navigationGroup = 'マスタ';

    protected static ?int $navigationSort = 25;

    protected static ?string $slug = 'materials';

    public static function canAccess(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate() && $record->orderMaterials()->count() === 0; }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('材料')->columns(4)->schema([
                TextInput::make('code')->label('コード')->required()->unique(ignoreRecord: true)->maxLength(20)->regex('/^[A-Z0-9\-]{1,20}$/')
                    ->validationMessages(['regex' => 'コードは半角の英大文字・数字・ハイフン20文字までです。']),
                TextInput::make('name')->label('名前')->required()->maxLength(100)->columnSpan(2),
                TextInput::make('unit')->label('単位')->default('枚')->required()->maxLength(10),
                TextInput::make('on_hand')->label('いまの在庫')->numeric()->required()->default(0)->helperText('最初の工程に着手すると、その受注の分が引かれます。数え直したら、ここを直します'),
                TextInput::make('supplier')->label('仕入先')->maxLength(60),
                TextInput::make('lead_days')->label('発注から入るまで（日）')->numeric()->required()->default(0)->minValue(0)->maxValue(365),
                Toggle::make('active')->label('使う')->default(true)->inline(false),
                TextInput::make('order_min')->label('発注の最小の数')->numeric()->default(0)->minValue(0)->helperText('決まりが無ければ 0'),
                TextInput::make('order_multiple')->label('発注の単位')->numeric()->default(0)->minValue(0)->helperText('決まりが無ければ 0'),
            ]),
            Section::make('入荷の予定（発注済み）')->schema([
                Repeater::make('arrivals')->label('')->relationship()->columns(6)->defaultItems(0)->addActionLabel('入荷の予定を足す')->schema([
                    DatePicker::make('due_date')->label('入る日')->required()->columnSpan(2),
                    TextInput::make('quantity')->label('数')->numeric()->required()->minValue(0.01)->columnSpan(1),
                    TextInput::make('note')->label('メモ')->maxLength(100)->columnSpan(3),
                ])->helperText('入ったら、「材料の手配」の画面で「受け入れる」を押すと在庫に足されます。'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $n = fn ($v) => Material::num((float) $v);
        return $table->columns([
            TextColumn::make('code')->label('コード')->badge()->sortable()->searchable(),
            TextColumn::make('name')->label('名前')->searchable()->wrap(),
            TextColumn::make('on_hand')->label('在庫')->alignEnd()->formatStateUsing(fn ($state, Material $m) => $n($state).' '.$m->unit),
            TextColumn::make('incoming')->label('入荷の予定')->alignEnd()->state(fn (Material $m) => $n($m->incoming())),
            TextColumn::make('need')->label('これから使う')->alignEnd()->state(fn (Material $m) => $n($m->need())),
            TextColumn::make('supplier')->label('仕入先')->placeholder('—'),
            TextColumn::make('lead_days')->label('入るまで')->suffix(' 日')->alignEnd(),
            IconColumn::make('active')->label('使う')->boolean(),
        ])->defaultSort('code')->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListMaterials::route('/'), 'create' => Pages\CreateMaterial::route('/create'), 'edit' => Pages\EditMaterial::route('/{record}/edit')];
    }
}
