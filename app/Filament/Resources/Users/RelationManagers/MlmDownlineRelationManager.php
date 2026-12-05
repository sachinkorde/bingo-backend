<?php

namespace App\Filament\Resources\Users\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MlmDownlineRelationManager extends RelationManager
{
    protected static string $relationship = 'mlmChildren';

    protected static ?string $title = 'MLM Direct Downline';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('mobile')
            ->columns([
                TextColumn::make('mlm_level')
                    ->label('Level')
                    ->formatStateUsing(fn ($state) => $state ? "Level {$state}" : 'Standalone')
                    ->badge()
                    ->color(fn ($state) => match ((int) $state) {
                        1 => 'info',
                        2 => 'primary',
                        3 => 'warning',
                        4 => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('name')
                    ->default('Player')
                    ->searchable(),
                TextColumn::make('mobile')
                    ->searchable(),
                TextColumn::make('referral_code')
                    ->label('Ref Code')
                    ->copyable(),
                TextColumn::make('wallet.balance')
                    ->label('Main Balance')
                    ->money('INR')
                    ->color(fn ($record) => bccomp((string) ($record->wallet?->balance ?? '0'), '0', 2) >= 0 ? 'success' : 'danger'),
                TextColumn::make('wallet.bonus')
                    ->label('Bonus')
                    ->money('INR'),
                TextColumn::make('mlm_net')
                    ->label('MLM Net')
                    ->state(fn ($record) => $record->totalMlmNet())
                    ->money('INR'),
                TextColumn::make('created_at')
                    ->label('Joined')
                    ->dateTime()
                    ->sortable(),
            ])
            ->headerActions([])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
