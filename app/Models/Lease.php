<?php

namespace App\Models;

use App\Enums\OptionList;
use App\Models\Concerns\HasAttachments;
use App\Support\Money;
use App\Support\Options;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A lease: a client's property (a unit or a standalone property) rented out by the company to a tenant.
 * The rent is set per lease year (year 1 $2,400, year 2 $3,000: the whole year's rent) and paid in
 * installments every 1, 3, 6 or 12 months, each due at the start of its period. A renewal is a new lease
 * pointing at this one (previous_lease_id): this one, its schedule and its payments stay as they are.
 *
 * @property int $id
 * @property int $property_id
 * @property int $tenant_id
 * @property int|null $previous_lease_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property Carbon|null $signed_on
 * @property Carbon $renews_on
 * @property int $frequency_months
 * @property string|null $notes
 * @property Carbon|null $renewal_60_notified_for
 * @property Carbon|null $renewal_30_notified_for
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['property_id', 'tenant_id', 'previous_lease_id', 'starts_on', 'ends_on', 'signed_on', 'renews_on', 'frequency_months', 'notes'])]
class Lease extends Model
{
    use HasAttachments;

    /** Every 1, 3, 6 or 12 months. */
    public const FREQUENCIES = [1, 3, 6, 12];

    /** An unpaid installment due within this many days is "due soon": the tenant's reminder and the admin's panel. */
    public const DUE_SOON_DAYS = 7;

    /** The tenant is reminded of the renewal this many days before it, once each. */
    public const RENEWAL_NOTICE_DAYS = [60, 30];

    /** The longest lease, in years: it bounds the schedule (at most 120 monthly installments). */
    public const MAX_YEARS = 10;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'signed_on' => 'date',
            'renews_on' => 'date',
            'frequency_months' => 'integer',
            'renewal_60_notified_for' => 'date',
            'renewal_30_notified_for' => 'date',
        ];
    }

    /** The manager's today, Beirut time. */
    public static function today(): CarbonInterface
    {
        return Contract::today();
    }

    /**
     * How many lease years run from $start to $end (a started year counts): 1 Jan 2026 – 31 Dec 2027 is 2.
     */
    public static function yearCount(CarbonInterface $start, CarbonInterface $end): int
    {
        $years = 0;

        while ($years < self::MAX_YEARS + 1 && $start->copy()->addYearsNoOverflow($years)->lte($end)) {
            $years++;
        }

        return $years;
    }

    /**
     * The rent installments of a lease, from its dates, frequency and rent per lease year:
     * - periods of $frequency months from the start, the last one cut at the end date; each due on its first day;
     * - an installment belongs to the lease year it starts in, and costs that year's rent × months / 12
     *   (a period cut short costs its share by days);
     * - each amount is rounded to the cent and the cents left over go to the last installment of its year, so a
     *   full year's installments always add up to exactly that year's rent.
     *
     * @param  array<int, int>  $rents  year number (1, 2, ...) => that year's rent in cents
     * @return list<array{sequence: int, year: int, period_from: string, period_to: string, due_on: string, amount_cents: int}>
     */
    public static function schedule(CarbonInterface $start, CarbonInterface $end, int $frequency, array $rents): array
    {
        $start = CarbonImmutable::instance($start)->startOfDay();
        $end = CarbonImmutable::instance($end)->startOfDay();
        $rows = [];
        $exact = [];

        for ($k = 0; ; $k++) {
            $from = $start->addMonthsNoOverflow($k * $frequency);
            if ($from->gt($end) || $k > 12 * self::MAX_YEARS) {
                break;
            }

            $fullTo = $start->addMonthsNoOverflow(($k + 1) * $frequency)->subDay();
            $to = $fullTo->min($end);
            $year = intdiv($k * $frequency, 12) + 1;
            // A year without its own rent (never from the form) costs what the last one set does.
            $rent = $rents[$year] ?? ($rents === [] ? 0 : $rents[max(array_keys($rents))]);

            // A full period costs rent × months / 12; one cut short, its share by days.
            $amount = $rent * $frequency / 12;
            if ($to->lt($fullTo)) {
                $amount *= ($from->diffInDays($to) + 1) / ($from->diffInDays($fullTo) + 1);
            }

            $exact[] = $amount;
            $rows[] = [
                'sequence' => $k + 1,
                'year' => $year,
                'period_from' => $from->toDateString(),
                'period_to' => $to->toDateString(),
                'due_on' => $from->toDateString(),
                'amount_cents' => (int) round($amount),
            ];
        }

        // Leftover cents of each year to its last installment.
        foreach (array_unique(array_column($rows, 'year')) as $year) {
            $keys = array_keys(array_filter($rows, fn (array $row): bool => $row['year'] === $year));
            $target = (int) round(array_sum(array_intersect_key($exact, array_flip($keys))));
            $rounded = array_sum(array_map(fn (int $key): int => $rows[$key]['amount_cents'], $keys));
            $rows[end($keys)]['amount_cents'] += $target - $rounded;
        }

        return $rows;
    }

    /**
     * Replace the schedule with a new one from the lease's terms. Only while nothing has been paid: once a
     * payment is recorded the schedule is fixed.
     */
    public function generateInstallments(): void
    {
        abort_if($this->hasPayments(), 409);

        DB::transaction(function (): void {
            $this->installments()->delete();

            $rents = $this->rents()->pluck('rent_cents', 'year_number')->map(fn ($cents) => (int) $cents)->all();

            $now = now();
            $rows = array_map(fn (array $row): array => [
                'lease_id' => $this->id,
                'sequence' => $row['sequence'],
                'period_from' => $row['period_from'],
                'period_to' => $row['period_to'],
                'due_on' => $row['due_on'],
                'amount_cents' => $row['amount_cents'],
                'created_at' => $now,
                'updated_at' => $now,
            ], self::schedule($this->starts_on, $this->ends_on, $this->frequency_months, $rents));

            foreach (array_chunk($rows, 100) as $chunk) {
                RentInstallment::insert($chunk);
            }
        });
    }

    /**
     * Save the rent of each lease year (year number => cents), dropping years the lease no longer has.
     *
     * @param  array<int, int>  $rents
     */
    public function saveRents(array $rents): void
    {
        $this->rents()->whereNotIn('year_number', array_keys($rents))->delete();

        foreach ($rents as $year => $cents) {
            $this->rents()->updateOrCreate(['year_number' => $year], ['rent_cents' => $cents]);
        }
    }

    public function hasPayments(): bool
    {
        return $this->payments()->exists();
    }

    /** Renewed: a later lease continues this one. */
    public function isRenewed(): bool
    {
        return $this->relationLoaded('nextLease') ? $this->nextLease !== null : $this->nextLease()->exists();
    }

    /** upcoming, active, ended or renewed. */
    public function status(): string
    {
        $today = self::today()->toDateString();

        return match (true) {
            $this->isRenewed() => 'renewed',
            $this->ends_on->toDateString() < $today => 'ended',
            $this->starts_on->toDateString() > $today => 'upcoming',
            default => 'active',
        };
    }

    /** Its renewal is within 60 days (or past) and it has not been renewed. */
    public function renewalIsDue(): bool
    {
        return ! $this->isRenewed()
            && $this->renews_on->toDateString() <= self::today()->addDays(max(self::RENEWAL_NOTICE_DAYS))->toDateString();
    }

    /** Days until the renewal date (negative once it has passed). */
    public function daysToRenewal(): int
    {
        // Dates only: today is midnight in Beirut and the column midnight UTC, a few hours apart.
        return (int) CarbonImmutable::parse(self::today()->toDateString())->diffInDays($this->renews_on->toDateString(), false);
    }

    /** The rent of each lease year, in cents: [1 => 240000, 2 => 300000]. Needs the rents (loaded or not). */
    public function rentByYear(): array
    {
        return $this->rents->sortBy('year_number')->mapWithKeys(fn (LeaseRent $r) => [$r->year_number => $r->rent_cents])->all();
    }

    /**
     * The earliest installment not fully paid, or null when all are paid. Needs installments with
     * withSum('payments', 'amount_cents') for no extra queries.
     */
    public function nextDueInstallment(): ?RentInstallment
    {
        return $this->installments->sortBy('sequence')->first(fn (RentInstallment $i) => $i->remainingCents() > 0);
    }

    /** What is past due and unpaid, in cents. Needs installments as for nextDueInstallment(). */
    public function overdueCents(): int
    {
        return $this->installments->filter(fn (RentInstallment $i) => $i->isOverdue())->sum(fn (RentInstallment $i) => $i->remainingCents());
    }

    /** The oldest late installment; its due date is what a reminder of several names. Needs the same as overdueCents(). */
    public function oldestOverdue(): ?RentInstallment
    {
        return $this->installments->sortBy('sequence')->first(fn (RentInstallment $i) => $i->isOverdue());
    }

    public function overdueCount(): int
    {
        return $this->installments->filter(fn (RentInstallment $i) => $i->isOverdue())->count();
    }

    /** "Every month", "Every 3 months", ... */
    public static function frequencyLabel(int $months, ?string $variant = null): string
    {
        return Options::label(
            OptionList::RentFrequency,
            (string) $months,
            $months === 1 ? __('Every month') : __('Every :count months', ['count' => $months]),
            $variant,
        );
    }

    /** "Year 1 $2,400 · Year 2 $3,000": the rent of each lease year, compact. Needs the rents. */
    public function rentSummary(): string
    {
        $rents = $this->rentByYear();

        if (count(array_unique($rents)) === 1) {
            return __(':amount a year', ['amount' => Money::compact((int) reset($rents))]);
        }

        return collect($rents)->map(fn (int $cents, int $year) => __('Year :year', ['year' => $year]).' '.Money::compact($cents))->implode(' · ');
    }

    /**
     * Leases nobody has renewed: the last of each chain.
     *
     * @param  Builder<Lease>  $query
     */
    #[Scope]
    protected function notRenewed(Builder $query): void
    {
        $query->whereDoesntHave('nextLease');
    }

    /** Running today, renewed for later or not: the Dashboard's "Active leases" and the Rentals list. */
    #[Scope]
    protected function running(Builder $query): void
    {
        $today = self::today()->toDateString();

        $query->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today);
    }

    /** Signed, but starting after today. */
    #[Scope]
    protected function upcoming(Builder $query): void
    {
        $query->whereDate('starts_on', '>', self::today()->toDateString());
    }

    /**
     * Not renewed and not over yet: those a tenant can still see the property of.
     *
     * @param  Builder<Lease>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->notRenewed()->whereDate('ends_on', '>=', self::today()->toDateString());
    }

    /**
     * Not renewed and renewing within 60 days, or already past the renewal date.
     *
     * @param  Builder<Lease>  $query
     */
    #[Scope]
    protected function renewalDue(Builder $query): void
    {
        $query->notRenewed()->whereDate('renews_on', '<=', self::today()->addDays(max(self::RENEWAL_NOTICE_DAYS))->toDateString());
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
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function previousLease(): BelongsTo
    {
        return $this->belongsTo(Lease::class, 'previous_lease_id');
    }

    /**
     * @return HasOne<Lease, $this>
     */
    public function nextLease(): HasOne
    {
        return $this->hasOne(Lease::class, 'previous_lease_id');
    }

    /**
     * @return HasMany<LeaseRent, $this>
     */
    public function rents(): HasMany
    {
        return $this->hasMany(LeaseRent::class)->orderBy('year_number');
    }

    /**
     * @return HasMany<RentInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(RentInstallment::class)->orderBy('sequence');
    }

    /**
     * @return HasMany<RentPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(RentPayment::class);
    }
}
