<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bet extends Model
{
    protected $fillable = [
        'round_id',
        'user_id',
        'number',
        'amount',
        'bonus_used',
        'test_points_used',
        'payout',
        'test_payout',
        'is_winner',
    ];

    protected $casts = [
        'number'     => 'integer',
        'amount'     => 'decimal:2',
        'bonus_used' => 'decimal:2',
        'test_points_used' => 'decimal:2',
        'test_payout' => 'decimal:2',
        'payout'     => 'decimal:2',
        'is_winner'  => 'boolean',
    ];

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
