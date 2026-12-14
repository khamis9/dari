<?php

namespace App\Models;

use App\Enums\ServiceFrequency;
use App\Enums\ServiceStatus;
use App\Enums\SplitMode;
use App\Models\Concerns\HasAttachments;
use App\Notifications\Admin\FollowUpDue;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * One time a service is done: a follow-up payment, a monthly cleaning invoice, a pest control visit. Open
 * until it is recorded as done (done_on; "paid" for a follow-up payment). Its amount can be charged once, as an
 * expense (expense_id).
 *
 * @property int $id
 * @property int $service_id
 * @property Carbon|null $due_on
 * @property Carbon|null $done_on
 * @property int|null $amount_cents USD, integer cents. Set when it is recorded.
 * @property string|null $notes
 * @property int|null $recorded_by_id
 * @property int|null $expense_id
 * @property Carbon|null $due_soon_notified_at
 * @property Carbon|null $due_notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['service_id', 'due_on', 'done_on', 'amount_cents', 'notes'])]
class ServiceItem extends Model
{
    use HasAttachments;

    protected static function booted(): void
    {
        // Done or deleted: its reminders no longer hold.
        static::saved(function (ServiceItem $item): void {
            if ($item->done_on !== null && $item->wasChanged('done_on')) {
                FollowUpDue::forgetFor($item);
            }
        });
        static::deleting(fn (ServiceItem $item) => FollowUpDue::forgetFor($item));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'done_on' => 'date',
            'amount_cents' => 'integer',
            'due_soon_notified_at' => 'datetime',
            'due_notified_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->done_on === null;
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_on !== null && $this->due_on->toDateString() < Contract::today()->toDateString();
    }

    /** Overdue, or due within Service::DUE_SOON_DAYS days. */
    public function isDue(): bool
    {
        return $this->isOpen() && $this->due_on !== null && $this->due_on->toDateString() <= Service::dueLimit();
    }

    /** Its amount, or the service's usual cost until it is recorded. */
    public function expectedCents(): ?int
    {
        return $this->amount_cents ?? ($this->isOpen() ? $this->service->cost_cents : null);
    }

    /** Recorded with an amount that was not charged yet. */
    public function canBeCharged(): bool
    {
        return ! $this->isOpen() && $this->amount_cents > 0 && $this->expense_id === null;
    }

    /**
     * Charge the whole amount to one property (a unit or a standalone one), as an expense dated when it was done.
     * A building's is split instead, from the expense form. Call inside a transaction.
     */
    public function chargeInFull(Property $property): Expense
    {
        if (! $this->canBeCharged() || $property->isBuilding() || ! $this->service->chargeableProperties()->whereKey($property->id)->exists()) {
            throw new InvalidArgumentException('This item cannot be charged to this property.');
        }

        $expense = Expense::create([
            'property_id' => $property->id,
            'title' => $this->service->displayTitle(),
            'amount_cents' => $this->amount_cents,
            'split_mode' => SplitMode::Manual,
            'expense_date' => $this->done_on->toDateString(),
        ]);
        $expense->chargeManually([$property->id => $this->amount_cents]);
        $this->expense()->associate($expense)->save();

        return $expense;
    }

    /**
     * Remove what was recorded, when it was a mistake. A one-time service is then planned again for the same
     * date; otherwise the item just goes. Never once it was charged: its expense is deleted first.
     */
    public function removeRecord(): void
    {
        DB::transaction(function (): void {
            $service = Service::query()->lockForUpdate()->findOrFail($this->service_id);
            $due = $this->due_on?->toDateString();

            abort_if($this->fresh()?->expense_id !== null, 409);
            $this->delete();

            if ($service->frequency === ServiceFrequency::OneTime && ! $service->items()->exists()) {
                $service->update(['status' => ServiceStatus::Planned]);
                $service->items()->create(['due_on' => $due]);
            }
        });
    }

    /**
     * @param  Builder<ServiceItem>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('done_on');
    }

    /**
     * Open, overdue or due within Service::DUE_SOON_DAYS days, of a service still active.
     *
     * @param  Builder<ServiceItem>  $query
     */
    #[Scope]
    protected function due(Builder $query): void
    {
        $query->whereNull('done_on')
            ->whereDate('due_on', '<=', Service::dueLimit())
            ->whereHas('service', fn (Builder $service) => $service->whereIn('status', ServiceStatus::active()));
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
}
