<?php

namespace App\Filament\Resources\MlmCommissions;

use App\Filament\Resources\MlmCommissions\Pages\ListMlmCommissions;
use App\Models\MlmCommission;
use App\Support\AdminAccess;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MlmCommissionResource extends Resource
{
    protected static ?string $model = MlmCommission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|\UnitEnum|null $navigationGroup = 'MLM Network';

    protected static ?string $navigationLabel = 'MLM Commissions Ledger';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return AdminAccess::canView('mlm_network');
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }
    public static function canDelete($record): bool { return false; }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('round.slot_no')
                    ->label('Round')
                    ->formatStateUsing(fn ($state) => $state ? "#{$state}" : '—')
                    ->sortable(),

                TextColumn::make('player.mobile')
                    ->label('Player')
                    ->description(fn (MlmCommission $r) => $r->player?->name ?: 'Player')
                    ->searchable(),

                TextColumn::make('player_level')
                    ->label('Actor Tier')
                    ->formatStateUsing(fn ($state) => $state ? "Level {$state}" : 'Standalone')
                    ->badge()
                    ->color(fn ($state) => match ((int) $state) {
                        1 => 'info',
                        2 => 'primary',
                        3 => 'warning',
                        4 => 'success',
                        default => 'gray',
                    }),

                TextColumn::make('beneficiary_level')
                    ->label('Beneficiary')
                    ->formatStateUsing(function ($state, MlmCommission $r) {
                        if ((int) $state === 0) {
                            return 'Admin (House)';
                        }

                        $mobile = $r->beneficiary?->mobile ?? 'User';

                        return "L{$state} · {$mobile}";
                    })
                    ->badge()
                    ->color(fn ($state) => (int) $state === 0 ? 'primary' : 'info'),

                TextColumn::make('direction')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state) => $state === 'loss_credit' ? 'Loss Credit (+)' : 'Win Debit (-)')
                    ->badge()
                    ->color(fn (string $state) => $state === 'loss_credit' ? 'success' : 'danger'),

                TextColumn::make('base_amount')
                    ->label('Net Base')
                    ->money('INR')
                    ->sortable(),

                TextColumn::make('percentage')
                    ->label('%')
                    ->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.') . '%'),

                TextColumn::make('amount')
                    ->label('Share')
                    ->money('INR')
                    ->sortable()
                    ->color(fn (MlmCommission $r) => bccomp((string) $r->amount, '0', 2) >= 0 ? 'success' : 'danger'),

                TextColumn::make('created_at')
                    ->label('Settled At')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('direction')
                    ->options([
                        'loss_credit' => 'Loss Credit (+)',
                        'win_debit'   => 'Win Debit (-)',
                    ]),
                SelectFilter::make('beneficiary_level')
                    ->label('Beneficiary Tier')
                    ->options([
                        '0' => 'Admin (House)',
                        '1' => 'Level 1 (10%)',
                        '2' => 'Level 2 (15%)',
                        '3' => 'Level 3 (20%)',
                        '4' => 'Level 4 (5%)',
                    ]),
                SelectFilter::make('player_level')
                    ->label('Player Tier')
                    ->options([
                        '1' => 'Level 1',
                        '2' => 'Level 2',
                        '3' => 'Level 3',
                        '4' => 'Level 4',
                        '5' => 'Level 5',
                    ]),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMlmCommissions::route('/'),
        ];
    }
}
