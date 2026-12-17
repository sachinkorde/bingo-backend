<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name'),
                TextInput::make('mobile')
                    ->required()
                    ->unique(ignoreRecord: true),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->unique(ignoreRecord: true),
                DateTimePicker::make('email_verified_at'),
                TextInput::make('password')
                    ->password()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn ($state): bool => filled($state)),
                Select::make('role')
                    ->options(['user' => 'User', 'admin' => 'Admin'])
                    ->required()
                    ->default('user'),
                Select::make('status')
                    ->options(['active' => 'Active', 'disabled' => 'Disabled'])
                    ->required()
                    ->default('active'),
                Select::make('mlm_level')
                    ->label('MLM Level')
                    ->options([
                        1 => 'Level 1 (10% · Partner)',
                        2 => 'Level 2 (15% · Sub-Partner)',
                        3 => 'Level 3 (20% · Distributor)',
                        4 => 'Level 4 (5% · Player)',
                        5 => 'Level 5 (0% · Player)',
                    ])
                    ->nullable()
                    ->placeholder('Standalone (No MLM Tier)'),
                Select::make('mlm_parent_id')
                    ->label('MLM Upline (Parent)')
                    ->relationship('mlmParent', 'mobile')
                    ->getOptionLabelFromRecordUsing(fn ($record) => trim(($record->name ?: 'Player') . ' · ' . $record->mobile . ($record->mlm_level ? " (L{$record->mlm_level})" : '')))
                    ->searchable(['name', 'mobile', 'referral_code'])
                    ->preload()
                    ->nullable(),
                TextInput::make('state'),
                TextInput::make('district'),
                TextInput::make('referral_code')
                    ->helperText('Leave blank on create to auto-generate.'),
                TextInput::make('referred_by')
                    ->label('Referred By (Code)'),
            ]);
    }
}
