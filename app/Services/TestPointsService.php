<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Testing aid: while `test_points_enabled` is on, every player holds a grant of
 * non-withdrawable bonus points. Turning it off takes back what is left unused.
 */
class TestPointsService
{
    public function __construct(private WalletService $wallets) {}

    public function isEnabled(): bool
    {
        return filter_var(Setting::get('test_points_enabled', '0'), FILTER_VALIDATE_BOOLEAN);
    }

    public function amount(): string
    {
        return number_format(max(0, (float) Setting::get('test_points_amount', '100000')), 2, '.', '');
    }

    /** Apply the current toggle to every player. */
    public function sync(): void
    {
        User::where('role', 'user')->select('id', 'role')->chunkById(200, function ($users) {
            foreach ($users as $user) {
                $this->isEnabled() ? $this->grant($user) : $this->revoke($user);
            }
        });
    }

    /** Give the test points to one player, unless they already hold a grant. */
    public function grant(User $user): void
    {
        $amount = $this->amount();
        // role is null on a model just created without it: the column defaults to 'user'.
        if (! $this->isEnabled() || ($user->role ?? 'user') !== 'user' || bccomp($amount, '0', 2) <= 0) {
            return;
        }

        $this->wallets->getOrCreate($user);

        DB::transaction(function () use ($user, $amount) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            if (bccomp((string) $wallet->test_points, '0', 2) > 0) {
                return;
            }

            $wallet->bonus = bcadd((string) $wallet->bonus, $amount, 2);
            $wallet->test_points = $amount;
            $wallet->save();

            $this->log($wallet, 'test_points', $amount);
        });
    }

    /** Take back the unused part of a player's grant. */
    public function revoke(User $user): void
    {
        DB::transaction(function () use ($user) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $wallet || bccomp((string) $wallet->test_points, '0', 2) <= 0) {
                return;
            }

            // test_points already went down as bets spent them, so it is the unused part.
            $bonus = (string) $wallet->bonus;
            $take = bccomp($bonus, (string) $wallet->test_points, 2) < 0 ? $bonus : (string) $wallet->test_points;
            $take = bccomp($take, '0', 2) > 0 ? $take : '0.00';

            $wallet->bonus = bcsub($bonus, $take, 2);
            $wallet->test_points = '0.00';
            $wallet->save();

            $this->log($wallet, 'test_points_removed', bcmul($take, '-1', 2));
        });
    }

    private function log(Wallet $wallet, string $type, string $amount): void
    {
        WalletTransaction::create([
            'user_id'       => $wallet->user_id,
            'type'          => $type,
            'amount'        => $amount,
            'balance_after' => $wallet->balance,
            'reference'     => 'test_points',
            'meta'          => ['wallet_bucket' => 'bonus', 'bonus_after' => $wallet->bonus],
        ]);
    }
}
