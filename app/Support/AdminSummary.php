<?php

namespace App\Support;

use App\Models\Apartment;
use App\Models\Payment;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The admin home's summary figures:
 * - outstanding: what apartments owe across all buildings. A credit does not reduce what others owe.
 * - collected this month: payments dated in the current month, the month as it is in Beirut.
 * - apartments owing: how many of all apartments have a balance above zero.
 * Also each building's amount due, for the status chip on its card.
 */
final class AdminSummary
{
    public const TIMEZONE = 'Asia/Beirut';

    /**
     * @param  array<int, int>  $dueByBuilding  building id => cents owed (buildings with nothing owed are absent)
     */
    private function __construct(
        public readonly int $outstandingCents,
        public readonly int $collectedThisMonthCents,
        public readonly int $apartmentsOwing,
        public readonly int $apartmentsTotal,
        public readonly CarbonImmutable $month,
        private readonly array $dueByBuilding,
    ) {}

    public static function make(?DateTimeInterface $now = null): self
    {
        $month = CarbonImmutable::instance($now ?? now())->setTimezone(self::TIMEZONE)->startOfMonth();

        $owed = Apartment::query()
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->get(['id', 'building_id'])
            ->map(fn (Apartment $apartment): array => [$apartment->building_id, $apartment->balanceCents()]);

        $owing = $owed->filter(fn (array $row): bool => $row[1] > 0);

        $dueByBuilding = [];
        foreach ($owing as [$buildingId, $cents]) {
            $dueByBuilding[$buildingId] = ($dueByBuilding[$buildingId] ?? 0) + $cents;
        }

        // Payment dates have no time: compare whole dates, half-open, so it works the same on SQLite and MySQL.
        $collected = (int) Payment::query()
            ->where('payment_date', '>=', $month->toDateString())
            ->where('payment_date', '<', $month->addMonth()->toDateString())
            ->sum('amount_cents');

        return new self(
            outstandingCents: array_sum($dueByBuilding),
            collectedThisMonthCents: $collected,
            apartmentsOwing: $owing->count(),
            apartmentsTotal: $owed->count(),
            month: $month,
            dueByBuilding: $dueByBuilding,
        );
    }

    /**
     * Cents owed by the apartments of one building; 0 when all are settled or in credit.
     */
    public function dueFor(int $buildingId): int
    {
        return $this->dueByBuilding[$buildingId] ?? 0;
    }
}
