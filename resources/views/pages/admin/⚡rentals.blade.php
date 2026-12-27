<?php

use App\Enums\LeaseStatus;
use App\Enums\RentStatus;
use App\Models\Lease;
use App\Models\Property;
use App\Models\RentInstallment;
use App\Models\User;
use App\Support\Money;
use App\Support\Search;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| Rentals: every lease, like the company's Excel sheet: tenant, region, property, floor, area, signing date,
| renewal date, rent details, payment method, next due date and notes. Leases running today by default;
| filters for leases that start later, rent due soon, rent overdue, renewals within 60 days and past leases (ended or renewed).
*/
new #[Title('Rentals')] class extends Component {
    public const FILTERS = ['current', 'upcoming', 'due_soon', 'overdue', 'renewal', 'past'];

    /** Tenant (name or phone), property or building. Kept in the address (?q=). */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'current')]
    public string $filter = 'current';

    public function mount(): void
    {
        $this->authorize('viewAny', Lease::class);

        if (! in_array($this->filter, self::FILTERS, true)) {
            $this->filter = 'current';
        }
    }

    public function show(string $filter): void
    {
        $this->filter = in_array($filter, self::FILTERS, true) ? $filter : 'current';
    }

    /** The leases in the list, each with its tenant, property, rents and installments (with what is paid). */
    #[Computed]
    public function leases()
    {
        $this->authorize('viewAny', Lease::class);

        $today = Lease::today()->toDateString();

        return Lease::query()
            ->with([
                'tenant:id,name,phone,locale',
                'property:id,type,building_id,owner_id,name,region,floor,area',
                'property.building:id,name,region',
                'rents',
                'nextLease:id,previous_lease_id',
                'installments' => fn ($q) => $q->withSum('payments', 'amount_cents'),
            ])
            ->tap(fn (Builder $q) => trim($this->search) !== '' ? Search::leases($q, $this->search) : null)
            ->tap(fn (Builder $q) => match ($this->filter) {
                'due_soon' => $q->whereHas('installments', fn (Builder $i) => $i->dueSoon()),
                'overdue' => $q->whereHas('installments', fn (Builder $i) => $i->overdue()),
                'renewal' => $q->renewalDue(),
                'upcoming' => $q->upcoming(),
                'past' => $q->whereDate('ends_on', '<', $today),
                default => $q->running(),
            })
            ->orderBy('renews_on')
            ->get();
    }

    /** For the subtitle: current leases and how many have rent overdue, whatever the search and filter. */
    #[Computed]
    public function totals(): array
    {
        return [
            'current' => Lease::query()->running()->count(),
            'overdue' => Lease::query()->whereHas('installments', fn (Builder $i) => $i->overdue())->count(),
            'all' => Lease::count(),
        ];
    }
}; ?>

@php
    $leases = $this->leases;
    $searching = trim($search) !== '';
    $filters = ['current' => __('Current'), 'upcoming' => LeaseStatus::Upcoming->label(__('Upcoming (leases)')), 'due_soon' => RentStatus::DueSoon->label(), 'overdue' => RentStatus::Overdue->label(), 'renewal' => __('Renewal (60 days)'), 'past' => __('Past')];
    $date = fn ($d) => $d?->translatedFormat('j M Y');
@endphp

<div class="flex flex-col gap-5 leading-[normal]">
    <x-page-header :title="__('Rentals')" class="lg:hidden">
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.leases.create')" aria-label="{{ __('New lease') }}">{{ __('Add') }}</x-button>
    </x-page-header>
    <x-page-header :title="__('Rentals')" class="max-lg:hidden"
                   :description="trans_choice(':count current lease|:count current leases', $this->totals['current']).' · '.__(':count with rent overdue', ['count' => $this->totals['overdue']])">
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.leases.create')" data-test="new-lease">{{ __('New lease') }}</x-button>
        <x-notification-bell class="size-11 rounded-xl border border-border bg-surface" />
    </x-page-header>

    @if ($this->totals['all'] > 0)
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div role="search" class="min-w-0 lg:flex-1">
                <x-search-input size="lg" wire:model.live.debounce.250ms="search" data-test="rental-search"
                                :placeholder="__('Search by tenant, phone or property')" :hint="__('Tenant, phone or property')" />
            </div>
            <div role="group" aria-label="{{ __('Show') }}" class="grid shrink-0 grid-cols-3 gap-0.5 rounded-[14px] bg-segment p-1 lg:flex lg:flex-nowrap lg:gap-1 lg:rounded-xl">
                @foreach ($filters as $key => $label)
                    <button type="button" wire:click="show('{{ $key }}')" data-test="filter-{{ $key }}" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                            class="h-11 rounded-[11px] px-2.5 text-[13px] leading-tight font-semibold text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold lg:h-[38px] lg:flex-none lg:overflow-visible lg:rounded-[9px] lg:px-3 lg:text-[13.5px] lg:whitespace-nowrap xl:px-4">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @if ($leases->isEmpty())
        @if ($searching)
            <x-empty-state icon="search" data-test="no-results">{{ __('No leases match “:search”.', ['search' => trim($search)]) }}</x-empty-state>
        @elseif ($this->totals['all'] > 0)
            <x-empty-state icon="key" data-test="no-results">{{ __('No leases in this list.') }}</x-empty-state>
        @else
            <x-empty-state icon="key">{{ __('No leases yet. Add the first one to start the rent schedule.') }}</x-empty-state>
        @endif
    @else
        @if ($searching || $filter !== 'current')
            <p class="-mt-2 text-[13px] text-muted lg:hidden" aria-live="polite">{{ trans_choice(':count result|:count results', $leases->count()) }}</p>
        @endif

        {{-- Desktop: the Excel sheet's columns. Below 1440px region, floor and area go under the property, and the payment method under the rent. --}}
        <x-data-table query="''" :label="__('Rentals')" sort="next" class="max-lg:hidden [&_td]:px-3! [&_th]:px-3! [&_td]:align-top">
            <x-slot:head>
                <x-th key="tenant">{{ __('Tenant') }}</x-th>
                <x-th key="region" class="max-[1440px]:hidden">{{ __('Region') }}</x-th>
                <x-th key="property">{{ __('Property') }}</x-th>
                <x-th class="max-[1440px]:hidden">{{ __('Floor') }}</x-th>
                <x-th class="max-[1440px]:hidden">{{ __('Area') }}</x-th>
                <x-th key="signed">{{ __('Signed') }}</x-th>
                <x-th key="renewal">{{ __('Renewal') }}</x-th>
                <x-th>{{ __('Rent') }}</x-th>
                <x-th class="max-[1440px]:hidden">{{ __('Payment') }}</x-th>
                <x-th key="next">{{ __('Next due') }}</x-th>
                <x-th>{{ __('Notes') }}</x-th>
                <x-th><span class="sr-only">{{ __('Actions') }}</span></x-th>
            </x-slot:head>
            @foreach ($leases as $lease)
                @php
                    $property = $lease->property;
                    $region = $property->effectiveRegion()?->label();
                    $next = $lease->nextDueInstallment();
                    $overdue = $lease->overdueCents();
                    $reminder = WhatsApp::rentReminderUrl($lease);
                @endphp
                <x-tr wire:key="lease-row-{{ $lease->id }}" :href="route('admin.leases.show', $lease)" data-test="lease-row"
                      :sort="['tenant' => $lease->tenant->name, 'region' => $region, 'property' => $property->fullLabel(), 'signed' => $lease->signed_on?->toDateString(), 'renewal' => $lease->renews_on->toDateString(), 'next' => $next?->due_on->toDateString()]">
                    <td>
                        <a href="{{ route('admin.leases.show', $lease) }}" wire:navigate class="rounded-md font-semibold hover:underline"><bdi>{{ $lease->tenant->name }}</bdi></a>
                        <bdi dir="ltr" class="mt-0.5 block w-fit text-[12.5px] whitespace-nowrap text-muted">{{ User::displayPhone($lease->tenant->phone) }}</bdi>
                    </td>
                    <td class="text-fg-2 max-[1440px]:hidden">{{ $region ?? '—' }}</td>
                    <td class="text-fg-2">
                        <bdi class="font-semibold text-fg">{{ $property->fullLabel() }}</bdi>
                        <span class="mt-0.5 block text-[12.5px] text-muted min-[1440px]:hidden">
                            {{ collect([$region, $property->floor !== null ? __('Floor :floor', ['floor' => $property->floor]) : null])->filter()->implode(' · ') }}@if ($property->area !== null) · <bdi dir="ltr">{{ Property::displayArea($property->area) }} m²</bdi>@endif
                        </span>
                    </td>
                    <td class="whitespace-nowrap text-fg-2 max-[1440px]:hidden">{{ $property->floor ?? '—' }}</td>
                    <td class="whitespace-nowrap text-fg-2 max-[1440px]:hidden">@if ($property->area !== null)<bdi dir="ltr">{{ Property::displayArea($property->area) }} m²</bdi>@else — @endif</td>
                    <td class="whitespace-nowrap text-fg-2">{{ $date($lease->signed_on) ?? '—' }}</td>
                    <td @class(['whitespace-nowrap', 'font-semibold text-owes' => $lease->renewalIsDue(), 'text-fg-2' => ! $lease->renewalIsDue()]) data-test="renews-on">{{ $date($lease->renews_on) }}</td>
                    <td class="text-fg-2">
                        <bdi class="block font-latin font-semibold text-fg">{{ $lease->rentSummary() }}</bdi>
                        <span class="mt-0.5 block text-[12.5px] whitespace-nowrap text-muted">{{ Lease::frequencyLabel($lease->frequency_months) }}<span class="min-[1440px]:hidden"> · {{ __('Cash') }}</span></span>
                    </td>
                    <td class="whitespace-nowrap text-fg-2 max-[1440px]:hidden">{{ __('Cash') }}</td>
                    <td class="whitespace-nowrap" data-test="next-due">
                        @if ($next)
                            <span @class(['block font-semibold', 'text-owes' => $next->isOverdue()])>{{ $date($next->due_on) }}</span>
                            <bdi dir="ltr" @class(['mt-0.5 block w-fit font-latin text-[12.5px]', 'font-bold text-owes' => $overdue > 0, 'text-muted' => $overdue === 0])>{{ Money::format($overdue > 0 ? $overdue : $next->remainingCents()) }}</bdi>
                            {{-- Everything late, not only the installment of that date. --}}
                            @if ($overdue > 0)<span class="block text-[12.5px] font-semibold text-owes">{{ RentStatus::Overdue->label() }}</span>@endif
                        @else
                            <x-rent-chip status="paid" />
                        @endif
                    </td>
                    <td class="max-w-[12rem] text-fg-2"><span class="line-clamp-2 wrap-anywhere" dir="auto">{{ $lease->notes }}</span></td>
                    <td class="text-end text-[13.5px] font-semibold whitespace-nowrap">
                        @if ($reminder)
                            <a href="{{ $reminder }}" target="_blank" rel="noopener" data-test="whatsapp-rent-reminder"
                               aria-label="{{ __('Send rent reminder to :name on WhatsApp', ['name' => $lease->tenant->name]) }}" title="{{ __('Send rent reminder') }}"
                               class="rounded-md hover:underline">{{ __('WhatsApp (link)') }}</a>
                        @endif
                    </td>
                </x-tr>
            @endforeach
        </x-data-table>

        {{-- Phones: one card per lease. --}}
        <ul class="flex flex-col gap-3 lg:hidden">
            @foreach ($leases as $lease)
                @php
                    $property = $lease->property;
                    $region = $property->effectiveRegion()?->label();
                    $next = $lease->nextDueInstallment();
                    $overdue = $lease->overdueCents();
                @endphp
                <li wire:key="lease-{{ $lease->id }}">
                    <a href="{{ route('admin.leases.show', $lease) }}" wire:navigate class="pressable flex flex-col gap-3 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="lease-card">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-[15.5px] font-bold"><bdi>{{ $lease->tenant->name }}</bdi></p>
                                <p class="mt-0.5 truncate text-[13px] font-semibold text-fg-2"><bdi>{{ $property->fullLabel() }}</bdi></p>
                                <p class="mt-0.5 truncate text-[12.5px] text-muted">
                                    {{ collect([$region, $property->floor !== null ? __('Floor :floor', ['floor' => $property->floor]) : null])->filter()->implode(' · ') }}@if ($property->area !== null)@if ($region || $property->floor !== null) · @endif<bdi dir="ltr">{{ Property::displayArea($property->area) }} m²</bdi>@endif
                                </p>
                            </div>
                            <x-lease-chip :lease="$lease" />
                        </div>

                        <dl class="grid grid-cols-2 gap-x-3 gap-y-2.5 border-t border-line pt-3 text-[13px]">
                            <div class="min-w-0">
                                <dt class="text-[12px] text-muted">{{ $overdue > 0 ? RentStatus::Overdue->label() : __('Next due') }}</dt>
                                <dd @class(['mt-0.5 font-semibold', 'text-owes' => $overdue > 0])>
                                    @if ($next)
                                        {{ $date($next->due_on) }} · <bdi dir="ltr" class="font-latin">{{ Money::format($overdue > 0 ? $overdue : $next->remainingCents()) }}</bdi>
                                    @else
                                        {{ __('All paid') }}
                                    @endif
                                </dd>
                            </div>
                            <div class="min-w-0">
                                <dt class="text-[12px] text-muted">{{ __('Renewal') }}</dt>
                                <dd @class(['mt-0.5 font-semibold', 'text-owes' => $lease->renewalIsDue()])>{{ $date($lease->renews_on) }}</dd>
                            </div>
                            <div class="col-span-2 min-w-0">
                                <dt class="text-[12px] text-muted">{{ __('Rent') }}</dt>
                                <dd class="mt-0.5 font-semibold"><bdi class="font-latin">{{ $lease->rentSummary() }}</bdi> <span class="font-normal text-muted">· {{ Lease::frequencyLabel($lease->frequency_months) }} · {{ __('Cash') }}</span></dd>
                            </div>
                            @if ($lease->signed_on)
                                <div class="min-w-0">
                                    <dt class="text-[12px] text-muted">{{ __('Signed') }}</dt>
                                    <dd class="mt-0.5 font-semibold">{{ $date($lease->signed_on) }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if (filled($lease->notes))
                            <p class="line-clamp-2 text-[12.5px] leading-relaxed text-muted wrap-anywhere" dir="auto">{{ $lease->notes }}</p>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</div>
