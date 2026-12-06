<?php

namespace Database\Seeders;

use App\Models\Bet;
use App\Models\HouseWallet;
use App\Models\MlmCommission;
use App\Models\Round;
use App\Models\Setting;
use App\Models\User;
use App\Services\HouseWalletService;
use App\Services\RoundService;
use App\Services\WalletService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Builds a demo MLM network locally and plays rounds through the real
 * settlement path, so the admin panel has genuine data to show.
 *
 * Every scenario the MLM tests assert is represented by a branch you can
 * click through in "MLM Network Tree & Partners":
 *
 *   Deshmukh   a straight L1 > L2 > L3 > L4 > L5 chain, one child per level
 *   Kulkarni   a wide tree: 2 x L2, 4 x L3, 4 x L4, 4 x L5
 *   Shinde     L1 > L3 > L5 with tiers missing, so Admin absorbs 70%
 *   Pawar      an agent driven into a negative balance by a downline win
 *   Chavan     a player holding only non-withdrawable bonus points
 *
 * Run with:  php artisan db:seed --class=MlmDemoSeeder
 *
 * Local and staging only. Re-running replaces the previous demo network and
 * touches nothing else: every row it creates carries a DEMO* referral code,
 * and that code is the only thing it ever deletes.
 */
class MlmDemoSeeder extends Seeder
{
    private const CODE_PREFIX = 'DEMO';

    private const PASSWORD = 'Demo@123';

    private WalletService $wallets;

    private RoundService $rounds;

    private int $mobileSeq = 7700000000;

    private int $slot;

    private ?User $liquidity = null;

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('MlmDemoSeeder refuses to run in production.');

            return;
        }

        $this->wallets = app(WalletService::class);
        $this->rounds = app(RoundService::class);
        // Sit the demo rounds below every round already recorded, so a re-run
        // always settles fresh slots and never disturbs the live one.
        $this->slot = min(
            (int) (Round::min('slot_no') ?? $this->rounds->currentSlotNo()),
            $this->rounds->currentSlotNo()
        ) - 200;

        $this->purgePreviousRun();

        Setting::put('mlm_enabled', '1');
        Setting::put('mlm_commission_on_bonus_bets', '0');
        Setting::put('j_enabled', '0');

        // Covers the other nine numbers so a chosen player is forced to win.
        // Deliberately outside the MLM tree, so it never skews commission.
        $this->liquidity = $this->makeUser(null, null, 'ZZ Demo Liquidity (ignore)', '20000000');

        [$branches, $players] = $this->buildNetwork();
        $this->playRounds($branches);
        $this->report($players);
    }

    /** Remove only what a previous run of this seeder created. */
    private function purgePreviousRun(): void
    {
        $ids = User::where('referral_code', 'like', self::CODE_PREFIX . '%')->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        $roundIds = Bet::whereIn('user_id', $ids)->pluck('round_id')->unique();

        MlmCommission::whereIn('player_id', $ids)->orWhereIn('beneficiary_user_id', $ids)->delete();
        Bet::whereIn('user_id', $ids)->delete();

        // Rounds the previous run created hold nothing else once its bets are
        // gone; leaving them behind would show empty sessions in the panel.
        Round::whereIn('id', $roundIds)->whereDoesntHave('bets')->delete();
        DB::table('wallet_transactions')->whereIn('user_id', $ids)->delete();
        DB::table('wallets')->whereIn('user_id', $ids)->delete();
        User::whereIn('id', $ids)->delete();

        $this->command?->info("Cleared {$ids->count()} users from the previous demo run.");
    }

    private function makeUser(?User $parent, ?int $level, string $name, string $fund = '50000'): User
    {
        // Step over any number already in use, so the seeder never collides
        // with real accounts or with an earlier demo run under another prefix.
        do {
            $mobile = (string) ++$this->mobileSeq;
        } while (User::where('mobile', $mobile)->exists());

        $user = User::create([
            'name' => $name,
            'mobile' => $mobile,
            'password' => self::PASSWORD,
            'role' => 'user',
            'status' => 'active',
            'referral_code' => self::CODE_PREFIX . substr($mobile, -5),
            'mlm_level' => $level,
            'mlm_parent_id' => $parent?->id,
        ]);

        $this->wallets->getOrCreate($user);
        $this->wallets->credit($user, $fund, 'deposit', 'mlm-demo-seed');

        return $user;
    }

    /** @return array{0: array<string, mixed>, 1: int} */
    private function buildNetwork(): array
    {
        // A — straight chain, so all five levels sit on one expandable path.
        $a = [1 => $this->makeUser(null, 1, 'Rajesh Deshmukh')];
        foreach ([2 => 'Priya Deshmukh', 3 => 'Sneha Deshmukh', 4 => 'Manish Deshmukh', 5 => 'Ganesh Deshmukh'] as $lvl => $name) {
            $a[$lvl] = $this->makeUser($a[$lvl - 1], $lvl, $name);
        }

        // B — a wider, more realistic tree.
        $b1 = $this->makeUser(null, 1, 'Amit Kulkarni');
        $b2 = [$this->makeUser($b1, 2, 'Kavita Kulkarni'), $this->makeUser($b1, 2, 'Nilesh Kulkarni')];

        $b3 = [];
        foreach ([[0, 'Vikram Joshi'], [0, 'Pooja Joshi'], [1, 'Rohit More'], [1, 'Swati More']] as [$i, $name]) {
            $b3[] = $this->makeUser($b2[$i], 3, $name);
        }

        $b4 = [];
        foreach (['Suresh Gaikwad', 'Anita Gaikwad', 'Deepak Sawant', 'Varsha Sawant'] as $i => $name) {
            $b4[] = $this->makeUser($b3[$i], 4, $name);
        }

        $b5 = [];
        foreach (['Akash Mane', 'Reena Mane', 'Tushar Kadam', 'Nisha Kadam'] as $i => $name) {
            $b5[] = $this->makeUser($b4[$i], 5, $name);
        }

        // C — tiers missing from the chain, so Admin absorbs their share.
        $c1 = $this->makeUser(null, 1, 'Prashant Shinde');
        $c3 = $this->makeUser($c1, 3, 'Meera Shinde');
        $c5 = $this->makeUser($c3, 5, 'Akshay Shinde');

        // D — an L1 emptied on purpose, so a downline win drives it negative.
        $d1 = $this->makeUser(null, 1, 'Sandeep Pawar');
        $d4 = $this->makeUser($d1, 4, 'Jyoti Pawar');
        $d5 = $this->makeUser($d4, 5, 'Omkar Pawar');
        $this->wallets->debit($d1, $this->wallets->balance($d1), 'adjustment', 'demo-drain-to-zero');

        // E — a player with no cash, holding only non-withdrawable points.
        $e1 = $this->makeUser(null, 1, 'Nitin Chavan');
        $e4 = $this->makeUser($e1, 4, 'Shruti Chavan');
        $e5 = $this->makeUser($e4, 5, 'Rahul Chavan');
        $this->wallets->debit($e5, $this->wallets->balance($e5), 'adjustment', 'demo-drain-to-zero');
        $this->wallets->creditBonus($e5, '1000', 'mlm_signup_bonus', 'demo-bonus');

        $branches = [
            'chain' => $a,
            'wide' => ['l3' => $b3, 'l4' => $b4, 'l5' => $b5],
            'gap' => $c5,
            'negative' => ['l1' => $d1, 'l5' => $d5],
            'bonus' => $e5,
        ];

        $total = 5 + 1 + count($b2) + count($b3) + count($b4) + count($b5) + 3 + 3 + 3;

        return [$branches, $total];
    }

    /** @param array<string, mixed> $b */
    private function playRounds(array $b): void
    {
        // Everyone loses: commission flows up every branch.
        $bets = [];
        foreach (array_merge([$b['chain'][3], $b['chain'][4], $b['chain'][5]],
            $b['wide']['l3'], $b['wide']['l4'], $b['wide']['l5']) as $user) {
            $bets[] = [$user, 5, 200];
        }
        $this->playRound($bets);

        // An L5 wins: the whole upline is debited.
        $this->playRound(array_merge([[$b['chain'][5], 3, 500]], $this->coverNumbers(3, 4000)));

        // The gapped chain loses: Admin absorbs the absent tiers.
        $this->playRound([[$b['gap'], 6, 1000]]);

        // A large downline win drives the drained L1 below zero.
        $this->playRound(array_merge([[$b['negative']['l5'], 7, 2000]], $this->coverNumbers(7, 3000)));

        // A bonus-funded loss, with the commission toggle off and then on.
        $this->playRound([[$b['bonus'], 4, 200]]);
        Setting::put('mlm_commission_on_bonus_bets', '1');
        $this->playRound([[$b['bonus'], 4, 200]]);
        Setting::put('mlm_commission_on_bonus_bets', '0');

        // A Joker round, funded by the J-Pool.
        app(HouseWalletService::class)->credit('j_pool', '100000', 'manual_prefund', 'mlm-demo');
        Setting::put('j_enabled', '1');
        Setting::put('j_force_next_round', '1');
        $this->playRound(array_merge([[$b['wide']['l5'][0], 10, 200]], $this->coverNumbers(-1, 500)));
        Setting::put('j_force_next_round', '0');
    }

    /** @param array<int, array{0: User, 1: int, 2: int|float|string}> $bets */
    private function playRound(array $bets): Round
    {
        $round = $this->rounds->ensureSession(++$this->slot);

        foreach ($bets as [$user, $number, $amount]) {
            $amount = number_format((float) $amount, 2, '.', '');
            $split = $this->wallets->debitForBet($user, $amount, "round:{$round->id}");

            Bet::create([
                'round_id' => $round->id,
                'user_id' => $user->id,
                'number' => $number,
                'amount' => $amount,
                'bonus_used' => $split['bonus_used'],
            ]);
        }

        $round->forceFill(['betting_started_at' => now()->subMinutes(5)])->save();

        return $this->rounds->settle($round->fresh());
    }

    /** @return array<int, array{0: User, 1: int, 2: int|float|string}> */
    private function coverNumbers(int $skip, int|float|string $amount): array
    {
        $bets = [];
        foreach (range(0, 9) as $number) {
            if ($number !== $skip) {
                $bets[] = [$this->liquidity, $number, $amount];
            }
        }

        return $bets;
    }

    private function report(int $players): void
    {
        $house = app(HouseWalletService::class);

        $this->command?->newLine();
        $this->command?->info("Demo network ready: {$players} users, " . MlmCommission::count() . ' commission rows.');
        $this->command?->table(
            ['Level', 'Partners', 'Commission'],
            collect(range(1, 5))->map(function (int $lvl) {
                $ids = User::where('mlm_level', $lvl)->pluck('id');

                return [
                    "L{$lvl}",
                    $ids->count(),
                    number_format((float) MlmCommission::whereIn('beneficiary_user_id', $ids)->sum('amount'), 2),
                ];
            })->push([
                'Admin',
                '-',
                number_format((float) MlmCommission::where('beneficiary_level', 0)->sum('amount'), 2),
            ])->all()
        );

        $this->command?->table(
            ['Search the tree for', 'What it demonstrates'],
            [
                ['Deshmukh', 'a straight L1 > L2 > L3 > L4 > L5 chain'],
                ['Kulkarni', 'a wide tree: 2 x L2, 4 x L3, 4 x L4, 4 x L5'],
                ['Shinde', 'missing tiers, with Admin absorbing 70%'],
                ['Pawar', 'an agent sitting on a negative balance'],
                ['Chavan', 'a player holding only bonus points'],
            ]
        );

        $this->command?->line('  j_pool ' . $house->balance('j_pool') . ' | admin_profit ' . $house->balance('admin_profit'));
        $this->command?->line('  Sign in as any demo account with the mobile shown in the panel, password ' . self::PASSWORD);
        $this->command?->line('  Only Level 1 is expanded on load - click a node, or search a Level 5 name to open its whole chain.');
    }
}
