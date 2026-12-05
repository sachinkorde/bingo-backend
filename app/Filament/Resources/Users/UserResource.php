<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\RelationManagers\BetsRelationManager;
use App\Filament\Resources\Users\RelationManagers\DepositsRelationManager;
use App\Filament\Resources\Users\RelationManagers\MlmCommissionsRelationManager;
use App\Filament\Resources\Users\RelationManagers\MlmDownlineRelationManager;
use App\Filament\Resources\Users\RelationManagers\ReferralsRelationManager;
use App\Filament\Resources\Users\RelationManagers\WalletTransactionsRelationManager;
use App\Filament\Resources\Users\RelationManagers\WithdrawalsRelationManager;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = 'Players';

    protected static ?string $navigationLabel = 'Players';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        return \App\Support\AdminAccess::canView('users');
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            MlmDownlineRelationManager::class,
            MlmCommissionsRelationManager::class,
            BetsRelationManager::class,
            DepositsRelationManager::class,
            WithdrawalsRelationManager::class,
            WalletTransactionsRelationManager::class,
            ReferralsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
