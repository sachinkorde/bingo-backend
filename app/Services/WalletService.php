<?php

namespace App\Services;

use App\Exceptions\InsufficientBalanceException;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

/**
 * The only place money changes. Every credit/debit happens inside a DB
 * transaction with a row lock so concurrent bets/payouts can't desync or
 * double-spend, and every change is written to the wallet_transactions ledger.
 * All arithmetic uses BCMath (string math) — never floats.
 */
class WalletService
{
    public function getOrCreate(User $user): Wallet
    {
        return $user->wallet()->firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => (string) config('game.starting_balance', 0), 'bonus' => 0]
        );
    }

    public function credit(User $user, string|float $amount, string $type, ?string $reference = null, array $meta = []): WalletTransaction
    {
        $amount = $this->normalize($amount);
        $this->getOrCreate($user);

        return DB::transaction(function () use ($user, $amount, $type, $reference, $meta) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $wallet->balance = bcadd((string) $wallet->balance, $amount, 2);
            $wallet->save();

            return WalletTransaction::create([
                'user_id' => $user->id,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $wallet->balance,
                'reference' => $reference,
                'meta' => $meta ?: null,
            ]);
        });
    }

    public function debit(User $user, string|float $amount, string $type, ?string $reference = null, array $meta = []): WalletTransaction
    {
        $amount = $this->normalize($amount);

        return DB::transaction(function () use ($user, $amount, $type, $reference, $meta) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            if (bccomp((string) $wallet->balance, $amount, 2) < 0) {
                throw new InsufficientBalanceException('Insufficient balance.');
            }

            $wallet->balance = bcsub((string) $wallet->balance, $amount, 2);
            $wallet->save();

            return WalletTransaction::create([
                'user_id' => $user->id,
                'type' => $type,
                'amount' => bcmul($amount, '-1', 2),
                'balance_after' => $wallet->balance,
                'reference' => $reference,
                'meta' => $meta ?: null,
            ]);
        });
    }

    public function balance(User $user): string
    {
        return (string) $this->getOrCreate($user)->balance;
    }

    public function bonus(User $user): string
    {
        return (string) $this->getOrCreate($user)->bonus;
    }

    /**
     * Credit non-withdrawable bonus points (used for Level 4/5 signup points).
     */
    public function creditBonus(User $user, string|float $amount, string $type, ?string $reference = null, array $meta = []): WalletTransaction
    {
        $amount = $this->normalize($amount);
        $this->getOrCreate($user);

        return DB::transaction(function () use ($user, $amount, $type, $reference, $meta) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $wallet->bonus = bcadd((string) $wallet->bonus, $amount, 2);
            $wallet->save();

            return WalletTransaction::create([
                'user_id'       => $user->id,
                'type'          => $type,
                'amount'        => $amount,
                'balance_after' => $wallet->balance,
                'reference'     => $reference,
                'meta'          => array_merge($meta, [
                    'wallet_bucket' => 'bonus',
                    'bonus_after'   => $wallet->bonus,
                ]),
            ]);
        });
    }

    /**
     * Debit funds for a bet: uses positive cash balance first, then non-withdrawable
     * bonus points for any remaining portion. Never lets a negative cash balance
     * cover a bet.
     *
     * @return array{cash_used: string, bonus_used: string, test_used: string}
     */
    public function debitForBet(User $user, string|float $amount, ?string $reference = null, array $meta = []): array
    {
        $amount = $this->normalize($amount);
        $this->getOrCreate($user);

        return DB::transaction(function () use ($user, $amount, $reference, $meta) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $availableCash = bccomp((string) $wallet->balance, '0', 2) > 0
                ? (string) $wallet->balance
                : '0.00';
            $availableBonus = bccomp((string) $wallet->bonus, '0', 2) > 0
                ? (string) $wallet->bonus
                : '0.00';

            $totalPlayable = bcadd($availableCash, $availableBonus, 2);
            if (bccomp($totalPlayable, $amount, 2) < 0) {
                throw new InsufficientBalanceException('Insufficient balance.');
            }

            $cashUsed  = bccomp($availableCash, $amount, 2) >= 0 ? $amount : $availableCash;
            $bonusUsed = bcsub($amount, $cashUsed, 2);

            if (bccomp($cashUsed, '0', 2) > 0) {
                $wallet->balance = bcsub((string) $wallet->balance, $cashUsed, 2);
            }
            // Bets spend test points before any other bonus points.
            $testHeld = bccomp((string) $wallet->test_points, '0', 2) > 0 ? (string) $wallet->test_points : '0.00';
            $testUsed = bccomp($testHeld, $bonusUsed, 2) < 0 ? $testHeld : $bonusUsed;

            if (bccomp($bonusUsed, '0', 2) > 0) {
                $wallet->bonus = bcsub((string) $wallet->bonus, $bonusUsed, 2);
                $wallet->test_points = bcsub($testHeld, $testUsed, 2);
            }
            $wallet->save();

            WalletTransaction::create([
                'user_id'       => $user->id,
                'type'          => 'bet',
                'amount'        => bcmul($amount, '-1', 2),
                'balance_after' => $wallet->balance,
                'reference'     => $reference,
                'meta'          => array_merge($meta, array_filter([
                    'cash_used'   => $cashUsed,
                    'bonus_used'  => bccomp($bonusUsed, '0', 2) > 0 ? $bonusUsed : null,
                    'bonus_after' => bccomp($bonusUsed, '0', 2) > 0 ? $wallet->bonus : null,
                ], fn ($v) => $v !== null)),
            ]);

            return [
                'cash_used'  => $cashUsed,
                'bonus_used' => $bonusUsed,
                'test_used'  => $testUsed,
            ];
        });
    }

    /**
     * Adjust a user's main wallet balance for MLM settlement (+ on downline loss,
     * - on downline win). Allows balance to go negative on win deductions so
     * round settlement never fails.
     */
    public function mlmAdjust(User $user, string $signedAmount, string $type, ?string $reference = null, array $meta = []): WalletTransaction
    {
        $signedAmount = number_format((float) $signedAmount, 2, '.', '');
        $this->getOrCreate($user);

        return DB::transaction(function () use ($user, $signedAmount, $type, $reference, $meta) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $wallet->balance = bcadd((string) $wallet->balance, $signedAmount, 2);
            $wallet->save();

            return WalletTransaction::create([
                'user_id'       => $user->id,
                'type'          => $type,
                'amount'        => $signedAmount,
                'balance_after' => $wallet->balance,
                'reference'     => $reference,
                'meta'          => $meta ?: null,
            ]);
        });
    }

    /**
     * Add (or, when negative, take) test points: they go to the bonus wallet and
     * stay marked as test points, so turning test points off takes them back.
     * Never touches the cash balance.
     */
    public function adjustTestPoints(User $user, string $signedAmount, string $type, ?string $reference = null, array $meta = []): WalletTransaction
    {
        $signedAmount = $this->normalize($signedAmount);
        $this->getOrCreate($user);

        return DB::transaction(function () use ($user, $signedAmount, $type, $reference, $meta) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $wallet->bonus = bcadd((string) $wallet->bonus, $signedAmount, 2);
            $test = bcadd((string) $wallet->test_points, $signedAmount, 2);
            $wallet->test_points = bccomp($test, '0', 2) > 0 ? $test : '0.00';
            $wallet->save();

            return WalletTransaction::create([
                'user_id'       => $user->id,
                'type'          => $type,
                'amount'        => $signedAmount,
                'balance_after' => $wallet->balance,
                'reference'     => $reference,
                'meta'          => array_merge($meta, [
                    'wallet_bucket' => 'test',
                    'bonus_after'   => $wallet->bonus,
                ]),
            ]);
        });
    }

    private function normalize(string|float $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
