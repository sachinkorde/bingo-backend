<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MlmInvite extends Model
{
    public const OTHER_DISTRICT = 'Other';

    /** @return array<string, string> */
    public static function stateOptions(): array
    {
        $states = array_keys(config('india.districts'));

        return array_combine($states, $states);
    }

    /** Districts of $state, plus "Other" for one missing from config/india.php. */
    public static function districtOptions(?string $state): array
    {
        $districts = config("india.districts.{$state}", []);
        if (! $state || ! $districts) {
            return [];
        }

        return array_combine($districts, $districts) + [self::OTHER_DISTRICT => 'Other (type it)'];
    }

    protected $fillable = ['code', 'name', 'mobile', 'state', 'district', 'user_id', 'used_at'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function link(): string
    {
        return url('/ref/' . $this->code);
    }

    public static function generateCode(): string
    {
        do {
            $code = 'INV' . random_int(100000, 999999);
        } while (self::where('code', $code)->exists());

        return $code;
    }
}
