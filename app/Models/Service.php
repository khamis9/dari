<?php

namespace App\Models;

use App\Enums\ServiceFrequency;
use App\Enums\ServiceStatus;
use App\Enums\ServiceSubtype;
use App\Enums\ServiceType;
use App\Models\Concerns\HasAttachments;
use App\Notifications\Admin\FollowUpDue;
use App\Notifications\NewExpense;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Something the company does for a property, or for a client without one: one-time, on a schedule or on
 * request. Each time is a ServiceItem; the open one holds the next date. Recording it opens the next.
 * Seen by admins only.
 *
 * @property int $id
 * @property int|null $property_id
 * @property int|null $client_id Only when it is not for a property.
 * @property ServiceType $type Follows from the sub-type.
 * @property ServiceSubtype $subtype
 * @property string|null $title
 * @property ServiceFrequency $frequency
 * @property Carbon|null $anchor_on The date the schedule is counted from.
 * @property ServiceStatus $status
 * @property int|null $cost_cents The usual cost each time, USD integer cents.
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['property_id', 'client_id', 'subtype', 'title', 'frequency', 'status', 'cost_cents', 'notes'])]
class Service extends Model
{
    use HasAttachments;

    /** An open item due within this many days (or overdue) is "due": the admin home, the lists and the first reminder. */
    public const DUE_SOON_DAYS = 7;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'planned'];

    protected static function booted(): void
    {
        static::saving(function (Service $service): void {
            $service->type = $service->subtype->type();
        });

        // Cancelled or completed: nothing falls due any more.
        static::updated(function (Service $service): void {
            if ($service->wasChanged('status') && ! $service->status->isActive()) {
                $service->items()->open()->get()->each(fn (ServiceItem $item) => FollowUpDue::forgetFor($item));
            }
        });

        // One by one: their documents and notifications go too.
        static::deleting(fn (Service $service) => $service->items()->get()->each->delete());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ServiceType::class,
            'subtype' => ServiceSubtype::class,
            'frequency' => ServiceFrequency::class,
            'anchor_on' => 'date',
            'status' => ServiceStatus::class,
            'cost_cents' => 'integer',
        ];
    }

    /** Its own title, or else the sub-type's name: "Municipality fees". */
    public function displayTitle(): string
    {
        return filled($this->title) ? $this->title : $this->subtype->label();
    }

    /** The client it is for: the property's owner, or the client chosen. None for a building. */
    public function forClient(): ?User
    {
        return $this->property_id !== null ? $this->property->owner : $this->client;
    }

    /** "Sahat Residence · Apartment 3B", or the client's name. */
    public function placeLabel(): string
    {
        return $this->property_id !== null ? MaintenanceRequest::placeLabel($this->property) : (string) $this->client?->name;
    }

    /**
     * What its cost can be charged to: the property, or any of the client's when it is not for one.
     *
     * @return Builder<Property>
     */
    public function chargeableProperties(): Builder
    {
        return $this->property_id !== null
            ? Property::query()->whereKey($this->property_id)
            : Property::query()->where('owner_id', $this->client_id);
    }

    /**
     * Set the date of the open item, as typed in the form. A one-time service always has an open item (with or
     * without a date) until it is done; an on-request one only when a date is set. Changing the date restarts
     * the schedule from it, and its reminders.
     */
    public function planNext(?string $date): void
    {
        DB::transaction(function () use ($date): void {
            $item = $this->items()->open()->lockForUpdate()->first();

            if ($date === null && ($this->frequency === ServiceFrequency::OnRequest || ! $this->status->isActive())) {
                // With documents it stays, without a date, so they are not lost.
                $item?->attachments()->exists() ? $item->update(['due_on' => null]) : $item?->delete();

                return;
            }

            if ($item !== null && $item->due_on?->toDateString() === $date) {
                return;
            }

            $item ??= new ServiceItem(['service_id' => $this->id]);
            $item->fill(['due_on' => $date]);
            $item->due_soon_notified_at = null;
            $item->due_notified_at = null;
            $item->save();

            $this->forceFill(['anchor_on' => $date])->save();
        });

        $this->unsetRelation('openItem');
    }

    /** The date suggested for the next item, once the one due on $due is recorded. */
    public function nextDateAfter(?CarbonImmutable $due): ?CarbonImmutable
    {
        return $due === null ? null : $this->frequency->nextDate($this->anchor_on ?? $due, $due);
    }

    /**
     * Record that it was done (or paid): the open item $itemId, or with null a new one (on request). The next item
     * is opened on $nextOn; a one-time service is completed. With $charge, the amount is charged to that
     * property in full. Null when the item was recorded already (the form sent twice): nothing changes.
     *
     * @param  array{done_on: string, amount_cents: ?int, notes: ?string}  $data
     */
    public function record(?int $itemId, array $data, ?string $nextOn = null, ?Property $charge = null): ?ServiceItem
    {
        $item = DB::transaction(function () use ($itemId, $data, $nextOn, $charge): ?ServiceItem {
            // One at a time: the second of two identical requests finds the item done.
            $current = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            $item = match (true) {
                ! $current->status->isActive() => null,
                $itemId !== null => $this->items()->open()->whereKey($itemId)->first(),
                $this->frequency === ServiceFrequency::OnRequest => new ServiceItem(['service_id' => $this->id]),
                default => null,
            };

            if ($item === null) {
                return null;
            }

            $item->fill($data);
            $item->recorded_by_id = Auth::user()?->id;
            $item->save();

            if ($this->frequency === ServiceFrequency::OneTime) {
                $this->update(['status' => ServiceStatus::Completed]);
            } else {
                $this->update(['status' => ServiceStatus::Planned]);
                $this->openNext($nextOn, $item);
            }

            if ($charge !== null) {
                $item->setRelation('service', $this)->chargeInFull($charge);
            }

            return $item;
        });

        $this->unsetRelation('openItem');

        if ($item?->expense_id !== null) {
            NewExpense::sendFor($item->expense);
        }

        return $item;
    }

    /** The next item. The schedule keeps its anchor unless another date than the suggested one was typed. */
    private function openNext(?string $nextOn, ServiceItem $recorded): void
    {
        if ($nextOn === null || $this->items()->open()->exists()) {
            return;
        }

        $suggested = $this->nextDateAfter($recorded->due_on === null ? null : CarbonImmutable::instance($recorded->due_on));

        $this->items()->create(['due_on' => $nextOn]);

        if ($suggested?->toDateString() !== $nextOn) {
            $this->forceFill(['anchor_on' => $nextOn])->save();
        }
    }

    /** Charged items are part of the client's balance: the service then stays (it can be cancelled). */
    public function hasCharges(): bool
    {
        return $this->items()->whereNotNull('expense_id')->exists();
    }

    /**
     * @param  Builder<Service>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', ServiceStatus::active());
    }

    /**
     * Active with an open item overdue or due within DUE_SOON_DAYS days.
     *
     * @param  Builder<Service>  $query
     */
    #[Scope]
    protected function due(Builder $query): void
    {
        $query->active()->whereHas('items', fn (Builder $items) => $items->whereNull('done_on')
            ->whereDate('due_on', '<=', self::dueLimit()));
    }

    /**
     * For the lists on a property's or client's page: those still going on first, each by its next date.
     *
     * @param  Builder<Service>  $query
     */
    #[Scope]
    protected function inOrder(Builder $query): void
    {
        $next = ServiceItem::query()->selectRaw('min(due_on)')->whereColumn('service_id', 'services.id')->whereNull('done_on');

        $query->orderByRaw('case when status in (?, ?) then 0 else 1 end', array_map(fn (ServiceStatus $s) => $s->value, ServiceStatus::active()))
            // Without a date last.
            ->orderByRaw('case when exists (select 1 from service_items i where i.service_id = services.id and i.done_on is null and i.due_on is not null) then 0 else 1 end')
            ->orderBy($next)
            ->orderByDesc('id');
    }

    public static function dueLimit(): string
    {
        return Contract::today()->addDays(self::DUE_SOON_DAYS)->toDateString();
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * @return HasMany<ServiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceItem::class);
    }

    /**
     * The one still to be done, with the next date.
     *
     * @return HasOne<ServiceItem, $this>
     */
    public function openItem(): HasOne
    {
        return $this->hasOne(ServiceItem::class)->whereNull('done_on');
    }
}
