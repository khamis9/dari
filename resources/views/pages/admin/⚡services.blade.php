<?php

use App\Enums\ServiceStatus;
use App\Enums\TrackingArea;
use App\Models\Service;
use App\Support\Money;
use App\Support\Search;
use App\Support\Tracking;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| Services: the four tracking areas with what needs attention in each, then every service the company does for a
| property or a client, the next due first. Active ones by default; filters for due, completed and cancelled.
*/
new #[Title('Services')] class extends Component {
    public const FILTERS = ['active', 'due', 'completed', 'cancelled'];

    /** Title, type, property, building or client. Kept in the address (?q=). */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'active')]
    public string $filter = 'active';

    public function mount(): void
    {
        $this->authorize('viewAny', Service::class);

        $this->show($this->filter);
    }

    public function show(string $filter): void
    {
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'active';
    }

    #[Computed]
    public function services()
    {
        $this->authorize('viewAny', Service::class);

        return Service::query()
            ->with('openItem', 'client:id,name', 'property:id,type,building_id,name,owner_id', 'property.building:id,name', 'property.owner:id,name')
            ->tap(fn (Builder $q) => trim($this->search) !== '' ? Search::services($q, $this->search) : null)
            ->tap(fn (Builder $q) => match ($this->filter) {
                'due' => $q->due(),
                'completed' => $q->where('status', ServiceStatus::Completed),
                'cancelled' => $q->where('status', ServiceStatus::Cancelled),
                default => $q->active(),
            })
            ->orderByDesc('id')
            ->get()
            // The next date first; those without one last.
            ->sortBy(fn (Service $s): string => $s->openItem?->due_on?->toDateString() ?? '9999')
            ->values();
    }

    /** Whatever the search and filter. */
    #[Computed]
    public function totals(): array
    {
        return [
            'active' => Service::query()->active()->count(),
            'due' => Service::query()->due()->count(),
            'all' => Service::count(),
        ];
    }

    #[Computed]
    public function dueCounts(): array
    {
        return Tracking::dueCounts();
    }
}; ?>

@php
    $searching = trim($search) !== '';
    $filters = ['active' => __('Active (services)'), 'due' => __('Due or overdue'), 'completed' => ServiceStatus::Completed->label(), 'cancelled' => ServiceStatus::Cancelled->label()];
    $totals = trans_choice(':count active service|:count active services', $this->totals['active']).' · '.__(':count due or overdue', ['count' => $this->totals['due']]);

    $tiles = [];
    foreach (TrackingArea::cases() as $area) {
        $tiles[$area->value] = [$area->label(), $area->icon(), route('admin.tracking.index', ['area' => $area->value])];
    }
    $tiles = array_slice($tiles, 0, 2) + ['petty_cash' => [__('Petty cash'), 'wallet', route('admin.petty-cash.index')]] + array_slice($tiles, 2);
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Services')" :description="$this->totals['all'] > 0 ? $totals : null">
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.services.create')" data-test="add-service">{{ __('Add service') }}</x-button>
        <x-notification-bell class="size-11 rounded-xl border border-border bg-surface max-lg:hidden" />
    </x-page-header>

    {{-- What the company keeps track of, with how much needs attention in each. --}}
    <section aria-label="{{ __('Tracking') }}" class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4" data-test="tracking-tiles">
        @foreach ($tiles as $key => [$label, $icon, $url])
            @php($count = $this->dueCounts[$key])
            <a href="{{ $url }}" wire:navigate wire:key="tile-{{ $key }}" data-test="tile-{{ $key }}"
               class="pressable flex min-w-0 flex-col gap-2.5 rounded-[18px] bg-surface p-3.5 shadow-card lg:p-[18px]">
                <span class="flex items-center justify-between gap-2">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$icon" :size="18" /></span>
                    <x-icon name="forward" :size="17" class="text-muted" />
                </span>
                <span class="min-w-0">
                    <span class="block text-[14.5px] leading-[1.3] font-bold">{{ $label }}</span>
                    <span @class(['mt-1 block text-[12.5px]', 'text-muted' => $count === 0, 'font-semibold text-gold-text' => $count > 0])>
                        @if ($count === 0)
                            {{ $key === 'petty_cash' ? __('Nothing to approve') : __('Nothing due or overdue') }}
                        @else
                            {{ $key === 'petty_cash' ? __(':count to approve', ['count' => $count]) : __(':count due or overdue', ['count' => $count]) }}
                        @endif
                    </span>
                </span>
            </a>
        @endforeach
    </section>

    @if ($this->totals['all'] > 0)
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div role="search" class="min-w-0 lg:flex-1">
                <x-search-input size="lg" wire:model.live.debounce.250ms="search" data-test="services-search"
                                :placeholder="__('Search services')" :hint="__('Service, property or client')" />
            </div>
            <div role="group" aria-label="{{ __('Show') }}" class="grid shrink-0 grid-cols-[repeat(4,minmax(max-content,1fr))] gap-0.5 rounded-[14px] bg-segment p-1 lg:flex lg:gap-1 lg:rounded-xl">
                @foreach ($filters as $key => $label)
                    <button type="button" wire:click="show('{{ $key }}')" data-test="filter-{{ $key }}" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                            class="h-11 rounded-[11px] px-1.5 text-[13px] font-semibold text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold lg:h-[38px] lg:flex-none lg:rounded-[9px] lg:px-4 lg:text-[13.5px] lg:whitespace-nowrap">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if ($this->services->isEmpty())
        @if ($searching)
            <x-empty-state icon="search" data-test="no-results">{{ __('No services match “:search”.', ['search' => trim($search)]) }}</x-empty-state>
        @elseif ($this->totals['all'] > 0)
            <x-empty-state icon="briefcase" data-test="no-results">{{ __('No services in this list.') }}</x-empty-state>
        @else
            <x-empty-state icon="briefcase">{{ __('No services yet. Add what the company does for a property or a client, with its next date.') }}</x-empty-state>
        @endif
    @else
        @if ($searching)
            <p class="-mt-2 text-[13px] text-muted" aria-live="polite">{{ trans_choice(':count result|:count results', $this->services->count()) }}</p>
        @endif

        <x-data-table query="''" :label="__('Services')" sort="next" class="max-lg:hidden">
            <x-slot:head>
                <x-th key="service">{{ __('Service') }}</x-th>
                <x-th key="for">{{ __('For (service)') }}</x-th>
                <x-th key="frequency">{{ __('How often') }}</x-th>
                <x-th key="next">{{ __('Next date') }}</x-th>
                <x-th key="status">{{ __('Status') }}</x-th>
                <x-th key="cost" end>{{ __('Cost') }}</x-th>
            </x-slot:head>
            @foreach ($this->services as $service)
                @php($item = $service->status->isActive() ? $service->openItem : null)
                <x-tr wire:key="service-row-{{ $service->id }}" :href="route('admin.services.show', $service)" data-test="service-row"
                      :sort="['service' => $service->displayTitle(), 'for' => $service->placeLabel(), 'frequency' => $service->frequency->label(), 'next' => $item?->due_on?->toDateString() ?? '9999', 'status' => $service->status->label(), 'cost' => $service->cost_cents]">
                    <td>
                        <span class="flex items-center gap-2.5">
                            <x-icon :name="$service->type->icon()" :size="17" class="text-gold-text" />
                            <span class="min-w-0">
                                <a href="{{ route('admin.services.show', $service) }}" wire:navigate class="rounded-md font-semibold wrap-anywhere hover:underline"><bdi>{{ $service->displayTitle() }}</bdi></a>
                                <span class="mt-0.5 block text-[12.5px] text-muted">{{ $service->type->label() }}@if (filled($service->title)) · {{ $service->subtype->label() }}@endif</span>
                            </span>
                        </span>
                    </td>
                    <td>
                        <x-service-place :service="$service" class="wrap-anywhere" />
                        @if ($service->property?->owner)<bdi class="mt-0.5 block w-fit text-[12.5px] text-muted">{{ $service->property->owner->name }}</bdi>@endif
                    </td>
                    <td class="whitespace-nowrap text-fg-2">{{ $service->frequency->label() }}</td>
                    <td>@if ($item)<x-due-date :date="$item->due_on" :overdue="$item->isOverdue()" :due="$item->isDue()" />@else<span class="text-muted">—</span>@endif</td>
                    <td><x-service-chip :status="$service->status" /></td>
                    <td class="text-end font-latin font-bold whitespace-nowrap">@if ($service->cost_cents !== null)<bdi dir="ltr">{{ Money::format($service->cost_cents) }}</bdi>@else<span class="font-normal text-muted">—</span>@endif</td>
                </x-tr>
            @endforeach
        </x-data-table>

        {{-- Phones: one card per service. --}}
        <ul class="flex flex-col gap-3 lg:hidden">
            @foreach ($this->services as $service)
                @php($item = $service->status->isActive() ? $service->openItem : null)
                <li wire:key="service-{{ $service->id }}">
                    <a href="{{ route('admin.services.show', $service) }}" wire:navigate class="pressable flex items-start gap-3 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="service-card">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-[13px] bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$service->type->icon()" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2.5">
                                <p class="line-clamp-2 min-w-0 text-[15.5px] font-bold wrap-anywhere"><bdi>{{ $service->displayTitle() }}</bdi></p>
                                <x-service-chip :status="$service->status" />
                            </div>
                            <x-service-place :service="$service" class="mt-1 line-clamp-2 text-[13px] font-semibold text-fg-2 wrap-anywhere" />
                            <div class="mt-1.5 flex items-center justify-between gap-3 text-[12.5px] text-muted">
                                <p class="flex min-w-0 flex-wrap items-center gap-x-1.5">
                                    <span>{{ $service->frequency->label() }}</span>
                                    @if ($item?->due_on)
                                        <span aria-hidden="true">·</span>
                                        <x-due-date :date="$item->due_on" :overdue="$item->isOverdue()" :due="$item->isDue()" />
                                    @endif
                                </p>
                                @if ($service->cost_cents !== null)<bdi dir="ltr" class="shrink-0 font-latin text-[13.5px] font-bold text-fg">{{ Money::format($service->cost_cents) }}</bdi>@endif
                            </div>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
