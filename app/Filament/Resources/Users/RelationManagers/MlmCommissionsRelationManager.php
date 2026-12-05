<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Models\MlmCommission;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MlmCommissionsRelationManager extends RelationManager
{
    protected static string $relationship = 'mlmCommissions';

    protected static ?string $title = 'MLM Commissions / Deductions';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->recordTitleAttribute('direction')
            ->columns([
                TextColumn::make('round.slot_no')
                    ->label('Round')
                    ->formatStateUsing(fn ($state) => $state ? "#{$state}" : '—'),
                TextColumn::make('player.mobile')
                    ->label('Downline Player')
                    ->description(fn (MlmCommission $r) => 'Level ' . ($r->player_level ?? '?')),
                TextColumn::make('direction')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state) => $state === 'loss_credit' ? 'Loss Credit (+)' : 'Win Debit (-)')
                    ->badge()
                    ->color(fn (string $state) => $state === 'loss_credit' ? 'success' : 'danger'),
                TextColumn::make('base_amount')
                    ->label('Base')
                    ->money('INR'),
                TextColumn::make('percentage')
                    ->label('%')
                    ->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.') . '%'),
                TextColumn::make('amount')
                    ->label('Amount')
                    ->money('INR')
                    ->color(fn (MlmCommission $r) => bccomp((string) $r->amount, '0', 2) >= 0 ? 'success' : 'danger'),
                TextColumn::make('created_at')
                    ->label('At')
                    ->dateTime()
                    ->sortable(),
            ])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
