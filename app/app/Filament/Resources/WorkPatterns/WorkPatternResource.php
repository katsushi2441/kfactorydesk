<?php

namespace App\Filament\Resources\WorkPatterns;

use App\Filament\Resources\WorkPatterns\Pages;
use App\Models\WorkPattern;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 稼働の型（交替勤務）。機械のマスタで、機械ごとに選ぶ。直したら、計画ボードで組み直す */
class WorkPatternResource extends Resource
{
    protected static ?string $model = WorkPattern::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $modelLabel = '稼働の型';

    protected static ?string $pluralModelLabel = '稼働の型';

    protected static ?string $navigationLabel = '稼働の型（交替）';

    protected static string|\UnitEnum|null $navigationGroup = 'マスタ';

    protected static ?int $navigationSort = 44;

    protected static ?string $slug = 'work-patterns';

    public static function canAccess(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canCreate(): bool { return (bool) auth()->user()?->canPlan(); }

    public static function canEdit(Model $record): bool { return static::canCreate(); }

    public static function canDelete(Model $record): bool { return static::canCreate() && $record->machines()->count() === 0; }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('名前')->required()->maxLength(60)->placeholder('2交替（昼・夕）／3交替／土曜も稼働 など'),
            Repeater::make('shifts')->label('交替（シフト）')->minItems(1)->maxItems(12)->columns(12)->addActionLabel('交替を足す')->reorderable(false)->schema([
                TextInput::make('name')->label('呼び名')->maxLength(20)->placeholder('日勤・夕勤・夜勤')->columnSpan(2),
                TextInput::make('start')->label('始まり')->type('time')->required()->columnSpan(2),
                TextInput::make('end')->label('終わり')->type('time')->required()->columnSpan(2)->helperText('始まりより前の時刻なら、次の日の朝まで（夜勤）'),
                CheckboxList::make('days')->label('曜日（この交替が始まる日）')->options(WorkPattern::DAYS)->columns(7)->required()->columnSpan(6),
            ])->default([['name' => '日勤', 'start' => '08:00', 'end' => '17:00', 'days' => [1, 2, 3, 4, 5]]])
                ->helperText('交替と交替のあいだは稼働しません（工程は止まり、次の交替から続きます）。休みの日（マスタ「休みの日」）は、その日に始まる交替がありません。'),
            TextInput::make('note')->label('メモ')->maxLength(200),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('名前')->weight('bold'),
            TextColumn::make('shifts')->label('交替')->state(fn (WorkPattern $p) => $p->lines())->listWithLineBreaks(),
            TextColumn::make('machines_count')->label('使っている機械')->counts('machines')->alignEnd(),
        ])->recordActions([EditAction::make(), DeleteAction::make()])
            ->description('機械ごとの稼働の時間です。機械のマスタで「稼働の型」を選ぶと、その機械の計画は、この時間の中にだけ置かれます。選んでいない機械は、工場の決まった稼働（'.config('kfactorydesk.work_start').'〜'.config('kfactorydesk.work_end').'）です。直したら、計画ボードで「組み直す」を押してください。');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWorkPatterns::route('/'), 'create' => Pages\CreateWorkPattern::route('/create'), 'edit' => Pages\EditWorkPattern::route('/{record}/edit')];
    }
}
