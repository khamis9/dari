<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\Property;
use App\Models\RentInstallment;
use App\Models\RentPayment;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The admin home's summary figures:
 * - outstanding: what properties owe, all of them. A credit does not reduce what others owe. Rent is not part
 *   of it: what tenants are late with is overdueRent.
 * - collected this month: client payments and rent dated in the current month, the month as it is in Beirut
 *   (the same figure as on the Dashboard).
 * - properties owing: how many units and standalone properties have a balance above zero.
 * Also what each card of the property grid is owed (a building: its units together), for its chip.
 */
final class AdminSummary
{
    public const TIMEZONE = 'Asia/Beirut';

    /**
     * @param  array<int, int>  $dueByProperty  building or standalone property id => cents owed (nothing owed: absent)
     */
    private function __construct(
        public readonly int $outstandingCents,
        public readonly int $overdueRentCents,
        public readonly int $collectedThisMonthCents,
        public readonly int $propertiesOwing,
        public readonly int $propertiesTotal,
        public readonly CarbonImmutable $month,
        private readonly array $dueByProperty,
    ) {}

    public static function make(?DateTimeInterface $now = null): self
    {
        $month = CarbonImmutable::instance($now ?? now())->setTimezone(self::TIMEZONE)->startOfMonth();

        // Each unit counts for its building's card; a standalone property for its own.
        $owed = Property::query()
            ->chargeable()
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->get(['id', 'building_id'])
            ->map(fn (Property $property): array => [$property->building_id ?? $property->id, $property->balanceCents()]);

        $owing = $owed->filter(fn (array $row): bool => $row[1] > 0);

        $dueByProperty = [];
        foreach ($owing as [$cardId, $cents]) {
            $dueByProperty[$cardId] = ($dueByProperty[$cardId] ?? 0) + $cents;
        }

        // Payment dates have no time: compare whole dates, half-open, so it works the same on SQLite and MySQL.
        [$from, $before] = [$month->toDateString(), $month->addMonth()->toDateString()];
        $collected = (int) Payment::query()->where('payment_date', '>=', $from)->where('payment_date', '<', $before)->sum('amount_cents')
            + (int) RentPayment::query()->where('payment_date', '>=', $from)->where('payment_date', '<', $before)->sum('amount_cents');

        return new self(
            outstandingCents: array_sum($dueByProperty),
            overdueRentCents: (int) RentInstallment::query()->overdue()->withSum('payments', 'amount_cents')->get()
                ->sum(fn (RentInstallment $installment): int => $installment->remainingCents()),
            collectedThisMonthCents: $collected,
            propertiesOwing: $owing->count(),
            propertiesTotal: $owed->count(),
            month: $month,
            dueByProperty: $dueByProperty,
        );
    }

    /**
     * Cents owed on one card of the grid (a building's units together, or a standalone property);
     * 0 when all are settled or in credit.
     */
    public function dueFor(int $propertyId): int
    {
        return $this->dueByProperty[$propertyId] ?? 0;
    }
}
