<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * One rent installment of a lease: the rent for one period, due on the period's first day. Paid by one or
 * more rent payments (partial payments are allowed, never more than what is left).
 *
 * @property int $id
 * @property int $lease_id
 * @property int $sequence
 * @property Carbon $period_from
 * @property Carbon $period_to
 * @property Carbon $due_on
 * @property int $amount_cents
 * @property Carbon|null $due_soon_notified_at
 * @property Carbon|null $overdue_notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['lease_id', 'sequence', 'period_from', 'period_to', 'due_on', 'amount_cents'])]
class RentInstallment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'period_from' => 'date',
            'period_to' => 'date',
            'due_on' => 'date',
            'amount_cents' => 'integer',
            'due_soon_notified_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
        ];
    }

    /**
     * Paid so far, in cents. Uses withSum('payments', 'amount_cents') when it was loaded.
     */
    public function paidCents(): int
    {
        return (int) (array_key_exists('payments_sum_amount_cents', $this->attributes)
            ? $this->attributes['payments_sum_amount_cents']
            : $this->payments()->sum('amount_cents'));
    }

    public function remainingCents(): int
    {
        return max(0, $this->amount_cents - $this->paidCents());
    }

    public function isPaid(): bool
    {
        return $this->remainingCents() === 0;
    }

    /** Unpaid (in full or in part) after its due date. */
    public function isOverdue(): bool
    {
        return ! $this->isPaid() && $this->due_on->toDateString() < Lease::today()->toDateString();
    }

    /** Unpaid and due today or within Lease::DUE_SOON_DAYS days. */
    public function isDueSoon(): bool
    {
        $due = $this->due_on->toDateString();

        return ! $this->isPaid()
            && $due >= Lease::today()->toDateString()
            && $due <= Lease::today()->addDays(Lease::DUE_SOON_DAYS)->toDateString();
    }

    /** paid, overdue, due_soon, partial or upcoming. */
    public function status(): string
    {
        return match (true) {
            $this->isPaid() => 'paid',
            $this->isOverdue() => 'overdue',
            $this->isDueSoon() => 'due_soon',
            $this->paidCents() > 0 => 'partial',
            default => 'upcoming',
        };
    }

    /**
     * Not fully paid: its amount is more than the payments against it (one subquery, any database).
     *
     * @param  Builder<RentInstallment>  $query
     */
    #[Scope]
    protected function unpaid(Builder $query): void
    {
        $query->where('rent_installments.amount_cents', '>', function (QueryBuilder $sum): void {
            $sum->from('rent_payments')
                ->selectRaw('coalesce(sum(rent_payments.amount_cents), 0)')
                ->whereColumn('rent_payments.rent_installment_id', 'rent_installments.id');
        });
    }

    /**
     * Unpaid and past due.
     *
     * @param  Builder<RentInstallment>  $query
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->unpaid()->whereDate('due_on', '<', Lease::today()->toDateString());
    }

    /**
     * Unpaid and due today or within Lease::DUE_SOON_DAYS days.
     *
     * @param  Builder<RentInstallment>  $query
     */
    #[Scope]
    protected function dueSoon(Builder $query): void
    {
        $query->unpaid()
            ->whereDate('due_on', '>=', Lease::today()->toDateString())
            ->whereDate('due_on', '<=', Lease::today()->addDays(Lease::DUE_SOON_DAYS)->toDateString());
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * @return HasMany<RentPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(RentPayment::class);
    }
}
