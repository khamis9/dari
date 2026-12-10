<?php

namespace App\Models;

use App\Enums\SplitMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * @property int $id
 * @property int $building_id
 * @property string $title
 * @property int $amount_cents USD, integer cents.
 * @property SplitMode $split_mode
 * @property string|null $total_area The building's total m2 when the expense was split by area; null when manual.
 * @property Carbon $expense_date
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['building_id', 'title', 'amount_cents', 'split_mode', 'expense_date', 'notes'])]
class Expense extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['split_mode' => 'area'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'split_mode' => SplitMode::class,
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
        if ($this->isManual()) {
            throw new LogicException('A manual expense is never split by area: use chargeManually().');
        }

        DB::transaction(function (): void {
            $areas = $this->charges()->whereNotNull('area')->pluck('area', 'apartment_id')->all();
            if ($areas === [] || $this->charges()->count() !== count($areas)) {
                $areas = Apartment::where('building_id', $this->building_id)->pluck('area', 'id')->all();
            }
            $shares = self::split($this->amount_cents, $areas);

            // Snapshot of what this split used, so an owner can see how their share came about.
            $this->saveSnapshot([
                'total_area' => Apartment::unitsToArea(array_sum(array_map(Apartment::areaUnits(...), $areas))),
            ]);
            $this->replaceCharges($shares, $areas);
        });
    }

    /**
     * Manual split: charge each apartment exactly the amount typed for it; the expense's total is
     * their sum. First time: any apartments of the building. After that (an edit): the amounts may
     * change, but only for exactly the apartments originally charged, which keep their saved areas.
     *
     * @param  array<int, int>  $shares  apartment id => cents
     *
     * @throws InvalidArgumentException when an amount is missing, or the apartments are not the allowed ones.
     */
    public function chargeManually(array $shares): void
    {
        if (! $this->isManual()) {
            throw new LogicException('This expense is split by area: use recalculateCharges().');
        }

        if ($shares === [] || min($shares) <= 0) {
            throw new InvalidArgumentException('Every chosen apartment needs an amount.');
        }

        DB::transaction(function () use ($shares): void {
            $areas = $this->charges()->pluck('area', 'apartment_id')->all();
            if ($areas === []) {
                $areas = Apartment::where('building_id', $this->building_id)->whereKey(array_keys($shares))->pluck('area', 'id')->all();
            }

            if (count($areas) !== count($shares) || array_diff_key($shares, $areas) !== []) {
                throw new InvalidArgumentException('These apartments cannot be charged for this expense.');
            }

            $this->saveSnapshot(['amount_cents' => array_sum($shares), 'total_area' => null]);
            $this->replaceCharges($shares, $areas);
        });
    }

    public function isManual(): bool
    {
        return $this->split_mode === SplitMode::Manual;
    }

    /**
     * Columns that follow from the charges: written directly, as they are not for mass assignment.
     *
     * @param  array<string, mixed>  $values
     */
    private function saveSnapshot(array $values): void
    {
        static::whereKey($this->id)->update($values);

        foreach ($values as $key => $value) {
            $this->setAttribute($key, $value)->syncOriginalAttribute($key);
        }
    }

    /**
     * @param  array<int, int>  $shares  apartment id => cents
     * @param  array<int, string|null>  $areas  apartment id => its area at the time
     */
    private function replaceCharges(array $shares, array $areas): void
    {
        $this->charges()->delete();

        $now = now();
        $this->charges()->insert(array_map(fn (int $apartmentId, int $cents): array => [
            'expense_id' => $this->id,
            'apartment_id' => $apartmentId,
            'amount_cents' => $cents,
            'area' => $areas[$apartmentId] === null ? null : Apartment::unitsToArea(Apartment::areaUnits($areas[$apartmentId])),
            'created_at' => $now,
            'updated_at' => $now,
        ], array_keys($shares), $shares));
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
