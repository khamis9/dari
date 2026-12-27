<?php

use App\Enums\MaintenancePriority;
use App\Enums\Region;
use App\Enums\Role;
use App\Enums\TrackingArea;
use App\Models\Property;
use App\Models\User;
use App\Support\Dashboard;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| Dashboard: every figure across client accounts, rentals, renewals, maintenance, services and petty cash, for all
| properties or those of one region and/or one client (App\Support\Dashboard says what each filter takes in).
*/
new #[Title('Dashboard')] class extends Component {
    /** A Region value, or empty for all. Kept in the address (?region=). */
    #[Url(except: '')]
    public string $region = '';

    /** A client's id, or empty for all. Kept in the address (?client=). */
    #[Url(except: '')]
    public string $client = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Property::class);
        $this->keepKnown();
    }

    public function updated(): void
    {
        $this->authorize('viewAny', Property::class);
        $this->keepKnown();
    }

    public function clear(): void
    {
        $this->reset('region', 'client');
    }

    /** An unknown region or client in the address means no filter. */
    private function keepKnown(): void
    {
        if (Region::tryFrom($this->region) === null) {
            $this->region = '';
        }

        if (! $this->clients->contains(fn (User $user): bool => (string) $user->id === $this->client)) {
            $this->client = '';
        }
    }

    #[Computed]
    public function clients()
    {
        return User::query()->where('role', Role::Client->value)->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function figures(): Dashboard
    {
        return new Dashboard(Region::tryFrom($this->region), $this->clients->firstWhere('id', (int) $this->client));
    }
}; ?>

@php
    $figures = $this->figures;
    $accounts = $figures->accounts();
    $rentals = $figures->rentals();
    $renewals = $figures->renewals();
    $maintenance = $figures->maintenance();
    $services = $figures->services();
    $petty = $figures->pettyCash();

    $month = $figures->today->translatedFormat('F');
    $year = (string) $figures->today->year;
    $totalOwed = $accounts['outstanding'] + $rentals['overdue'];
    $paidShare = $rentals['due_month'] > 0 ? (int) round($rentals['due_month_paid'] * 100 / $rentals['due_month']) : 0;
    $ltr = fn (int $cents): string => '<bdi dir="ltr" class="font-latin">'.e(Money::format($cents)).'</bdi>';
    $renewalCount = $renewals['leases']->count() + $renewals['contracts']->count();
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.home')" :label="__('Properties')" :crumbs="[[__('Properties'), route('admin.home')], [__('Dashboard'), null]]" />

    <div class="flex flex-col gap-4 lg:gap-5">
    <x-page-header :title="__('Dashboard')" :description="__('As of :date', ['date' => $figures->today->translatedFormat('j F Y')])" />

    {{-- The filters apply to everything below, petty cash aside. --}}
    <div class="flex flex-col gap-2.5">
        <div class="grid grid-cols-2 items-end gap-3 lg:grid-cols-[minmax(0,240px)_minmax(0,280px)_auto] lg:justify-start" data-test="filters">
            <flux:select wire:model.live="region" :label="__('Region')" data-test="filter-region">
                <option value="">{{ __('All regions') }}</option>
                @foreach (Region::grouped() as $governorate => $districts)
                    <optgroup label="{{ $governorate }}">
                        @foreach ($districts as $district)
                            <option value="{{ $district->value }}">{{ $district->label() }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="client" :label="__('Client')" data-test="filter-client">
                <option value="">{{ __('All clients') }}</option>
                @foreach ($this->clients as $option)
                    <option value="{{ $option->id }}">{{ $option->name }}</option>
                @endforeach
            </flux:select>
            @if ($figures->isFiltered())
                <x-button variant="link" size="sm" icon="close" wire:click="clear" data-test="clear-filters" class="max-lg:col-span-2 max-lg:justify-self-start">{{ __('Clear filters') }}</x-button>
            @endif
        </div>
        @if ($figures->client)
            <p class="text-[13px] text-muted" data-test="client-note">{{ __('Only this client’s properties. Work on a building’s common areas is not counted.') }}</p>
        @endif
    </div>

    {{-- The four figures that matter first; the first one black with the logo watermark. --}}
    <section aria-label="{{ __('Summary') }}" class="grid grid-cols-2 gap-3 lg:gap-4 xl:grid-cols-4" wire:loading.class="opacity-60">
        <div class="relative isolate flex min-w-0 flex-col overflow-hidden rounded-[20px] bg-ink p-3.5 text-on-ink ring-1 ring-ink-edge lg:p-5" data-test="total-owed">
            <img src="/brand/dari/dari-mark-white.svg" alt="" aria-hidden="true" class="pointer-events-none absolute -end-[18px] -top-3 -z-10 h-auto w-[104px] opacity-35 select-none">
            <p class="text-[13px] text-on-ink-muted">{{ __('Total owed') }}</p>
            <p class="mt-1.5 font-latin text-[24px] font-extrabold tracking-[-0.8px] lg:text-[30px]"><x-amount :cents="$totalOwed" cents-class="text-[16px] text-on-ink-muted lg:text-[19px]" /></p>
            <dl class="mt-auto flex flex-col gap-0.5 pt-2 text-[12px] text-on-ink-muted">
                <div class="flex flex-wrap justify-between gap-x-2"><dt>{{ __('Client accounts') }}</dt><dd class="font-bold text-gold">{!! $ltr($accounts['outstanding']) !!}</dd></div>
                <div class="flex flex-wrap justify-between gap-x-2"><dt>{{ __('Overdue rent') }}</dt><dd class="font-bold text-gold">{!! $ltr($rentals['overdue']) !!}</dd></div>
            </dl>
        </div>

        <div class="flex min-w-0 flex-col rounded-[20px] bg-surface p-3.5 shadow-hairline lg:p-5" data-test="total-collected">
            <p class="text-[13px] text-muted">{{ __('Collected in :month', ['month' => $month]) }}</p>
            <p class="mt-1.5 font-latin text-[24px] font-extrabold tracking-[-0.8px] lg:text-[30px]"><x-amount :cents="$accounts['collected_month'] + $rentals['collected_month']" cents-class="text-[16px] text-muted lg:text-[19px]" /></p>
            <dl class="mt-auto flex flex-col gap-0.5 pt-2 text-[12px] text-muted">
                <div class="flex flex-wrap justify-between gap-x-2"><dt>{{ __('Client accounts') }}</dt><dd class="font-bold text-fg">{!! $ltr($accounts['collected_month']) !!}</dd></div>
                <div class="flex flex-wrap justify-between gap-x-2"><dt>{{ __('Rent') }}</dt><dd class="font-bold text-fg">{!! $ltr($rentals['collected_month']) !!}</dd></div>
            </dl>
        </div>

        <div class="flex min-w-0 flex-col rounded-[20px] bg-surface p-3.5 shadow-hairline lg:p-5" data-test="rent-due-month">
            <p class="text-[13px] text-muted">{{ __('Rent due in :month', ['month' => $month]) }}</p>
            <p class="mt-1.5 font-latin text-[24px] font-extrabold tracking-[-0.8px] lg:text-[30px]"><x-amount :cents="$rentals['due_month']" cents-class="text-[16px] text-muted lg:text-[19px]" /></p>
            <div class="mt-auto pt-2.5">
                <div class="h-1.5 overflow-hidden rounded-full bg-segment" role="meter" aria-label="{{ __('Paid so far') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $paidShare }}">
                    <div class="h-full rounded-full bg-gold" style="width: {{ $paidShare }}%"></div>
                </div>
                <dl class="mt-1.5 flex flex-col gap-0.5 text-[12px] text-muted">
                    <div class="flex flex-wrap justify-between gap-x-2"><dt>{{ __('Paid so far') }}</dt><dd class="font-bold text-fg">{!! $ltr($rentals['due_month_paid']) !!}</dd></div>
                    <div class="flex flex-wrap justify-between gap-x-2"><dt>{{ __('Left') }}</dt><dd class="font-bold text-fg">{!! $ltr($rentals['due_month_left']) !!}</dd></div>
                </dl>
            </div>
        </div>

        <a href="{{ route('admin.maintenance.index') }}" wire:navigate class="pressable flex min-w-0 flex-col rounded-[20px] bg-surface p-3.5 shadow-hairline lg:p-5" data-test="open-maintenance">
            <p class="text-[13px] text-muted">{{ __('Open maintenance requests (count)') }}</p>
            <p class="mt-1.5 font-latin text-[24px] font-extrabold tracking-[-0.8px] lg:text-[30px]">{{ $maintenance['open'] }}</p>
            <p @class(['mt-auto flex items-center gap-1.5 pt-2 text-[12px] font-semibold', 'text-owes' => $maintenance['urgent'] > 0, 'text-muted' => $maintenance['urgent'] === 0])>
                @if ($maintenance['urgent'] > 0)<x-icon name="alert" :size="14" />@endif
                {{ trans_choice(':count urgent|:count urgent', $maintenance['urgent']) }}
            </p>
        </a>
    </section>

    {{-- One card per area: one column on phones, two balanced columns on desktop. --}}
    <div class="flex flex-col gap-4 lg:block lg:columns-2 lg:gap-5 lg:*:mb-5 lg:*:break-inside-avoid" wire:loading.class="opacity-60">
        <x-dashboard-card id="accounts" icon="buildings" :title="__('Client accounts')" :href="route('admin.receipts.index')" :link="__('All receipts')">
            <dl class="grid grid-cols-2 gap-x-3 gap-y-3.5">
                <x-figure :label="__('Owed now')" :cents="$accounts['outstanding']" owes :note="__(':owing of :total properties', ['owing' => $accounts['owing'], 'total' => $accounts['total']])" />
                <x-figure :label="__('Held as credit')" :cents="$accounts['credit']" />
                <x-figure :label="__('Charged in :month', ['month' => $month])" :cents="$accounts['charged_month']" />
                <x-figure :label="__('Collected from clients in :month', ['month' => $month])" :cents="$accounts['collected_month']" />
                <x-figure :label="__('Charged in :year', ['year' => $year])" :cents="$accounts['charged_year']" />
                <x-figure :label="__('Collected from clients in :year', ['year' => $year])" :cents="$accounts['collected_year']" />
            </dl>
            <dl class="grid grid-cols-2 gap-x-3 gap-y-3.5 border-t border-line pt-3.5">
                <x-figure :label="__('Clients (count)')" :value="$accounts['clients']" />
                <x-figure :label="__('Buildings (count)')" :value="$accounts['buildings']" />
                <x-figure :label="__('Units in buildings (count)')" :value="$accounts['units']" />
                <x-figure :label="__('Other properties (count)')" :value="$accounts['standalone']" />
            </dl>
            @if ($accounts['top']->isNotEmpty())
                <div class="border-t border-line pt-3.5">
                    <h3 class="text-[13.5px] font-bold">{{ __('Owing the most') }}</h3>
                    <ul class="mt-1 divide-y divide-line">
                        @foreach ($accounts['top'] as $property)
                            <li wire:key="owing-{{ $property->id }}">
                                <a href="{{ route('admin.properties.show', $property) }}" wire:navigate class="pressable flex min-h-12 items-center justify-between gap-3 py-2" data-test="owing-row">
                                    <span class="min-w-0 flex-1">
                                        <x-place :property="$property" class="block text-[14px] font-semibold wrap-anywhere" />
                                        @if ($property->owner)<bdi class="block w-fit text-[12.5px] text-muted">{{ $property->owner->name }}</bdi>@endif
                                    </span>
                                    <bdi dir="ltr" class="shrink-0 font-latin text-[14px] font-bold text-owes">{{ Money::format($property->balanceCents()) }}</bdi>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-dashboard-card>

        <x-dashboard-card id="rentals" icon="key" :title="__('Rentals')" :href="route('admin.rentals.index')" :link="__('All leases')">
            <dl class="grid grid-cols-2 gap-x-3 gap-y-3.5">
                <x-figure :label="__('Active leases (count)')" :value="$rentals['active']" :note="$rentals['upcoming'] > 0 ? __(':count starting later', ['count' => $rentals['upcoming']]) : null" />
                <x-figure :label="__('Overdue rent')" :cents="$rentals['overdue']" owes :note="$rentals['overdue_count'] > 0 ? trans_choice(':count installment|:count installments', $rentals['overdue_count']) : null" />
                <x-figure :label="__('Rent due in :month', ['month' => $month])" :cents="$rentals['due_month']" />
                <x-figure :label="__('Still to collect this month')" :cents="$rentals['due_month_left']" />
                <x-figure :label="__('Rent collected in :month', ['month' => $month])" :cents="$rentals['collected_month']" />
                <x-figure :label="__('Rent collected in :year', ['year' => $year])" :cents="$rentals['collected_year']" />
            </dl>
            @if ($rentals['to_collect']->isNotEmpty())
                <div class="border-t border-line pt-3.5">
                    <h3 class="text-[13.5px] font-bold">{{ __('Rent to collect') }}</h3>
                    <div class="mt-1">@include('partials.rent-due-list', ['leases' => $rentals['to_collect']->take(5)])</div>
                    @if ($rentals['to_collect']->count() > 5)
                        <p class="pt-1 text-[12.5px] text-muted">{{ __(':count more leases', ['count' => $rentals['to_collect']->count() - 5]) }}</p>
                    @endif
                </div>
            @endif
        </x-dashboard-card>

        <x-dashboard-card id="renewals" icon="calendar" :title="__('Renewals coming')" :href="route('admin.tracking.index', ['area' => TrackingArea::Dates->value])" :link="__('All dates')">
            <dl class="grid grid-cols-2 gap-x-3">
                <x-figure :label="__('Leases, next 60 days (count)')" :value="$renewals['leases']->count()" />
                <x-figure :label="__('Client contracts, next 30 days (count)')" :value="$renewals['contracts']->count()" />
            </dl>
            @if ($renewalCount === 0)
                <p class="border-t border-line pt-3.5 text-[14px] text-muted">{{ __('No renewals coming up.') }}</p>
            @endif
            @if ($renewals['leases']->isNotEmpty())
                <div class="border-t border-line pt-3.5">
                    <h3 class="text-[13.5px] font-bold">{{ __('Lease renewals') }}</h3>
                    <div class="mt-1">@include('partials.lease-renewals-list', ['leases' => $renewals['leases']])</div>
                </div>
            @endif
            @if ($renewals['contracts']->isNotEmpty())
                <div class="border-t border-line pt-3.5">
                    <h3 class="text-[13.5px] font-bold">{{ __('Client contracts') }}</h3>
                    <div class="mt-1">@include('partials.renewals-list', ['contracts' => $renewals['contracts']])</div>
                </div>
            @endif
        </x-dashboard-card>

        <x-dashboard-card id="maintenance" icon="wrench" :title="__('Maintenance')" :href="route('admin.maintenance.index')" :link="__('All requests')">
            <dl class="grid grid-cols-2 gap-x-3 gap-y-3.5">
                @foreach (\App\Enums\MaintenanceStatus::open() as $status)
                    <x-figure :label="__(match ($status->value) { 'submitted' => 'Submitted (count)', 'received' => 'Received (count)', 'assigned' => 'Assigned (count)', default => 'In progress (count)' })" :value="$maintenance['by_status'][$status->value]" />
                @endforeach
                <x-figure :label="__('Completed, not closed (count)')" :value="$maintenance['completed']" />
                <x-figure :label="__('Costs not charged')" :cents="$maintenance['uncharged']" :note="$maintenance['uncharged_count'] > 0 ? trans_choice(':count request|:count requests', $maintenance['uncharged_count']) : null" />
            </dl>
            @if ($maintenance['list']->isNotEmpty())
                <div class="border-t border-line pt-3.5">
                    <h3 class="text-[13.5px] font-bold">{{ __('Most urgent') }}</h3>
                    <ul class="mt-1 divide-y divide-line">
                        @foreach ($maintenance['list'] as $request)
                            <li wire:key="request-{{ $request->id }}">
                                <a href="{{ route('admin.maintenance.show', $request) }}" wire:navigate class="pressable flex min-h-12 items-center gap-3 py-2" data-test="maintenance-row">
                                    <x-icon :name="$request->category->icon()" :size="17" class="text-gold-text" />
                                    <span class="min-w-0 flex-1">
                                        <x-place :property="$request->property" common class="block text-[14px] font-semibold wrap-anywhere" />
                                        <span class="flex flex-wrap items-center gap-x-1.5 text-[12.5px] text-muted">
                                            {{ $request->category->label() }}
                                            @if ($request->priority === MaintenancePriority::Urgent)
                                                <span aria-hidden="true">·</span><x-priority-label :priority="$request->priority" />
                                            @endif
                                        </span>
                                    </span>
                                    <x-maintenance-chip :status="$request->status" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @else
                <p class="border-t border-line pt-3.5 text-[14px] text-muted">{{ __('No open requests.') }}</p>
            @endif
        </x-dashboard-card>

        <x-dashboard-card id="services" icon="briefcase" :title="__('Services by type')" :href="route('admin.services.index')" :link="__('All services')">
            <ul class="divide-y divide-line">
                @foreach ($services['types'] as $key => $row)
                    <li wire:key="service-type-{{ $key }}" class="flex items-center gap-3 py-2.5 first:pt-0" data-test="service-type-{{ $key }}">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-[11px] bg-segment text-fg-2" aria-hidden="true"><x-icon :name="$row['type']->icon()" :size="17" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-[14px] font-semibold">{{ $row['type']->label() }}</p>
                            <p class="text-[12.5px] text-muted">{{ __(':count active', ['count' => $row['active']]) }} · {{ __(':count done in :year', ['count' => $row['done'], 'year' => $year]) }}</p>
                        </div>
                        <div class="shrink-0 text-end">
                            <p class="font-latin text-[14px] font-bold"><bdi dir="ltr">{{ Money::format($row['cents']) }}</bdi></p>
                            @if ($row['due'] > 0)
                                <p class="text-[12.5px] font-semibold text-gold-text">{{ __(':count due or overdue', ['count' => $row['due']]) }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <dl class="grid grid-cols-2 gap-x-3 gap-y-3.5 border-t border-line pt-3.5">
                <x-figure :label="__('Active services (count)')" :value="$services['active']" :note="$services['due'] > 0 ? __(':count due or overdue', ['count' => $services['due']]) : null" />
                <x-figure :label="__('Cost of work done in :year', ['year' => $year])" :cents="$services['cents']" :note="trans_choice(':count job|:count jobs', $services['done'])" />
                <x-figure :label="__('Done, not charged')" :cents="$services['uncharged']" :note="$services['uncharged_count'] > 0 ? trans_choice(':count job|:count jobs', $services['uncharged_count']) : null" />
            </dl>
        </x-dashboard-card>

        <x-dashboard-card id="petty-cash" icon="wallet" :title="__('Petty cash')" :href="route('admin.petty-cash.index')" :link="__('All entries')">
            @if ($figures->isFiltered())
                <p class="text-[13px] text-muted" data-test="petty-note">{{ __('Petty cash is not tied to a property or client: the filters do not change it.') }}</p>
            @endif
            <dl class="grid grid-cols-2 gap-x-3 gap-y-3.5">
                <x-figure :label="__('With admins')" :cents="$petty['in_hand']" />
                <x-figure :label="__('Owed to admins')" :cents="$petty['owed']" />
                <x-figure :label="__('Awaiting approval')" :cents="$petty['pending']" :note="$petty['pending_count'] > 0 ? __(':count to approve', ['count' => $petty['pending_count']]) : null" />
                <x-figure :label="__('Given in :month', ['month' => $month])" :cents="$petty['given_month']" />
                <x-figure :label="__('Spent in :month', ['month' => $month])" :cents="$petty['spent_month']" />
                <x-figure :label="__('Spent in :year', ['year' => $year])" :cents="$petty['spent_year']" />
            </dl>
            @if ($petty['holders']->isNotEmpty())
                <ul class="divide-y divide-line border-t border-line pt-1.5">
                    @foreach ($petty['holders'] as $row)
                        <li wire:key="holder-{{ $row['holder']->id }}">
                            <a href="{{ route('admin.petty-cash.holder', $row['holder']) }}" wire:navigate class="pressable flex min-h-12 items-center justify-between gap-3 py-2" data-test="holder-row">
                                <span class="min-w-0 truncate text-[14px] font-semibold"><bdi>{{ $row['holder']->name }}</bdi></span>
                                <bdi dir="ltr" class="shrink-0 font-latin text-[14px] font-bold">{{ Money::format($row['balance']) }}</bdi>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-dashboard-card>
    </div>
    </div>
</div>
