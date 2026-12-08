<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * @property int $id
 * @property int $building_id
 * @property string $title
 * @property int $amount_cents USD, integer cents.
 * @property string|null $total_area The building's total m2 when the expense was split.
 * @property Carbon $expense_date
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['building_id', 'title', 'amount_cents', 'expense_date', 'notes'])]
class Expense extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'total_area' => 'decimal:2',
            'expense_date' => 'date',
        ];
    }

    /**
     * Split an amount across apartments by area, in integer cents.
     * Each share is amount * area / total_area rounded to the cent (half up); the leftover
     * (positive or negative) goes to the largest apartment, so the shares sum exactly to the amount.
     *
     * @param  array<int, string|float|int>  $areas  apartment id => area in m2
     * @return array<int, int> apartment id => cents
     *
     * @throws InvalidArgumentException when there is nothing to split across, or the amount is too small to split.
     */
    public static function split(int $amountCents, array $areas): array
    {
        // Areas have 2 decimals: work in integer hundredths of a m2 so no float touches the money.
        $units = array_map(Apartment::areaUnits(...), $areas);
        $total = array_sum($units);

        if ($amountCents < 0 || $units === [] || $total <= 0 || min($units) <= 0) {
            throw new InvalidArgumentException('Cannot split an expense without apartments.');
        }

        $shares = [];
        foreach ($units as $id => $unit) {
            // round(amount * unit / total), half up, in integers.
            $shares[$id] = intdiv(2 * $amountCents * $unit + $total, 2 * $total);
        }

        // Largest apartment; ties go to the lowest id so the result is stable.
        $largest = null;
        foreach ($units as $id => $unit) {
            if ($largest === null || $unit > $units[$largest] || ($unit === $units[$largest] && $id < $largest)) {
                $largest = $id;
            }
        }

        $shares[$largest] += $amountCents - array_sum($shares);

        // Only possible for a few cents over many apartments.
        if ($shares[$largest] < 0) {
            throw new InvalidArgumentException('The amount is too small to split.');
        }

        return $shares;
    }

    /**
     * Split this expense and (re)create its charges.
     * First time: over the building's apartments as they are now. After that (an edit): only over the
     * apartments originally charged, with their saved area snapshots, so apartments added later or
     * areas changed later never affect an existing expense.
     */
    public function recalculateCharges(): void
    {
        DB::transaction(function (): void {
            $areas = $this->charges()->whereNotNull('area')->pluck('area', 'apartment_id')->all();
            if ($areas === [] || $this->charges()->count() !== count($areas)) {
                $areas = Apartment::where('building_id', $this->building_id)->pluck('area', 'id')->all();
            }
            $shares = self::split($this->amount_cents, $areas);

            $this->charges()->delete();

            // Snapshot of what this split used, so an owner can see how their share came about.
            $totalArea = Apartment::unitsToArea(array_sum(array_map(Apartment::areaUnits(...), $areas)));
            static::whereKey($this->id)->update(['total_area' => $totalArea]);
            $this->setAttribute('total_area', $totalArea)->syncOriginalAttribute('total_area');

            $now = now();
            $this->charges()->insert(array_map(fn (int $apartmentId, int $cents): array => [
                'expense_id' => $this->id,
                'apartment_id' => $apartmentId,
                'amount_cents' => $cents,
                'area' => Apartment::unitsToArea(Apartment::areaUnits($areas[$apartmentId])),
                'created_at' => $now,
                'updated_at' => $now,
            ], array_keys($shares), $shares));
        });
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }
}
