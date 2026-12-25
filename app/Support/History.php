<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** A property's history (charges and payments): helpers shared by the admin and client property pages. */
final class History
{
    /**
     * Charges and payments ('date', 'created'), newest first. Within a day the order is the account statement's,
     * reversed, so that both show the same running balance.
     *
     * @param  Collection<int, array<string, mixed>>  $charges
     * @param  Collection<int, array<string, mixed>>  $payments
     * @return Collection<int, array<string, mixed>>
     */
    public static function newestFirst(Collection $charges, Collection $payments): Collection
    {
        return $charges->toBase()->concat($payments)->sortBy([['date', 'asc'], ['created', 'asc']])->reverse()->values();
    }

    /**
     * Each row (newest first, 'cents' + for a charge, − for a payment) with the property's balance
     * just after it, as 'after' ("Balance after" in the desktop table).
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    public static function withBalanceAfter(Collection $rows): Collection
    {
        $balance = 0;

        return $rows->reverse()
            ->map(function (array $row) use (&$balance): array {
                $balance += $row['cents'];

                return $row + ['after' => $balance];
            })
            ->reverse()
            ->values();
    }
}
