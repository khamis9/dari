<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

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
     * An area ("120.5", "120.50", 95) in integer hundredths of a m2 (12050, 9500), without floats.
     */
    public static function areaUnits(string|int|float $area): int
    {
        $area = is_string($area) ? trim($area) : number_format((float) $area, 2, '.', '');

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $area, $m) !== 1) {
            throw new InvalidArgumentException("Not an area: {$area}");
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /**
     * Integer hundredths of a m2 back to the decimal(…, 2) string the database stores: 12050 -> "120.50".
     */
    public static function unitsToArea(int $units): string
    {
        return intdiv($units, 100).'.'.str_pad((string) ($units % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Balance in cents = sum(charges) - sum(payments). Uses withSum() totals when they were loaded
     * (null when the apartment has none: that is 0, not a reason to query again).
     */
    public function balanceCents(): int
    {
        $charges = array_key_exists('charges_sum_amount_cents', $this->attributes)
            ? $this->attributes['charges_sum_amount_cents']
            : $this->charges()->sum('amount_cents');
        $payments = array_key_exists('payments_sum_amount_cents', $this->attributes)
            ? $this->attributes['payments_sum_amount_cents']
            : $this->payments()->sum('amount_cents');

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
