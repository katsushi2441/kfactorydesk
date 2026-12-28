<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages;
use App\Models\Machine;
use App\Models\Material;
use App\Models\Order;
use App\Models\Routing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * 受注。受注番号が、工程・看板・ラベル・棚・出荷をつなぐ鍵。
 * 入れるときに工程の型を選ぶと、工程が写る（そのあと受注ごとに直せる）。計画の時刻は「計画ボード」で組み直して入れる。
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = '受注';

    protected static ?string $pluralModelLabel = '受注';

    protected static ?string $navigationLabel = '受注';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'orders';

    protected static ?string $recordTitleAttribute = 'no';

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate() && $record->status === 'open' && $record->packages()->count() === 0; }

    public static function nextNo(): string
    {
        $ym = now()->format('Ym');
        $last = Order::where('no', 'like', $ym.'%')->max('no');
        return $ym.sprintf('%04d', $last ? ((int) substr($last, 6)) + 1 : 1);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('受注')->columns(4)->schema([
                TextInput::make('no')->label('受注番号')->required()->unique(ignoreRecord: true)->maxLength(20)->regex('/^[A-Z0-9]{4,20}$/')
                    ->default(fn () => static::nextNo())->disabledOn('edit')
                    ->validationMessages(['regex' => '受注番号は半角の英大文字と数字4〜20文字です（バーコードにできる字）。']),
                Select::make('customer_id')->label('得意先')->relationship('customer', 'name')->searchable()->preload(),
                TextInput::make('item_code')->label('品番')->maxLength(20)->helperText('規格品のとき。別注は空のまま'),
                TextInput::make('item_name')->label('品名')->required()->maxLength(100),
                TextInput::make('quantity')->label('数量')->numeric()->required()->minValue(1)
                    ->disabled(fn (?Order $record) => (bool) $record?->lots()->exists())->helperText(fn (?Order $record) => $record?->lots()->exists() ? 'ロットに分けてあります。数量を変えるときは、ロットを分け直してください' : null),
                TextInput::make('unit')->label('単位')->default('枚')->maxLength(10),
                TextInput::make('boxes')->label('箱数')->numeric()->required()->default(1)->minValue(1)->maxValue(99)->disabled(fn (?Order $record) => (bool) $record?->lots()->exists())->helperText('完成したら、この数だけラベルの現物ができます'),
                Select::make('priority')->label('優先度')->options([1 => '急ぎ', 5 => '通常', 9 => '急がない'])->default(5)->required(),
                DatePicker::make('due_date')->label('納期')->required(),
                DatePicker::make('ship_date')->label('出荷予定日')->beforeOrEqual('due_date')->helperText('計画はこの日の終業に間に合わせます（空なら納期）'),
                TextInput::make('carrier')->label('運送便')->maxLength(40),
                Select::make('status')->label('状態')->options(Order::STATUSES)->disabled()->dehydrated(false)->visibleOn('edit'),
                Textarea::make('note')->label('備考')->rows(2)->columnSpanFull(),
            ]),
            Section::make('ロット（分納）')->visible(fn (?Order $record) => (bool) $record?->lots()->exists())
                ->description('ロットごとに工程が流れ、できあがったロットから箱ができて出荷できます。計画は、ロットごとの出荷予定日（空なら納期）に間に合わせます。分け直すときは、上の「ロットに分ける（分納）」から。')->schema([
                    Repeater::make('lots')->label('')->relationship()->orderColumn(false)->addable(false)->deletable(false)->columns(10)->schema([
                        TextInput::make('lot_no')->label('ロット')->disabled()->dehydrated(false)->columnSpan(1),
                        TextInput::make('quantity')->label('数量')->disabled()->dehydrated(false)->columnSpan(2),
                        TextInput::make('boxes')->label('箱数')->disabled()->dehydrated(false)->columnSpan(1),
                        DatePicker::make('due_date')->label('納期')->required()->columnSpan(2),
                        DatePicker::make('ship_date')->label('出荷予定日')->columnSpan(2),
                        Select::make('status')->label('状態')->options(Order::STATUSES)->disabled()->dehydrated(false)->columnSpan(2),
                    ]),
                ]),
            Section::make('工程')->schema([
                Select::make('routing_id')->label('工程の型から写す')->options(fn () => Routing::orderBy('name')->pluck('name', 'id'))->dehydrated(false)->visibleOn('create')
                    ->helperText('選ぶと、その型の工程が入ります（保存のあと、この受注だけ直せます）。選ばないときは、下に工程を入れてください。'),
                Repeater::make('steps')->label('')->relationship()->orderColumn(false)->columns(12)->defaultItems(0)->addActionLabel('工程を足す')->schema([
                    TextInput::make('seq')->label('順')->numeric()->required()->minValue(1)->maxValue(99)->columnSpan(1),
                    TextInput::make('name')->label('工程')->required()->maxLength(40)->columnSpan(2),
                    Select::make('resource_id')->label('機械・外注先')->options(fn () => Machine::where('active', true)->orderBy('sort')->get()->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name]))->columnSpan(3),
                    TextInput::make('setup_minutes')->label('段取り（分）')->numeric()->default(0)->minValue(0)->columnSpan(2),
                    TextInput::make('seconds_per_unit')->label('1個あたり（秒）')->numeric()->default(0)->minValue(0)->columnSpan(2),
                    Select::make('resource_options')->label('代わりに使える機械')->multiple()->options(fn () => Machine::where('active', true)->where('kind', 'machine')->orderBy('sort')->get()->mapWithKeys(fn ($r) => [$r->id => $r->code.' '.$r->name]))->columnSpan(6),
                    Select::make('side_resource_ids')->label('使う人・金型')->multiple()->options(fn () => \App\Models\SideResource::options())->columnSpan(6),
                    TextInput::make('setup_key')->label('段取りの組')->maxLength(40)->placeholder('用紙・色・抜型など')->columnSpan(3),
                    TextInput::make('setup_minutes_same')->label('同じ組が続くときの段取り（分）')->numeric()->minValue(0)->columnSpan(3),
                    DatePicker::make('pickup_date')->label('外注の引取日')->columnSpan(2),
                ])->deletable(fn () => true)
                    ->helperText('かかる時間は「段取り＋数量×1個あたり」。工程を直したら、計画ボードで「組み直す」を押してください。段取りの組は、計画のエンジンが OR-Tools のときに使います（同じ機械で同じ組が続くと、段取りが短くなる）。'),
            ]),
            Section::make('材料')->schema([
                Repeater::make('materials')->label('')->relationship()->columns(6)->defaultItems(0)->addActionLabel('材料を足す')->schema([
                    Select::make('material_id')->label('材料')->options(fn () => Material::where('active', true)->orderBy('code')->get()->mapWithKeys(fn ($m) => [$m->id => $m->label().'（'.$m->unit.'）']))->required()->columnSpan(4),
                    TextInput::make('quantity')->label('この受注で使う数')->numeric()->required()->minValue(0.01)->columnSpan(2),
                ])->helperText('工程の型から写すと、型の「1個あたり」に数量を掛けた数が入ります。最初の工程に着手すると、在庫から引かれます。'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'steps.lot', 'lots', 'packages']))
            ->columns([
                TextColumn::make('no')->label('受注番号')->weight('bold')->searchable()->sortable(),
                TextColumn::make('customer.name')->label('得意先')->placeholder('—')->searchable(),
                TextColumn::make('item_name')->label('品名')->searchable()->wrap(),
                TextColumn::make('quantity')->label('数量')->numeric()->alignEnd()->suffix(fn (Order $o) => ' '.$o->unit)->description(fn (Order $o) => $o->lots->isNotEmpty() ? $o->lots->count().' ロットに分納' : null),
                TextColumn::make('ship_date')->label('出荷予定')->date('n/j（D）')->sortable(),
                TextColumn::make('status')->label('状態')->badge()->formatStateUsing(fn ($state) => Order::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['open' => 'gray', 'making' => 'info', 'made' => 'success', 'shipped' => 'gray', 'cancelled' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('plan_end')->label('計画の終わり')->state(fn (Order $o) => in_array($o->status, ['open', 'making'], true) ? $o->planEnd()?->format('n/j H:i') : null)->placeholder('—'),
                TextColumn::make('late')->label('')->state(fn (Order $o) => $o->isLate() ? '遅れ' : null)->badge()->color('danger'),
            ])
            ->filters([SelectFilter::make('status')->label('状態')->options(Order::STATUSES)->multiple()])
            ->defaultSort('ship_date')
            ->recordActions([
                Action::make('labels')->label('看板・ラベル')->icon('heroicon-o-qr-code')->color('gray')->url(fn (Order $o) => url('/labels/order/'.$o->id))->openUrlInNewTab(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListOrders::route('/'), 'create' => Pages\CreateOrder::route('/create'), 'edit' => Pages\EditOrder::route('/{record}/edit')];
    }
}
