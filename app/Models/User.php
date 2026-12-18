<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

// NOTE: players are NOT dashboard users. Dashboard access is the Admin model
// (admins table + 'admin' guard). See App\Models\Admin.
class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'username',
        'mobile',
        'email',
        'password',
        'role',
        'status',
        'referral_code',
        'referred_by',
        'mlm_level',
        'mlm_parent_id',
        'state',
        'district',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mlm_level' => 'integer',
            'mlm_parent_id' => 'integer',
        ];
    }

    // ── Relationships ────────────────────────────────────────────────
    public function gamer(): HasOne
    {
        return $this->hasOne(Gamer::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function bankDetail(): HasOne
    {
        return $this->hasOne(BankDetail::class);
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function bets(): HasMany
    {
        return $this->hasMany(Bet::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(Deposit::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    /** Everyone who signed up using THIS user's referral code. */
    public function referrals(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by', 'referral_code');
    }

    public function mlmParent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mlm_parent_id');
    }

    public function mlmChildren(): HasMany
    {
        return $this->hasMany(User::class, 'mlm_parent_id');
    }

    public function mlmCommissions(): HasMany
    {
        return $this->hasMany(MlmCommission::class, 'beneficiary_user_id');
    }

    /**
     * Walk mlm_parent_id upward and return commissionable ancestors keyed by level (1..4).
     *
     * @return array<int, User>
     */
    public function mlmAncestors(): array
    {
        $ancestors = [];
        $visited = [$this->id => true];
        $current = $this;
        $depth = 0;

        while ($current->mlm_parent_id && $depth < 10) {
            if (isset($visited[$current->mlm_parent_id])) {
                break;
            }
            $parent = $current->mlmParent;
            if (! $parent) {
                break;
            }
            $visited[$parent->id] = true;

            if ($parent->mlm_level >= 1 && $parent->mlm_level <= 4 && ! isset($ancestors[$parent->mlm_level])) {
                $ancestors[$parent->mlm_level] = $parent;
            }

            $current = $parent;
            $depth++;
        }

        // Order bottom-up: Level 4 -> 3 -> 2 -> 1
        krsort($ancestors);

        return $ancestors;
    }

    /** Net real-money MLM earnings (loss credits minus win deductions); test points excluded. */
    public function totalMlmNet(): string
    {
        return number_format((float) $this->mlmCommissions()->where('wallet_bucket', 'cash')->sum('amount'), 2, '.', '');
    }

    /** Total count of all descendants in this user's MLM downline subtree. */
    public function downlineCount(): int
    {
        $count = 0;
        $queue = [$this->id];
        $seen = [$this->id => true];

        while (! empty($queue)) {
            $children = self::whereIn('mlm_parent_id', $queue)->pluck('id')->all();
            $next = [];
            foreach ($children as $cid) {
                if (! isset($seen[$cid])) {
                    $seen[$cid] = true;
                    $next[] = $cid;
                    $count++;
                }
            }
            $queue = $next;
        }

        return $count;
    }

    // ── Helpers ──────────────────────────────────────────────────────
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // ── Win/loss statistics (a "session" = one round the player bet in) ──────
    public function roundsPlayed(): int
    {
        return (int) $this->bets()->distinct('round_id')->count('round_id');
    }

    public function roundsWon(): int
    {
        return (int) $this->bets()->where('is_winner', true)->distinct('round_id')->count('round_id');
    }

    public function winRate(): float
    {
        $played = $this->roundsPlayed();

        return $played > 0 ? round($this->roundsWon() / $played * 100, 1) : 0.0;
    }

    public function totalWagered(): string
    {
        return (string) $this->bets()->sum('amount');
    }

    public function totalWon(): string
    {
        return (string) $this->bets()->where('is_winner', true)->sum('payout');
    }

    public function netProfit(): string
    {
        // Positive = player is up (house down); negative = player is down.
        return bcsub($this->totalWon(), $this->totalWagered(), 2);
    }

    /** Total referral bonus this user has ever been PAID as an inviter. */
    public function referralEarnings(): string
    {
        return (string) $this->walletTransactions()->where('type', 'referral_bonus')->sum('amount');
    }

    // ── Suspicious-activity heuristics (tune thresholds as needed) ──────────
    public function suspicionReason(): ?string
    {
        // Winning far above chance over a meaningful sample.
        if ($this->roundsPlayed() >= 20 && $this->winRate() > 55) {
            return 'High win rate (' . $this->winRate() . '% over ' . $this->roundsPlayed() . ' rounds)';
        }

        // Player is up a lot (possible exploit/collusion — review).
        if ((float) $this->netProfit() > 50000) {
            return 'Large net winner (₹' . number_format((float) $this->netProfit()) . ')';
        }

        return null;
    }

    public function isSuspicious(): bool
    {
        return $this->suspicionReason() !== null;
    }
}
