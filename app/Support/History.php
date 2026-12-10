<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** An apartment's history (charges and payments): helpers shared by the admin and owner apartment pages. */
final class History
{
    /**
     * Each row (newest first, 'cents' + for a charge, − for a payment) with the apartment's balance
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
