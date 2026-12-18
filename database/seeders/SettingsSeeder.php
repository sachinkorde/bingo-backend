<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        // firstOrCreate, NOT updateOrCreate: this seeder runs on every deploy,
        // and must never clobber a value the admin has changed in the dashboard.
        Setting::firstOrCreate(
            ['key' => 'referral_bonus'],
            [
                'value' => (string) config('game.referral_bonus', 50),
                'label' => 'Referral bonus (₹ paid to the inviter on their invitee\'s first deposit)',
            ]
        );

        Setting::firstOrCreate(
            ['key' => 'otp_digits'],
            [
                'value' => (string) config('game.otp_digits', 6),
                'label' => 'OTP length in digits (4 or 6)',
            ]
        );

        // ── MLM Hierarchy & Commission Settings ───────────────────────────────
        $mlmSettings = [
            'mlm_enabled'                   => ['1',   'Enable MLM commission & deduction settlement (1=on, 0=off)'],
            'mlm_level_1_pct'               => ['10',  'MLM Level 1 commission/deduction % (default 10%)'],
            'mlm_level_2_pct'               => ['15',  'MLM Level 2 commission/deduction % (default 15%)'],
            'mlm_level_3_pct'               => ['20',  'MLM Level 3 commission/deduction % (default 20%)'],
            'mlm_level_4_pct'               => ['5',   'MLM Level 4 commission/deduction % (default 5%)'],
            'mlm_player_bonus_points'       => ['100', 'Non-withdrawable bonus points granted to Level 4 & 5 signups'],
            'mlm_commission_on_bonus_bets'  => ['0',   'Pay upline cash MLM commissions when bonus points are lost (1=yes, 0=no)'],
            'test_points_enabled'           => ['0',   'TESTING: give every player free bonus points (1=on, 0=off takes unused points back)'],
            'test_points_amount'            => ['100000', 'TESTING: bonus points each player gets while test points are on'],
        ];

        foreach ($mlmSettings as $key => [$value, $label]) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['value' => $value, 'label' => $label]
            );
        }
    }
}
