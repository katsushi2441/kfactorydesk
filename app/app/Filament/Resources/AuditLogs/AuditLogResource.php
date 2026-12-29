<?php

namespace App\Filament\Resources\AuditLogs;

use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** 記録（受注・計画の組み直し・工程の実績・棚・出荷・社員とアカウントの変更・ログイン）。管理者だけが見る。消せない */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = '記録';

    protected static ?string $pluralModelLabel = '記録';

    protected static ?string $navigationLabel = '記録';

    protected static string|\UnitEnum|null $navigationGroup = '管理';

    protected static ?string $slug = 'audit-logs';

    public const ACTIONS = ['order' => '受注', 'plan' => '計画', 'step' => '工程の実績', 'move' => '棚', 'ship' => '出荷', 'material' => '材料', 'warehouse' => '倉庫管理',
        'employee' => '社員', 'account' => 'アカウント', 'login' => 'ログイン'];

    public static function canAccess(): bool { return (bool) auth()->user()?->isAdmin(); }

    public static function canCreate(): bool { return false; }

    public static function canEdit(Model $record): bool { return false; }

    public static function canDelete(Model $record): bool { return false; }

    public static function form(Schema $schema): Schema { return $schema; }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('at')->label('時刻')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('action')->label('何を')->badge()->formatStateUsing(fn ($state) => self::ACTIONS[$state] ?? $state),
                TextColumn::make('summary')->label('中身')->wrap()->searchable(),
                TextColumn::make('user_name')->label('だれが')->description(fn (AuditLog $l) => $l->actor === 'ai' ? 'AI' : null)->placeholder('—'),
                TextColumn::make('ip')->label('接続元')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([SelectFilter::make('action')->label('何を')->options(self::ACTIONS)])
            ->defaultSort('at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
