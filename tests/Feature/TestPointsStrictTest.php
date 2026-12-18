<?php

namespace Tests\Feature;

use App\Models\HouseWallet;
use App\Models\MlmCommission;
use App\Models\Round;
use App\Models\Setting;
use App\Models\User;
use App\Services\RoundService;
use App\Services\TestPointsService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Test points must never become real cash: not by winning, not through MLM. */
class TestPointsStrictTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-18 10:00:00');

        HouseWallet::firstOrCreate(['type' => 'j_pool'], ['balance' => '0.00']);
        HouseWallet::firstOrCreate(['type' => 'admin_profit'], ['balance' => '0.00']);

        foreach ([
            'mlm_enabled' => '1', 'mlm_level_1_pct' => '10', 'mlm_level_2_pct' => '15',
            'mlm_level_3_pct' => '20', 'mlm_level_4_pct' => '5', 'mlm_commission_on_bonus_bets' => '1',
            'j_enabled' => '0', 'test_points_enabled' => '1', 'test_points_amount' => '1000',
        ] as $key => $value) {
            Setting::put($key, $value);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $mobile, int $level, ?User $parent = null): User
    {
        $user = User::factory()->create([
            'mobile' => $mobile, 'referral_code' => 'TRB' . substr($mobile, -5),
            'mlm_level' => $level, 'mlm_parent_id' => $parent?->id,
        ]);
        app(WalletService::class)->getOrCreate($user);

        return $user;
    }

    private function wallet(User $user): array
    {
        $w = $user->wallet()->first();

        return [(string) $w->balance, (string) $w->bonus, (string) $w->test_points];
    }

    /** Bet $each on every number 0-9, so exactly one of them wins (pays 9x). */
    private function playRound(User $player, string $each): void
    {
        $token = $player->createToken('t')->plainTextToken;
        $session = $this->withToken($token)->getJson('/api/round/current')->json('data');
        $this->withToken($token)->postJson('/api/place-bid', [
            'slot_no' => $session['slot_no'],
            'bids' => json_encode([array_fill_keys(array_map('strval', range(0, 9)), (int) $each)]),
        ])->assertOk();

        app(RoundService::class)->settle(Round::findOrFail($session['slot_id']));
    }

    public function test_win_and_commission_on_test_points_stay_in_test_points(): void
    {
        $l1 = $this->user('9866666661', 1);
        $l2 = $this->user('9866666662', 2, $l1);
        $player = $this->user('9866666663', 3, $l2);
        app(TestPointsService::class)->sync(); // everyone holds 1000 test points

        $this->playRound($player, '10'); // stakes 100, wins 90: net loss 10

        // Winnings came back as test points, not cash.
        $this->assertSame(['0.00', '990.00', '990.00'], $this->wallet($player));

        // Upline commission on the 10 lost: 15% and 10%, paid only as test points.
        $this->assertSame(['0.00', '1001.50', '1001.50'], $this->wallet($l2));
        $this->assertSame(['0.00', '1001.00', '1001.00'], $this->wallet($l1));
        $this->assertSame(3, MlmCommission::where('wallet_bucket', 'test')->count());
        $this->assertSame(0, MlmCommission::where('wallet_bucket', 'cash')->count());
        $this->assertSame('0.00', $l2->fresh()->totalMlmNet());

        // No real money reached the house.
        $this->assertEquals('0.00', HouseWallet::adminProfit()->balance);
        $this->assertEquals('0.00', HouseWallet::where('type', 'j_pool')->first()->balance);

        // Turning test points off takes all of it back.
        Setting::put('test_points_enabled', '0');
        app(TestPointsService::class)->sync();
        $this->assertSame(['0.00', '0.00', '0.00'], $this->wallet($l2));
        $this->assertSame(['0.00', '0.00', '0.00'], $this->wallet($player));
    }

    public function test_cash_part_of_a_mixed_bet_still_pays_cash(): void
    {
        $l2 = $this->user('9866666664', 2);
        $player = $this->user('9866666665', 3, $l2);
        Setting::put('test_points_amount', '50');
        app(TestPointsService::class)->sync();
        $player->wallet()->update(['balance' => '50.00']); // 50 cash + 50 test points

        $this->playRound($player, '10'); // cash pays for the first 50, test points for the rest

        // The winning bet's payout (90) follows its own funding: cash or test points.
        [$cash, $bonus] = $this->wallet($player);
        $this->assertSame('90.00', bcadd($cash, $bonus, 2));

        // Each part settles in its own wallet: one side lost 50 (+7.50 to L2), the
        // other won 40 net (-6.00), depending on which number won.
        $cashCommission = (string) MlmCommission::where('wallet_bucket', 'cash')->where('beneficiary_level', 2)->sum('amount');
        $testCommission = (string) MlmCommission::where('wallet_bucket', 'test')->where('beneficiary_level', 2)->sum('amount');
        [$l2Cash, $l2Bonus] = $this->wallet($l2);
        $this->assertEquals((float) $cashCommission, (float) $l2Cash);
        $this->assertEquals((float) $testCommission + 50, (float) $l2Bonus);
        $this->assertEqualsWithDelta(1.5, (float) $cashCommission + (float) $testCommission, 0.001);
        $this->assertNotEquals(0.0, (float) $cashCommission);
        $this->assertNotEquals(0.0, (float) $testCommission);
    }
}
