<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit ledger entry for MLM profit-sharing / win-deduction per round and player.
 */
class MlmCommission extends Model
{
    protected $fillable = [
        'round_id',
        'player_id',
        'player_level',
        'beneficiary_user_id',
        'beneficiary_level',
        'direction',
        'wallet_bucket',
        'base_amount',
        'percentage',
        'amount',
    ];

    protected $casts = [
        'player_level'      => 'integer',
        'beneficiary_level' => 'integer',
        'base_amount'       => 'decimal:2',
        'percentage'        => 'decimal:2',
        'amount'            => 'decimal:2',
    ];

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(User::class, 'player_id');
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(User::class, 'beneficiary_user_id');
    }

    public function beneficiaryLabel(): string
    {
        return $this->beneficiary_level === 0
            ? 'Admin'
            : 'Level ' . $this->beneficiary_level;
    }
}
