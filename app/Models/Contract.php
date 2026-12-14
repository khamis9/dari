<?php

namespace App\Models;

use App\Enums\ContractType;
use App\Enums\SplitMode;
use App\Models\Concerns\HasAttachments;
use App\Notifications\NewExpense;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A client's contract with the company: yearly (a renewal date, and an optional yearly fee charged
 * to one of the client's properties on the start date and on each renewal) or one-time.
 *
 * @property int $id
 * @property int $client_id
 * @property ContractType $type
 * @property Carbon $starts_on
 * @property Carbon|null $renews_on Yearly only.
 * @property int|null $yearly_fee_cents USD, integer cents.
 * @property int|null $fee_property_id
 * @property Carbon|null $renewal_notified_for
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['client_id', 'type', 'starts_on', 'renews_on', 'yearly_fee_cents', 'fee_property_id'])]
class Contract extends Model
{
    use HasAttachments;

    /** Renewals this close (in days), or overdue, are "due": the admin's panel and the client's reminder. */
    public const DUE_WITHIN_DAYS = 30;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ContractType::class,
            'starts_on' => 'date',
            'renews_on' => 'date',
            'yearly_fee_cents' => 'integer',
            'renewal_notified_for' => 'date',
        ];
    }

    public function isYearly(): bool
    {
        return $this->type === ContractType::Yearly;
    }

    public function hasFee(): bool
    {
        return $this->isYearly() && $this->yearly_fee_cents > 0 && $this->fee_property_id !== null;
    }

    /** The manager's today, Beirut time. */
    public static function today(): CarbonInterface
    {
        return now('Asia/Beirut')->startOfDay();
    }

    /** Renews within DUE_WITHIN_DAYS days, or already should have. */
    public function isDue(): bool
    {
        return $this->isYearly() && $this->renews_on !== null
            && $this->renews_on->toDateString() <= self::today()->addDays(self::DUE_WITHIN_DAYS)->toDateString();
    }

    public function isOverdue(): bool
    {
        return $this->isYearly() && $this->renews_on !== null
            && $this->renews_on->toDateString() < self::today()->toDateString();
    }

    /**
     * @param  Builder<Contract>  $query
     */
    #[Scope]
    protected function due(Builder $query): void
    {
        $query->where('type', ContractType::Yearly->value)
            ->whereNotNull('renews_on')
            ->whereDate('renews_on', '<=', self::today()->addDays(self::DUE_WITHIN_DAYS)->toDateString());
    }

    /**
     * Charge one year's fee to the fee property: an expense on that property, dated $date, for the
     * year that starts then. The client is notified like for any new expense.
     */
    public function chargeFee(CarbonInterface $date): ?Expense
    {
        if (! $this->hasFee()) {
            return null;
        }

        $expense = DB::transaction(function () use ($date): Expense {
            $expense = new Expense([
                'property_id' => $this->fee_property_id,
                'title' => __('Yearly fee :from – :to', [
                    'from' => $date->format('Y'),
                    'to' => $date->copy()->addYear()->format('Y'),
                ]),
                'amount_cents' => $this->yearly_fee_cents,
                'split_mode' => SplitMode::Manual,
                'expense_date' => $date->toDateString(),
            ]);
            $expense->contract_id = $this->id;
            $expense->save();
            $expense->chargeManually([$this->fee_property_id => $this->yearly_fee_cents]);

            return $expense;
        });

        NewExpense::sendFor($expense);

        return $expense;
    }

    /**
     * The client renewed: the next year's fee is charged on the renewal date, and the renewal date
     * moves one year on (a new reminder will go out for it).
     */
    public function renew(): void
    {
        if (! $this->isYearly() || $this->renews_on === null) {
            return;
        }

        $renewedOn = $this->renews_on->copy();

        DB::transaction(function () use ($renewedOn): void {
            $this->forceFill([
                'renews_on' => $renewedOn->copy()->addYear(),
                'renewal_notified_for' => null,
            ])->save();
        });

        $this->chargeFee($renewedOn);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function feeProperty(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'fee_property_id');
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function feeExpenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
