<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\MlmService;
use App\Services\TestPointsService;
use App\Services\WalletService;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['referral_code'])) {
            do {
                $code = 'TRB' . random_int(10000, 99999);
            } while (User::where('referral_code', $code)->exists());

            $data['referral_code'] = $code;
        }

        if (! empty($data['mlm_parent_id'])) {
            $parent = User::find($data['mlm_parent_id']);
            if ($parent) {
                $data['referred_by'] ??= $parent->referral_code;
                if (empty($data['mlm_level']) && $parent->mlm_level !== null) {
                    $resolved = app(MlmService::class)->resolveRegistrationHierarchy($parent);
                    $data['mlm_level'] = $resolved['mlm_level'];
                }
            }
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $user = $this->record;
        $user->gamer()->firstOrCreate(['kyc_status' => 'pending']);
        app(WalletService::class)->getOrCreate($user);
        app(MlmService::class)->assignSignupBonus($user);
        app(TestPointsService::class)->grant($user);
    }
}
