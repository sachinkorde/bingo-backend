<?php

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('mlm_level')
                    ->label('MLM Tier')
                    ->formatStateUsing(fn ($state) => $state ? "Level {$state}" : 'Standalone')
                    ->badge()
                    ->color(fn ($state) => match ((int) $state) {
                        1 => 'info',
                        2 => 'primary',
                        3 => 'warning',
                        4 => 'success',
                        5 => 'gray',
                        default => 'gray',
                    })
                    ->sortable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('mobile')
                    ->searchable(),
                TextColumn::make('mlmParent.mobile')
                    ->label('Upline')
                    ->description(fn ($record) => $record->mlmParent ? ('L' . $record->mlmParent->mlm_level . ' · ' . ($record->mlmParent->name ?: 'Partner')) : null)
                    ->placeholder('Admin / Direct'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => $state === 'active' ? 'success' : 'danger')
                    ->searchable(),
                TextColumn::make('balance')
                    ->label('Main Balance')
                    ->state(fn ($record) => $record->wallet?->balance ?? '0.00')
                    ->money('INR')
                    ->color(fn ($record) => bccomp((string) ($record->wallet?->balance ?? '0'), '0', 2) >= 0 ? 'success' : 'danger'),
                TextColumn::make('bonus')
                    ->label('Bonus Pts')
                    ->state(fn ($record) => $record->wallet?->bonus ?? '0.00')
                    ->money('INR'),
                TextColumn::make('mlm_net')
                    ->label('MLM Net')
                    ->state(fn ($record) => $record->totalMlmNet())
                    ->money('INR')
                    ->color(fn ($record) => bccomp($record->totalMlmNet(), '0', 2) >= 0 ? 'success' : 'danger'),
                TextColumn::make('win_rate')
                    ->label('Win %')
                    ->state(fn ($record) => $record->winRate() . '%')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('net_profit')
                    ->label('Net (player)')
                    ->state(fn ($record) => $record->netProfit())
                    ->money('INR')
                    ->color(fn ($record) => bccomp((string) $record->netProfit(), '0', 2) >= 0 ? 'success' : 'danger'),
                TextColumn::make('risk')
                    ->label('Risk')
                    ->state(fn ($record) => $record->suspicionReason() ?? 'OK')
                    ->badge()
                    ->color(fn ($record) => $record->isSuspicious() ? 'danger' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('district')
                    ->description(fn ($record) => $record->state)
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('referral_code')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('referred_by')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('mlm_level')
                    ->label('MLM Level')
                    ->options([
                        '1' => 'Level 1 (10%)',
                        '2' => 'Level 2 (15%)',
                        '3' => 'Level 3 (20%)',
                        '4' => 'Level 4 (5%)',
                        '5' => 'Level 5 (0%)',
                    ]),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
