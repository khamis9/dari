<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An apartment's share of one expense.
 *
 * @property int $id
 * @property int $expense_id
 * @property int $apartment_id
 * @property int $amount_cents USD, integer cents.
 * @property string|null $area The apartment's m2 when the expense was split.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['expense_id', 'apartment_id', 'amount_cents', 'area'])]
class Charge extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'area' => 'decimal:2',
        ];
    }

    /**
     * This apartment's share of the building's area when the expense was split, in percent (e.g. 11.3).
     * Null when no area snapshot exists.
     */
    public function areaPercent(): ?float
    {
        $total = (float) $this->expense->total_area;

        return $this->area === null || $total <= 0 ? null : (float) $this->area / $total * 100;
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return BelongsTo<Apartment, $this>
     */
    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class);
    }
}
