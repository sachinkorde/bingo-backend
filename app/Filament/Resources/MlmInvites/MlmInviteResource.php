<?php

namespace App\Filament\Resources\MlmInvites;

use App\Filament\Resources\MlmInvites\Pages\ListMlmInvites;
use App\Models\MlmInvite;
use App\Support\AdminAccess;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Level 1 invite links, so the admin can copy one again or cancel it. */
class MlmInviteResource extends Resource
{
    protected static ?string $model = MlmInvite::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|\UnitEnum|null $navigationGroup = 'MLM Network';

    protected static ?string $navigationLabel = 'Level 1 Invites';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        return AdminAccess::canView('mlm_network');
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }

    // Only an unused invite can be cancelled.
    public static function canDelete($record): bool
    {
        return $record->used_at === null && AdminAccess::canView('mlm_network');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('mobile')->searchable(),
                TextColumn::make('state')->sortable(),
                TextColumn::make('district')->searchable(),
                TextColumn::make('status')
                    ->state(fn (MlmInvite $r) => $r->used_at ? 'Joined' : 'Pending')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Joined' ? 'success' : 'warning'),
                TextColumn::make('link')
                    ->label('Invite link')
                    ->state(fn (MlmInvite $r) => $r->used_at ? '—' : $r->link())
                    ->copyable(fn (MlmInvite $r) => $r->used_at === null),
                TextColumn::make('created_at')->label('Created')->dateTime()->sortable(),
                TextColumn::make('used_at')->label('Joined')->dateTime()->placeholder('—'),
            ])
            ->recordActions([
                DeleteAction::make()->label('Cancel invite'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListMlmInvites::route('/')];
    }
}
