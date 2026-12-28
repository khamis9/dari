<?php

namespace App\Support;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The buildings an owners' union responsible looks after, as they see them on their home and admins on their page:
 * each with its number of units and, only where they may see the accounts, what its units owe.
 */
final class Portfolio
{
    /**
     * @param  Collection<int, Property>  $buildings
     * @param  array<int, int>  $dueCents  Building id => what its units owe; no entry when the accounts are hidden.
     */
    private function __construct(
        public readonly User $person,
        public readonly Collection $buildings,
        private readonly array $dueCents,
    ) {}

    public static function of(User $person): self
    {
        $buildings = $person->responsibleBuildings()->withCount('units')->orderBy('name')->get();
        $open = $buildings->filter(fn (Property $building): bool => $building->showsAccountsTo($person));

        // Nothing about money is read for a building whose accounts are hidden.
        $units = $open->isEmpty() ? collect() : Property::query()
            ->whereIn('building_id', $open->modelKeys())
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->get(['id', 'building_id'])
            ->groupBy('building_id');

        $due = [];
        foreach ($open as $building) {
            $due[$building->id] = Property::dueCents($units->get($building->id, collect()));
        }

        return new self($person, $buildings, $due);
    }

    public function unitsCount(): int
    {
        return (int) $this->buildings->sum('units_count');
    }

    /** What the building's units owe, or null when its accounts are hidden. */
    public function dueFor(Property $building): ?int
    {
        return $this->dueCents[$building->id] ?? null;
    }
}
