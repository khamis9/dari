<?php

use App\Enums\Role;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use App\Support\Search;
use Livewire\Attributes\Computed;
use Livewire\Component;

/*
| The admin's global search: clients, properties (buildings and standalone ones), units, tenants and leases, grouped
| by type, as you type. On the admin home (phones and desktop) and at the top of the other admin pages
| on desktop.
*/
new class extends Component {
    /** Rows shown per group. */
    public const LIMIT = 5;

    public string $query = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    /**
     * The groups that matched, each with up to LIMIT rows and whether there are more.
     *
     * @return list<array{key: string, label: string, more: bool, rows: list<array{url: string, title: string, detail: string, icon: string}>}>
     */
    #[Computed]
    public function groups(): array
    {
        $this->authorize('viewAny', User::class);

        if (Search::clean($this->query) === '') {
            return [];
        }

        $clients = User::where('role', Role::Client)
            ->tap(fn ($q) => Search::clients($q, $this->query))
            ->orderBy('name')->limit(self::LIMIT + 1)->get();

        $properties = Property::query()
            ->topLevel()
            ->tap(fn ($q) => Search::topLevelProperties($q, $this->query))
            ->withCount('units')
            ->with('owner:id,name')
            ->orderBy('name')->limit(self::LIMIT + 1)->get();

        $units = Property::query()
            ->whereNotNull('building_id')
            ->tap(fn ($q) => Search::units($q, $this->query))
            ->with('building:id,name', 'owner:id,name')
            ->orderBy('building_id')->orderBy('name')->limit(self::LIMIT + 1)->get();

        $tenants = User::where('role', Role::Tenant)
            ->tap(fn ($q) => Search::tenants($q, $this->query))
            ->orderBy('name')->limit(self::LIMIT + 1)->get();

        $leases = Lease::query()
            ->tap(fn ($q) => Search::leases($q, $this->query))
            ->with('tenant:id,name', 'property:id,type,building_id,name', 'property.building:id,name')
            ->orderByDesc('starts_on')->limit(self::LIMIT + 1)->get();

        $groups = [
            ['key' => 'clients', 'label' => __('Clients'), 'found' => $clients, 'row' => fn (User $client): array => [
                'url' => route('admin.clients.show', $client), 'icon' => 'users',
                // A phone number reads left to right, also in Arabic.
                'title' => $client->name, 'detail' => "\u{2066}".User::displayPhone($client->phone)."\u{2069}",
            ]],
            ['key' => 'properties', 'label' => __('Properties'), 'found' => $properties, 'row' => fn (Property $property): array => [
                'url' => $property->isBuilding() ? route('admin.buildings.show', $property) : route('admin.properties.show', $property),
                'icon' => $property->isBuilding() ? 'buildings' : 'home',
                'title' => $property->name,
                'detail' => $property->isBuilding()
                    ? $property->type->label().' · '.trans_choice(':count unit|:count units', $property->units_count)
                    : $property->type->label().' · '."\u{2068}".($property->owner?->name ?? __('No client'))."\u{2069}",
            ]],
            ['key' => 'units', 'label' => __('Units'), 'found' => $units, 'row' => fn (Property $unit): array => [
                'url' => route('admin.properties.show', $unit), 'icon' => 'home',
                'title' => $unit->label(),
                'detail' => "\u{2068}{$unit->building->name}\u{2069} · \u{2068}".($unit->owner?->name ?? __('No client'))."\u{2069}",
            ]],
            ['key' => 'tenants', 'label' => __('Tenants'), 'found' => $tenants, 'row' => fn (User $tenant): array => [
                'url' => route('admin.tenants.show', $tenant), 'icon' => 'users',
                'title' => $tenant->name, 'detail' => "\u{2066}".User::displayPhone($tenant->phone)."\u{2069}",
            ]],
            ['key' => 'leases', 'label' => __('Leases'), 'found' => $leases, 'row' => fn (Lease $lease): array => [
                'url' => route('admin.leases.show', $lease), 'icon' => 'key',
                'title' => $lease->property->fullLabel(),
                'detail' => "\u{2068}{$lease->tenant->name}\u{2069} · ".$lease->starts_on->translatedFormat('j M Y').' – '.$lease->ends_on->translatedFormat('j M Y'),
            ]],
        ];

        return array_values(array_map(fn (array $group): array => [
            'key' => $group['key'],
            'label' => $group['label'],
            'more' => $group['found']->count() > self::LIMIT,
            'rows' => $group['found']->take(self::LIMIT)->map($group['row'])->values()->all(),
        ], array_filter($groups, fn (array $group): bool => $group['found']->isNotEmpty())));
    }
}; ?>

<div class="relative leading-[normal]" role="search" data-test="global-search"
     x-data="{
        open: false,
        links() { return [...this.$root.querySelectorAll('[data-result]')]; },
        move(step) {
            const links = this.links();
            if (! links.length) return;
            const at = links.indexOf(document.activeElement);
            const next = at === -1 ? (step > 0 ? 0 : links.length - 1) : at + step;
            next < 0 || next >= links.length ? this.$root.querySelector('input').focus() : links[next].focus();
        },
     }"
     x-on:click.outside="open = false"
     x-on:focusin="open = true"
     x-on:input="open = true"
     x-on:focusout="if ($event.relatedTarget && ! $root.contains($event.relatedTarget)) open = false"
     x-on:keydown.escape.prevent="open = false"
     x-on:keydown.arrow-down.prevent="if (open) { move(1) } else { open = true; setTimeout(() => move(1), 50) }"
     x-on:keydown.arrow-up.prevent="move(-1)"
     x-on:keydown.enter="if ($event.target.matches('input')) { $event.preventDefault(); links()[0]?.click() }">
    <x-search-input size="lg" wire:model.live.debounce.250ms="query" :placeholder="__('Search clients, properties, tenants')" />

    @if (trim($query) !== '')
        {{-- A menu floating over the page: thick glass. --}}
        <div x-show="open" data-test="search-results"
             class="motion-pop glass-thick glass-edge absolute inset-x-0 top-full z-40 mt-2 max-h-[min(70dvh,520px)] overflow-y-auto overscroll-contain rounded-2xl p-2">
            @forelse ($this->groups as $group)
                <section wire:key="group-{{ $group['key'] }}" data-test="group-{{ $group['key'] }}" aria-labelledby="{{ $this->getId() }}-{{ $group['key'] }}">
                    <h2 id="{{ $this->getId() }}-{{ $group['key'] }}" class="px-2.5 pt-2 pb-1 text-[12px] font-bold text-muted">{{ $group['label'] }}</h2>
                    <ul>
                        @foreach ($group['rows'] as $row)
                            <li wire:key="{{ $row['url'] }}">
                                <a href="{{ $row['url'] }}" wire:navigate data-result
                                   class="flex min-h-[52px] items-center gap-3 rounded-xl px-2.5 py-2 transition-colors hover:bg-fg/5 focus-visible:bg-fg/5">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-segment text-fg" aria-hidden="true">
                                        <x-icon :name="$row['icon']" :size="17" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-[14.5px] font-semibold"><bdi>{{ $row['title'] }}</bdi></span>
                                        <span class="block truncate text-[12.5px] text-muted">{{ $row['detail'] }}</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($group['more'])
                        <p class="px-2.5 pb-1 text-[12px] text-muted">{{ __('More matches. Keep typing to narrow them down.') }}</p>
                    @endif
                </section>
            @empty
                <p class="px-2.5 py-3 text-[14px] text-muted" data-test="search-empty">{{ __('No results.') }}</p>
            @endforelse
        </div>
    @endif
</div>
