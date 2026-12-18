<?php

namespace App\Services;

use App\Models\MlmCommission;
use App\Models\Round;
use App\Models\Setting;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Support\Collection;

/**
 * 5-Level MLM hierarchy, signup bonus points, and per-round win/loss distribution.
 *
 * Hierarchy & default shares:
 *   Admin   → 50% base (+ any unallocated lower-tier shares)
 *   Level 1 → 10% (created by Admin; 0 referral points)
 *   Level 2 → 15% (referred by Level 1; 0 referral points)
 *   Level 3 → 20% (referred by Level 2; 0 referral points)
 *   Level 4 →  5% (referred by Level 3; 100 non-withdrawable bonus points)
 *   Level 5 →  0% (referred by Level 4; 100 non-withdrawable bonus points)
 */
class MlmService
{
    public const DEFAULT_RATES = [
        1 => '10',
        2 => '15',
        3 => '20',
        4 => '5',
        5 => '0',
    ];

    public function __construct(private WalletService $wallets) {}

    public function isEnabled(): bool
    {
        return filter_var(Setting::get('mlm_enabled', '1'), FILTER_VALIDATE_BOOLEAN);
    }

    public function rateForLevel(?int $level): string
    {
        if ($level === null || $level < 1 || $level > 4) {
            return '0';
        }

        return (string) Setting::get("mlm_level_{$level}_pct", self::DEFAULT_RATES[$level]);
    }

    /**
     * Resolve `mlm_level` and `mlm_parent_id` for a newly registering user
     * given their referring parent (if any).
     *
     * @return array{mlm_level: ?int, mlm_parent_id: ?int}
     */
    public function resolveRegistrationHierarchy(?User $parent): array
    {
        if (! $parent || $parent->mlm_level === null) {
            return [
                'mlm_level'     => null,
                'mlm_parent_id' => $parent?->id,
            ];
        }

        $childLevel = min(5, $parent->mlm_level + 1);

        return [
            'mlm_level'     => $childLevel,
            'mlm_parent_id' => $parent->id,
        ];
    }

    /**
     * Credit 100 non-withdrawable bonus points to newly registered Level 4 & Level 5 players.
     * Levels 1, 2, 3 receive 0 referral points.
     */
    public function assignSignupBonus(User $user): void
    {
        if (! in_array($user->mlm_level, [4, 5], true)) {
            return;
        }

        $points = (string) Setting::get('mlm_player_bonus_points', '100');
        if (bccomp($points, '0', 2) <= 0) {
            return;
        }

        $already = WalletTransaction::where('user_id', $user->id)
            ->where('type', 'mlm_signup_bonus')
            ->exists();

        if ($already) {
            return;
        }

        $this->wallets->creditBonus(
            $user,
            $points,
            'mlm_signup_bonus',
            "mlm_signup:{$user->id}",
            ['mlm_level' => $user->mlm_level]
        );
    }

    /**
     * Settle MLM credits/deductions across all participating players in a round,
     * and return Admin's remaining net share (to be split between J-Pool & Admin Profit).
     *
     * Test points are settled apart from real money: upline commissions on them
     * are paid in test points, and they never reach Admin's real share.
     */
    public function settleRoundForPlayers(Round $round, Collection $bets, bool $jWon): string
    {
        $realRoundBet    = '0.00';
        $realRoundPayout = '0.00';
        foreach ($bets as $bet) {
            $realRoundBet    = bcadd($realRoundBet, bcsub((string) $bet->amount, (string) ($bet->test_points_used ?? '0'), 2), 2);
            $realRoundPayout = bcadd($realRoundPayout, bcsub((string) ($bet->payout ?? '0'), (string) ($bet->test_payout ?? '0'), 2), 2);
        }

        // When J wins (funded by J-Pool) or MLM is globally disabled, upline wallets are untouched.
        if ($jWon || ! $this->isEnabled() || $bets->isEmpty()) {
            return bcsub($realRoundBet, $realRoundPayout, 2);
        }

        $commissionOnBonus = filter_var(
            Setting::get('mlm_commission_on_bonus_bets', '0'),
            FILTER_VALIDATE_BOOLEAN
        );

        $totalAdminShare = '0.00';

        foreach ($bets->groupBy('user_id') as $userId => $userBets) {
            /** @var User|null $player */
            $player = $userBets->first()?->user ?? User::find($userId);
            if (! $player) {
                continue;
            }

            $playerBet    = '0.00';
            $bonusUsed    = '0.00';
            $playerPayout = '0.00';
            $testUsed     = '0.00';
            $testPayout   = '0.00';
            foreach ($userBets as $bet) {
                $playerBet    = bcadd($playerBet, (string) $bet->amount, 2);
                $bonusUsed    = bcadd($bonusUsed, (string) ($bet->bonus_used ?? '0'), 2);
                $playerPayout = bcadd($playerPayout, (string) ($bet->payout ?? '0'), 2);
                $testUsed     = bcadd($testUsed, (string) ($bet->test_points_used ?? '0'), 2);
                $testPayout   = bcadd($testPayout, (string) ($bet->test_payout ?? '0'), 2);
            }

            // ── Real money (cash and non-test bonus points) ──
            $realBet    = bcsub($playerBet, $testUsed, 2);
            $realBonus  = bcsub($bonusUsed, $testUsed, 2);
            $realPayout = bcsub($playerPayout, $testPayout, 2);
            $net        = bcsub($realBet, $realPayout, 2);

            if (bccomp($net, '0', 2) > 0) {
                // Player LOST in this round (bet > payout)
                $cashLoss = bcsub(bcsub($realBet, $realBonus, 2), $realPayout, 2);
                $lossBase = $commissionOnBonus
                    ? $net
                    : (bccomp($cashLoss, '0', 2) > 0 ? $cashLoss : '0.00');

                if (bccomp($lossBase, '0', 2) > 0) {
                    $adminShare = $this->distributePlayerDelta($round, $player, $lossBase, 'loss_credit');
                    $totalAdminShare = bcadd($totalAdminShare, $adminShare, 2);
                }
            } elseif (bccomp($net, '0', 2) < 0) {
                // Player WON net in this round (payout > bet)
                $netWin     = bcmul($net, '-1', 2); // positive magnitude of player's net win
                $adminShare = $this->distributePlayerDelta($round, $player, $netWin, 'win_debit');
                $totalAdminShare = bcadd($totalAdminShare, $adminShare, 2);
            }

            // ── Test points: settled in test points only, outside Admin's real share ──
            $testNet = bcsub($testUsed, $testPayout, 2);
            if ($commissionOnBonus && bccomp($testNet, '0', 2) !== 0) {
                $isLoss = bccomp($testNet, '0', 2) > 0;
                $this->distributePlayerDelta(
                    $round, $player,
                    $isLoss ? $testNet : bcmul($testNet, '-1', 2),
                    $isLoss ? 'loss_credit' : 'win_debit',
                    'test'
                );
            }
        }

        return $totalAdminShare;
    }

    /**
     * Credit (on loss) or debit (on win) each ancestor in $player's upline and log Admin's share.
     * Returns Admin's signed share for this player (+ on loss, - on win).
     */
    private function distributePlayerDelta(Round $round, User $player, string $baseAmount, string $direction, string $bucket = 'cash'): string
    {
        $isLoss    = $direction === 'loss_credit';
        $ancestors = $player->mlmAncestors();

        $uplineSum = '0.00';
        $uplinePct = '0.00';

        foreach ($ancestors as $level => $ancestor) {
            $pct = $this->rateForLevel($level);
            if (bccomp($pct, '0', 2) <= 0) {
                continue;
            }

            $share = bcmul($baseAmount, bcdiv($pct, '100', 6), 2);
            if (bccomp($share, '0', 2) <= 0) {
                continue;
            }

            $signed = $isLoss ? $share : bcmul($share, '-1', 2);

            $entry = MlmCommission::firstOrCreate(
                [
                    'round_id'          => $round->id,
                    'player_id'         => $player->id,
                    'beneficiary_level' => $level,
                    'wallet_bucket'     => $bucket,
                ],
                [
                    'player_level'        => $player->mlm_level,
                    'beneficiary_user_id' => $ancestor->id,
                    'direction'           => $direction,
                    'base_amount'         => $baseAmount,
                    'percentage'          => number_format((float) $pct, 2, '.', ''),
                    'amount'              => $signed,
                ]
            );

            if ($entry->wasRecentlyCreated) {
                $meta = [
                    'round_id'     => $round->id,
                    'player_id'    => $player->id,
                    'player_level' => $player->mlm_level,
                    'pct'          => (float) $pct,
                ];
                $type = $isLoss ? 'mlm_commission' : 'mlm_deduction';
                $reference = "round:{$round->id}:player:{$player->id}";

                $bucket === 'test'
                    ? $this->wallets->adjustTestPoints($ancestor, $signed, "test_points_{$type}", $reference, $meta)
                    : $this->wallets->mlmAdjust($ancestor, $signed, $type, $reference, $meta);
            }

            $uplineSum = bcadd($uplineSum, $share, 2);
            $uplinePct = bcadd($uplinePct, $pct, 2);
        }

        // Admin receives / pays the remaining percentage (50% base + any unallocated tiers)
        $adminShareMag = bcsub($baseAmount, $uplineSum, 2);
        $adminPct      = bcsub('100.00', $uplinePct, 2);
        $signedAdmin   = $isLoss ? $adminShareMag : bcmul($adminShareMag, '-1', 2);

        MlmCommission::firstOrCreate(
            [
                'round_id'          => $round->id,
                'player_id'         => $player->id,
                'beneficiary_level' => 0,
                'wallet_bucket'     => $bucket,
            ],
            [
                'player_level'        => $player->mlm_level,
                'beneficiary_user_id' => null,
                'direction'           => $direction,
                'base_amount'         => $baseAmount,
                'percentage'          => $adminPct,
                'amount'              => $signedAdmin,
            ]
        );

        return $signedAdmin;
    }
}
