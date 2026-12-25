<?php

namespace App\Models;

use App\Enums\SplitMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * @property int $id
 * @property int $property_id A building (split across its units) or any other property (charged in full).
 * @property int|null $contract_id Set on a yearly-fee charge.
 * @property string $title
 * @property int $amount_cents USD, integer cents.
 * @property SplitMode $split_mode
 * @property string|null $total_area The building's total m2 when the expense was split by area; null when manual.
 * @property Carbon $expense_date
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['property_id', 'title', 'amount_cents', 'split_mode', 'expense_date', 'notes'])]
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
     * Split an amount across units by area, in integer cents.
     * Each share is amount * area / total_area rounded to the cent (half up); the leftover
     * (positive or negative) goes to the largest unit, so the shares sum exactly to the amount.
     *
     * @param  array<int, string|float|int>  $areas  property id => area in m2
     * @return array<int, int> property id => cents
     *
     * @throws InvalidArgumentException when there is nothing to split across, or the amount is too small to split.
     */
    public static function split(int $amountCents, array $areas): array
    {
        // Areas have 2 decimals: work in integer hundredths of a m2 so no float touches the money.
        $units = array_map(Property::areaUnits(...), $areas);
        $total = array_sum($units);

        if ($amountCents < 0 || $units === [] || $total <= 0 || min($units) <= 0) {
            throw new InvalidArgumentException('Cannot split an expense without units.');
        }

        $shares = [];
        foreach ($units as $id => $unit) {
            // round(amount * unit / total), half up, in integers.
            $shares[$id] = intdiv(2 * $amountCents * $unit + $total, 2 * $total);
        }

        // Largest unit; ties go to the lowest id so the result is stable.
        $largest = null;
        foreach ($units as $id => $unit) {
            if ($largest === null || $unit > $units[$largest] || ($unit === $units[$largest] && $id < $largest)) {
                $largest = $id;
            }
        }

        $shares[$largest] += $amountCents - array_sum($shares);

        // Only possible for a few cents over many units.
        if ($shares[$largest] < 0) {
            throw new InvalidArgumentException('The amount is too small to split.');
        }

        return $shares;
    }

    /**
     * Split this expense and (re)create its charges.
     * First time: over the building's units as they are now. After that (an edit): only over the
     * units originally charged, with their saved area snapshots, so units added later or
     * areas changed later never affect an existing expense.
     */
    public function recalculateCharges(): void
    {
        if ($this->isManual()) {
            throw new LogicException('A manual expense is never split by area: use chargeManually().');
        }

        DB::transaction(function (): void {
            $areas = $this->charges()->whereNotNull('area')->pluck('area', 'property_id')->all();
            if ($areas === [] || $this->charges()->count() !== count($areas)) {
                $areas = Property::where('building_id', $this->property_id)->pluck('area', 'id')->all();
            }
            $shares = self::split($this->amount_cents, $areas);

            // Snapshot of what this split used, so a client can see how their share came about.
            $this->saveSnapshot([
                'total_area' => Property::unitsToArea(array_sum(array_map(Property::areaUnits(...), $areas))),
            ]);
            $this->replaceCharges($shares, $areas);
        });
    }

    /**
     * Manual split: charge each unit exactly the amount typed for it; the expense's total is
     * their sum. First time: any units of the building (or the property itself, when the expense is
     * not a building's). After that (an edit): the amounts may
     * change, but only for exactly the units originally charged, which keep their saved areas.
     *
     * @param  array<int, int>  $shares  property id => cents
     *
     * @throws InvalidArgumentException when an amount is missing, or the apartments are not the allowed ones.
     */
    public function chargeManually(array $shares): void
    {
        if (! $this->isManual()) {
            throw new LogicException('This expense is split by area: use recalculateCharges().');
        }

        if ($shares === [] || min($shares) <= 0) {
            throw new InvalidArgumentException('Every chosen property needs an amount.');
        }

        DB::transaction(function () use ($shares): void {
            $areas = $this->charges()->pluck('area', 'property_id')->all();
            if ($areas === []) {
                $areas = $this->chargeableProperties()->whereKey(array_keys($shares))->pluck('area', 'id')->all();
            }

            if (count($areas) !== count($shares) || array_diff_key($shares, $areas) !== []) {
                throw new InvalidArgumentException('These properties cannot be charged for this expense.');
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
     * @param  array<int, int>  $shares  property id => cents
     * @param  array<int, string|null>  $areas  property id => its area at the time
     */
    private function replaceCharges(array $shares, array $areas): void
    {
        $this->charges()->delete();

        $now = now();
        $this->charges()->insert(array_map(fn (int $propertyId, int $cents): array => [
            'expense_id' => $this->id,
            'property_id' => $propertyId,
            'amount_cents' => $cents,
            'area' => $areas[$propertyId] === null ? null : Property::unitsToArea(Property::areaUnits($areas[$propertyId])),
            'created_at' => $now,
            'updated_at' => $now,
        ], array_keys($shares), $shares));

        // The service or the maintenance request it charges, if any: once charged, its amount is the expense's.
        ServiceItem::query()->where('expense_id', $this->id)->update(['amount_cents' => $this->amount_cents]);
        MaintenanceRequest::query()->where('expense_id', $this->id)->update(['cost_cents' => $this->amount_cents]);
    }

    /**
     * What may be charged for this expense: a building's units, or the property itself.
     *
     * @return Builder<Property>
     */
    public function chargeableProperties(): Builder
    {
        $property = $this->property;

        return $property->isBuilding()
            ? Property::where('building_id', $property->id)
            : Property::whereKey($property->id);
    }

    /** Charged to one property in full (not shared across a building's units). */
    public function isDirect(): bool
    {
        return ! $this->property->isBuilding();
    }

    public function isYearlyFee(): bool
    {
        return $this->contract_id !== null;
    }

    /**
     * The title in the reader's language: a yearly fee is named from its year, whatever language it
     * was charged in; anything else as the admin typed it.
     */
    public function displayTitle(): string
    {
        return $this->isYearlyFee()
            ? __('Yearly fee :from – :to', ['from' => $this->expense_date->format('Y'), 'to' => $this->expense_date->copy()->addYear()->format('Y')])
            : $this->title;
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return HasMany<Charge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }
}
