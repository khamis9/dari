<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $building_id
 * @property int|null $owner_id
 * @property string $number
 * @property int|null $floor
 * @property string $area Square metres, 2 decimals.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['building_id', 'owner_id', 'number', 'floor', 'area'])]
class Apartment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'floor' => 'integer',
            'area' => 'decimal:2',
        ];
    }

    /**
     * "120.50" -> "120.5", "95.00" -> "95".
     */
    public static function formatArea(string|float|int $area): string
    {
        return rtrim(rtrim(number_format((float) $area, 2, '.', ''), '0'), '.');
    }

    /**
     * For display, with thousands separators: "1240.00" -> "1,240", "120.50" -> "120.5".
     */
    public static function displayArea(string|float|int $area): string
    {
        $formatted = number_format((float) $area, 2, '.', ',');

        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    /**
     * Balance in cents = sum(charges) - sum(payments). Uses withSum() totals when they were loaded.
     */
    public function balanceCents(): int
    {
        $charges = $this->charges_sum_amount_cents ?? $this->charges()->sum('amount_cents');
        $payments = $this->payments_sum_amount_cents ?? $this->payments()->sum('amount_cents');

        return (int) $charges - (int) $payments;
    }

    /**
     * Charges and payments keep an apartment's money history: it cannot be deleted while it has any.
     */
    public function hasMoneyHistory(): bool
    {
        return $this->charges()->exists() || $this->payments()->exists();
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
