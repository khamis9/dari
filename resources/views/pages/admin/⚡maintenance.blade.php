<?php

use App\Enums\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use App\Support\Money;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| Maintenance: every request, the newest first. Those still to be done by default; filters for the ones just
| submitted, completed or closed.
*/
new #[Title('Maintenance')] class extends Component {
    public const FILTERS = ['open', 'new', 'completed', 'closed'];

    /** Property, building, requester, assignee or words of the description. Kept in the address (?q=). */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'open')]
    public string $filter = 'open';

    public function mount(): void
    {
        $this->authorize('viewAny', MaintenanceRequest::class);

        $this->show($this->filter);
    }

    public function show(string $filter): void
    {
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'open';
    }

    #[Computed]
    public function requests()
    {
        $this->authorize('viewAny', MaintenanceRequest::class);

        return MaintenanceRequest::query()
            ->with('property:id,type,building_id,name', 'property.building:id,name', 'requester:id,name')
            ->tap(fn (Builder $q) => trim($this->search) !== '' ? Search::maintenance($q, $this->search) : null)
            ->tap(fn (Builder $q) => match ($this->filter) {
                'new' => $q->where('status', MaintenanceStatus::Submitted),
                'completed' => $q->where('status', MaintenanceStatus::Completed),
                'closed' => $q->where('status', MaintenanceStatus::Closed),
                default => $q->open(),
            })
            ->orderByDesc('id')
            ->get();
    }

    /** Whatever the search and filter. */
    #[Computed]
    public function totals(): array
    {
        return [
            'open' => MaintenanceRequest::query()->open()->count(),
            'new' => MaintenanceRequest::query()->where('status', MaintenanceStatus::Submitted)->count(),
            'all' => MaintenanceRequest::count(),
        ];
    }
}; ?>

@php
    $searching = trim($search) !== '';
    $filters = ['open' => __('Open (filter)'), 'new' => __('New'), 'completed' => MaintenanceStatus::Completed->label(), 'closed' => MaintenanceStatus::Closed->label()];
    $totals = trans_choice(':count open request|:count open requests', $this->totals['open']).' · '.__(':count new', ['count' => $this->totals['new']]);
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Maintenance')" :description="$this->totals['all'] > 0 ? $totals : null">
        <x-notification-bell class="size-11 rounded-xl border border-border bg-surface max-lg:hidden" />
    </x-page-header>

    @if ($this->totals['all'] > 0)
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div role="search" class="min-w-0 lg:flex-1">
                <x-search-input size="lg" wire:model.live.debounce.250ms="search" data-test="maintenance-search"
                                :placeholder="__('Search maintenance requests')" :hint="__('Property, person or description')" />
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

    @if ($this->requests->isEmpty())
        @if ($searching)
            <x-empty-state icon="search" data-test="no-results">{{ __('No requests match “:search”.', ['search' => trim($search)]) }}</x-empty-state>
        @elseif ($this->totals['all'] > 0)
            <x-empty-state icon="wrench" data-test="no-results">{{ __('No requests in this list.') }}</x-empty-state>
        @else
            <x-empty-state icon="wrench">{{ __('No maintenance requests yet. Clients, tenants and building contacts send them from their account.') }}</x-empty-state>
        @endif
    @else
        @if ($searching)
            <p class="-mt-2 text-[13px] text-muted" aria-live="polite">{{ trans_choice(':count result|:count results', $this->requests->count()) }}</p>
        @endif

        {{-- Desktop. Below 1440px the assignee goes under the status. --}}
        <x-data-table query="''" :label="__('Maintenance')" sort="date" dir="desc" class="max-lg:hidden">
            <x-slot:head>
                <x-th key="date">{{ __('Date') }}</x-th>
                <x-th key="property">{{ __('Property') }}</x-th>
                <x-th key="category">{{ __('Category') }}</x-th>
                <x-th>{{ __('Description') }}</x-th>
                <x-th key="priority">{{ __('Priority') }}</x-th>
                <x-th key="status">{{ __('Status') }}</x-th>
                <x-th key="assigned" class="max-[1440px]:hidden">{{ __('Assigned to') }}</x-th>
                <x-th key="cost" end>{{ __('Cost') }}</x-th>
            </x-slot:head>
            @foreach ($this->requests as $item)
                @php($date = $item->created_at->timezone('Asia/Beirut'))
                <x-tr wire:key="request-row-{{ $item->id }}" :href="route('admin.maintenance.show', $item)" data-test="request-row"
                      :sort="['date' => $item->id, 'property' => MaintenanceRequest::placeLabel($item->property), 'category' => $item->category->label(), 'priority' => $item->priority->rank(), 'status' => $item->status->step(), 'assigned' => $item->assigned_to, 'cost' => $item->cost_cents]">
                    <td class="whitespace-nowrap text-muted">{{ $date->translatedFormat('j M Y') }}</td>
                    <td>
                        <a href="{{ route('admin.maintenance.show', $item) }}" wire:navigate class="rounded-md font-semibold hover:underline"><x-place :property="$item->property" common /></a>
                        <bdi class="mt-0.5 block w-fit text-[12.5px] text-muted">{{ $item->requester?->name ?? __('Deleted account') }}</bdi>
                    </td>
                    <td class="whitespace-nowrap text-fg-2"><span class="flex items-center gap-2"><x-icon :name="$item->category->icon()" :size="16" class="text-gold-text" />{{ $item->category->label() }}</span></td>
                    <td class="max-w-[20rem] text-fg-2"><span class="line-clamp-2 wrap-anywhere" dir="auto">{{ $item->description }}</span></td>
                    <td class="text-fg-2"><x-priority-label :priority="$item->priority" /></td>
                    <td>
                        <x-maintenance-chip :status="$item->status" />
                        @if ($item->assigned_to)
                            <bdi class="mt-1 block w-fit max-w-[9rem] truncate text-[12.5px] text-muted min-[1440px]:hidden">{{ $item->assigned_to }}</bdi>
                        @endif
                    </td>
                    <td class="max-w-[14rem] text-fg-2 max-[1440px]:hidden"><bdi class="line-clamp-2">{{ $item->assigned_to ?? '—' }}</bdi></td>
                    <td class="text-end font-latin font-bold whitespace-nowrap">@if ($item->cost_cents !== null)<bdi dir="ltr">{{ Money::format($item->cost_cents) }}</bdi>@else<span class="font-normal text-muted">—</span>@endif</td>
                </x-tr>
            @endforeach
        </x-data-table>

        {{-- Phones: one card per request. --}}
        <ul class="flex flex-col gap-3 lg:hidden">
            @foreach ($this->requests as $item)
                <li wire:key="request-{{ $item->id }}">
                    <a href="{{ route('admin.maintenance.show', $item) }}" wire:navigate class="pressable flex items-start gap-3 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="request-card">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-[13px] bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$item->category->icon()" /></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2.5">
                                <p class="min-w-0 truncate text-[15.5px] font-bold">{{ $item->category->label() }}</p>
                                <x-maintenance-chip :status="$item->status" />
                            </div>
                            <x-place :property="$item->property" common class="mt-1 block truncate text-[13px] font-semibold text-fg-2" />
                            <p class="mt-1 line-clamp-2 text-[14px] leading-[1.6] text-fg-2 wrap-anywhere" dir="auto">{{ $item->description }}</p>
                            <div class="mt-1.5 flex items-center justify-between gap-3 text-[12.5px] text-muted">
                                <p class="flex min-w-0 items-center gap-1.5">
                                    <span class="shrink-0">{{ $item->created_at->timezone('Asia/Beirut')->translatedFormat('j M Y') }}</span>
                                    <span aria-hidden="true">·</span>
                                    <bdi class="truncate">{{ $item->requester?->name ?? __('Deleted account') }}</bdi>
                                </p>
                                @if ($item->priority === \App\Enums\MaintenancePriority::Urgent)
                                    <x-priority-label :priority="$item->priority" class="shrink-0" />
                                @endif
                            </div>
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
