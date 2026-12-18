<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Bet;
use App\Models\HouseWallet;
use App\Models\MlmCommission;
use App\Models\Round;
use App\Models\Setting;
use App\Models\User;
use App\Services\OtpService;
use App\Services\RoundService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MlmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-18 10:00:00');

        HouseWallet::firstOrCreate(['type' => 'j_pool'],       ['balance' => '0.00']);
        HouseWallet::firstOrCreate(['type' => 'admin_profit'], ['balance' => '0.00']);

        Setting::put('mlm_enabled',                  '1');
        Setting::put('mlm_level_1_pct',              '10');
        Setting::put('mlm_level_2_pct',              '15');
        Setting::put('mlm_level_3_pct',              '20');
        Setting::put('mlm_level_4_pct',              '5');
        Setting::put('mlm_player_bonus_points',      '100');
        Setting::put('mlm_commission_on_bonus_bets', '0');

        Setting::put('j_enabled',            '1');
        Setting::put('j_test_mode',          '0');
        Setting::put('j_force_next_round',   '0');
        Setting::put('j_pool_pct',           '10');
        Setting::put('j_delay_min_rounds',   '0');
        Setting::put('j_delay_max_rounds',   '0');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createLevel1(string $mobile = '9800000001', float $balance = 0): User
    {
        $user = User::create([
            'name'          => 'Level 1 Partner',
            'mobile'        => $mobile,
            'email'         => $mobile . '@example.com',
            'password'      => 'Bingo@123',
            'role'          => 'user',
            'status'        => 'active',
            'referral_code' => 'L1_' . substr($mobile, -4),
            'mlm_level'     => 1,
            'mlm_parent_id' => null,
        ]);

        $user->gamer()->create(['kyc_status' => 'verified']);
        $wallets = app(WalletService::class);
        $wallets->getOrCreate($user);
        if ($balance > 0) {
            $wallets->credit($user, $balance, 'deposit', 'seed');
        }

        return $user;
    }

    private function registerViaReferral(string $mobile, ?string $referralCode = null): array
    {
        $otp = app(OtpService::class)->generate($mobile, 'register');
        $payload = [
            'name'             => 'User ' . substr($mobile, -4),
            'mobile'           => $mobile,
            'email'            => $mobile . '@example.com',
            'password'         => 'Bingo@123',
            'confirm_password' => 'Bingo@123',
            'otp'              => $otp,
        ];
        if ($referralCode !== null) {
            $payload['referral'] = $referralCode;
        }

        $res = $this->postJson('/api/register', $payload)->assertOk();
        $user = User::where('mobile', $mobile)->firstOrFail();

        return [$res->json('data.token'), $user];
    }

    /** Build a full L1 → L2 → L3 → L4 → L5 tree. */
    private function buildTree(): array
    {
        $l1 = $this->createLevel1('9800000001');
        [$t2, $l2] = $this->registerViaReferral('9800000002', $l1->referral_code);
        [$t3, $l3] = $this->registerViaReferral('9800000003', $l2->referral_code);
        [$t4, $l4] = $this->registerViaReferral('9800000004', $l3->referral_code);
        [$t5, $l5] = $this->registerViaReferral('9800000005', $l4->referral_code);

        return [
            1 => $l1,
            2 => $l2,
            3 => $l3,
            4 => $l4,
            5 => $l5,
            'tokens' => [2 => $t2, 3 => $t3, 4 => $t4, 5 => $t5],
        ];
    }

    public function test_5_level_hierarchy_and_non_withdrawable_bonus_points(): void
    {
        $tree = $this->buildTree();

        // Levels 1..5 are assigned correctly
        for ($lvl = 1; $lvl <= 5; $lvl++) {
            $this->assertSame($lvl, $tree[$lvl]->mlm_level);
        }

        // Levels 1, 2, 3 receive 0 referral/bonus points
        $this->assertEquals('0.00', $tree[1]->wallet->bonus);
        $this->assertEquals('0.00', $tree[2]->wallet->bonus);
        $this->assertEquals('0.00', $tree[3]->wallet->bonus);

        // Levels 4 and 5 receive 100 non-withdrawable bonus points
        $this->assertEquals('100.00', $tree[4]->wallet->bonus);
        $this->assertEquals('100.00', $tree[5]->wallet->bonus);

        // Level 5 referring another user is NOT blocked and resolves cleanly to Level 5 under L5
        [, $l5Child] = $this->registerViaReferral('9800000006', $tree[5]->referral_code);
        $this->assertSame(5, $l5Child->mlm_level);
        $this->assertSame($tree[5]->id, $l5Child->mlm_parent_id);
        $this->assertEquals('100.00', $l5Child->wallet->bonus);

        // First deposit for an MLM user must NOT trigger legacy flat referral_bonus
        $this->withToken($tree['tokens'][5])->postJson('/api/add-amount', ['amount' => 500])->assertOk();
        $this->assertEquals('0.00', $tree[4]->wallet()->first()->balance);
    }

    public function test_level_5_player_can_bet_with_non_withdrawable_bonus_points(): void
    {
        $tree = $this->buildTree();
        $l5 = $tree[5];
        $l5Token = $tree['tokens'][5];

        // Bonus cannot be transferred or withdrawn
        $this->withToken($l5Token)->postJson('/api/transfer', [
            'recipient' => $tree[4]->mobile,
            'amount'    => 50,
        ])->assertStatus(422);

        // Player has 0 cash balance, 100 bonus points — place a ₹100 bet
        $session = $this->withToken($l5Token)->getJson('/api/round/current')->json('data');
        $bidRes = $this->withToken($l5Token)->postJson('/api/place-bid', [
            'slot_no' => $session['slot_no'],
            'bids'    => json_encode([['3' => 100]]),
        ])->assertOk();

        $this->assertEquals('0.00', $bidRes->json('data.balance'));
        $this->assertEquals('0.00', $bidRes->json('data.bonus'));

        $bet = Bet::where('user_id', $l5->id)->firstOrFail();
        $this->assertEquals('100.00', $bet->amount);
        $this->assertEquals('100.00', $bet->bonus_used);

        // When bonus bet loses (no other cash bets), anti-farming safeguard ensures 0 fake cash created
        $round = Round::findOrFail($session['slot_id']);
        app(RoundService::class)->settle($round);
        $this->assertEquals('0.00', $tree[4]->wallet()->first()->balance);
        $this->assertEquals('0.00', HouseWallet::adminProfit()->balance);
    }

    public function test_loss_distribution_matrix_across_all_5_levels(): void
    {
        $tree = $this->buildTree();
        $wallets = app(WalletService::class);
        $rounds  = app(RoundService::class);

        // Expected credits on ₹100 loss per level (from Reference Sheet 3):
        // [actorLevel => [beneficiaryLevel => expectedCredit, 'adminTotal' => expectedAdminShareBeforeJPool]]
        $matrix = [
            5 => [4 => '5.00',  3 => '20.00', 2 => '15.00', 1 => '10.00', 'adminTotal' => '50.00'],
            4 => [              3 => '20.00', 2 => '15.00', 1 => '10.00', 'adminTotal' => '55.00'],
            3 => [                            2 => '15.00', 1 => '10.00', 'adminTotal' => '75.00'],
            2 => [                                          1 => '10.00', 'adminTotal' => '90.00'],
            1 => [                                                        'adminTotal' => '100.00'],
        ];

        $slotCounter = 0;
        foreach ($matrix as $actorLevel => $expected) {
            // Reset all wallet balances to 0 and fund only the actor with ₹100 cash
            foreach ([1, 2, 3, 4, 5] as $lvl) {
                $tree[$lvl]->wallet()->update(['balance' => '0.00', 'bonus' => '0.00']);
            }
            $jBefore = (float) HouseWallet::jPool()->balance;
            $aBefore = (float) HouseWallet::adminProfit()->balance;

            $actor = $tree[$actorLevel];
            $wallets->credit($actor, 100, 'deposit', 'test-cash');

            Carbon::setTestNow(Carbon::parse('2026-06-18 10:00:00')->addMinutes($slotCounter));
            $session = $rounds->currentSession();

            // Lowest bet wins (0 with ₹0 wins), so actor betting ₹100 on 1 loses ₹100 cleanly.
            $this->app['auth']->forgetGuards();
            $token = $actor->createToken('test')->plainTextToken;
            $this->withToken($token)->postJson('/api/place-bid', [
                'slot_no' => $session->slot_no,
                'bids'    => json_encode([['1' => 100]]),
            ])->assertOk();

            $rounds->settle($session);
            $session->refresh();

            $this->assertNotEquals(1, $session->winning_number);
            $this->assertEquals('0.00', $actor->wallet()->first()->balance);

            // Check every upline got exact Sheet 3 credit
            foreach ([1, 2, 3, 4] as $uplineLevel) {
                if ($uplineLevel >= $actorLevel) {
                    continue;
                }
                $this->assertEquals(
                    $expected[$uplineLevel],
                    $tree[$uplineLevel]->wallet()->first()->balance,
                    "Actor L{$actorLevel} loss: L{$uplineLevel} credit mismatch"
                );
            }

            // Check Admin share split 10% J-Pool / 90% Admin Profit
            $adminTotal = (float) $expected['adminTotal'];
            $expectedJ  = round($adminTotal * 0.10, 2);
            $expectedA  = round($adminTotal - $expectedJ, 2);

            $this->assertEquals($expectedJ, round((float) HouseWallet::jPool()->balance - $jBefore, 2));
            $this->assertEquals($expectedA, round((float) HouseWallet::adminProfit()->balance - $aBefore, 2));

            $slotCounter++;
        }
    }

    public function test_win_deduction_matrix_with_negative_upline_balance_option_a(): void
    {
        $tree    = $this->buildTree();
        $wallets = app(WalletService::class);
        $rounds  = app(RoundService::class);

        // Give L1 ₹100, L2 ₹100, L3 ₹200, L4 ₹0 (so L4 goes negative!), Admin Profit ₹1000
        $wallets->credit($tree[1], 100, 'deposit', 'seed');
        $wallets->credit($tree[2], 100, 'deposit', 'seed');
        $wallets->credit($tree[3], 200, 'deposit', 'seed');
        // Clear L5 bonus so it bets pure cash ₹100
        $tree[5]->wallet()->update(['balance' => '0.00', 'bonus' => '0.00']);
        $wallets->credit($tree[5], 100, 'deposit', 'seed');
        HouseWallet::adminProfit()->update(['balance' => '1000.00']);

        $session = $rounds->currentSession();

        // L5 bets ₹100 across 0..9? No: if L5 bets ₹100 on 5 and a standalone user bets ₹200 on 0..4,6..9 -> wait:
        // Easier: L5 bets ₹100 on 0 AND standalone user bets ₹500 on 1..9 so 0 is lowest and wins!
        $standalone = User::create([
            'mobile' => '9800000099',
            'password' => 'Bingo@123',
            'role' => 'user',
            'status' => 'active',
            'referral_code' => 'STD99',
        ]);
        $wallets->credit($standalone, 5000, 'deposit', 'seed');

        $t5 = $tree[5]->createToken('test')->plainTextToken;
        $tS = $standalone->createToken('test')->plainTextToken;

        $this->app['auth']->forgetGuards();
        $this->withToken($t5)->postJson('/api/place-bid', [
            'slot_no' => $session->slot_no,
            'bids'    => json_encode([['0' => 100]]),
        ])->assertOk();

        $otherBids = [];
        for ($i = 1; $i <= 9; $i++) {
            $otherBids[(string) $i] = 500;
        }
        $this->app['auth']->forgetGuards();
        $this->withToken($tS)->postJson('/api/place-bid', [
            'slot_no' => $session->slot_no,
            'bids'    => json_encode([$otherBids]),
        ])->assertOk();

        $rounds->settle($session);
        $session->refresh();

        $this->assertSame(0, $session->winning_number);
        // L5 bet ₹100 on 0 -> Payout = ₹900 -> Net Win = ₹800!
        $this->assertEquals('900.00', $tree[5]->wallet()->first()->balance);

        // Deductions on ₹800 Net Win:
        // L4 (5%):  -₹40  (was 0   -> -40.00)
        // L3 (20%): -₹160 (was 200 ->  40.00)
        // L2 (15%): -₹120 (was 100 -> -20.00)
        // L1 (10%): -₹80  (was 100 ->  20.00)
        $this->assertEquals('-40.00', $tree[4]->wallet()->first()->balance);
        $this->assertEquals('40.00',  $tree[3]->wallet()->first()->balance);
        $this->assertEquals('-20.00', $tree[2]->wallet()->first()->balance);
        $this->assertEquals('20.00',  $tree[1]->wallet()->first()->balance);

        // Negative balance account cannot transfer (bonus is non-withdrawable) or bet once bonus is 0
        $this->app['auth']->forgetGuards();
        $t4 = $tree[4]->createToken('test')->plainTextToken;
        $this->withToken($t4)->postJson('/api/transfer', [
            'recipient' => $tree[5]->mobile,
            'amount'    => 10,
        ])->assertStatus(422);

        $tree[4]->wallet()->update(['bonus' => '0.00']);
        $this->withToken($t4)->postJson('/api/place-bid', [
            'slot_no' => $session->slot_no,
            'bids'    => json_encode([['1' => 10]]),
        ])->assertStatus(422);

        // Verify MLM Commissions ledger records exist
        $this->assertDatabaseHas('mlm_commissions', [
            'round_id'          => $session->id,
            'player_id'         => $tree[5]->id,
            'beneficiary_level' => 4,
            'direction'         => 'win_debit',
            'amount'            => '-40.00',
        ]);
    }

    public function test_j_win_is_funded_by_j_pool_without_deducting_uplines(): void
    {
        $tree    = $this->buildTree();
        $wallets = app(WalletService::class);
        $rounds  = app(RoundService::class);

        HouseWallet::jPool()->update(['balance' => '10000.00']);
        $wallets->credit($tree[4], 500, 'deposit', 'seed');
        $wallets->credit($tree[5], 2100, 'deposit', 'seed');

        $session = $rounds->currentSession();
        $t5 = $tree[5]->createToken('test')->plainTextToken;

        Setting::put('j_force_next_round', '1');
        $this->withToken($t5)->postJson('/api/place-bid', [
            'slot_no' => $session->slot_no,
            'bids'    => json_encode([['10' => 100, '1' => 2000]]),
        ])->assertOk();

        $rounds->settle($session);
        $session->refresh();

        $this->assertTrue($session->winning_is_j);
        // L4 balance must remain untouched at ₹500.00
        $this->assertEquals('500.00', $tree[4]->wallet()->first()->balance);
        $this->assertSame(0, MlmCommission::where('round_id', $session->id)->count());
    }

    public function test_mlm_api_endpoints_and_filament_admin_pages(): void
    {
        $tree = $this->buildTree();
        $l4Token = $tree['tokens'][4];

        $summary = $this->withToken($l4Token)->getJson('/api/referrals/summary')->assertOk();
        $this->assertSame(4, $summary->json('data.mlm_level'));
        $this->assertSame(5, $summary->json('data.mlm_rate_pct'));
        $this->assertSame(1, $summary->json('data.downline_count'));

        $this->withToken($l4Token)->getJson('/api/mlm/commissions')
            ->assertOk()
            ->assertJsonPath('data.mlm_level', 4);

        $super = Admin::create([
            'name'     => 'Super',
            'email'    => 'super-mlm@x.com',
            'password' => 'secret123',
            'role'     => 'superadmin',
            'status'   => 'active',
        ]);

        $this->actingAs($super, 'admin');
        $this->get('/admin/mlm-tree')->assertOk();

        // The per-round split (Admin and every level, with %) renders without errors.
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        \Livewire\Livewire::test(\App\Filament\Pages\MlmTree::class)
            ->call('focusTier', 0)
            ->assertOk();
        $this->get('/admin/mlm-commissions')->assertOk();
        $this->get('/admin/users')->assertOk();
    }
}
