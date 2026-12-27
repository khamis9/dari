<?php

use App\Enums\OptionList;
use App\Enums\PropertyType;
use App\Models\Announcement;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\Option;
use App\Models\Payment;
use App\Models\RentPayment;
use App\Models\Property;
use App\Models\ServiceItem;
use App\Support\AdminSummary;
use App\Support\Options;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Properties')] class extends Component {
    /** The grid's filter: all, one property type, or those for sale (units too). Kept in the address (?type=). */
    #[Url(except: 'all')]
    public string $type = 'all';

    public function mount(): void
    {
        $this->authorize('viewAny', Property::class);

        $this->show($this->type);
    }

    public function show(string $type): void
    {
        $this->type = in_array($type, ['all', 'sale'], true) || $this->types->contains('value', $type) ? $type : 'all';
    }

    /** The filters: buildings, the types offered for standalone properties, and any other one of them has. */
    #[Computed]
    public function types()
    {
        $used = Property::query()->topLevel()->toBase()->distinct()->pluck('type');

        return Options::all(OptionList::PropertyType)
            ->filter(fn (Option $o): bool => ($o->for_standalone && ! $o->isHidden()) || $used->contains($o->value))
            ->prepend(Options::get(OptionList::PropertyType, PropertyType::Building))
            ->values();
    }

    /**
     * Buildings and standalone properties (units are inside their building). "For sale" lists what is for
     * sale instead: standalone properties and units.
     */
    #[Computed]
    public function properties()
    {
        return Property::query()
            ->when(
                $this->type === 'sale',
                fn ($q) => $q->chargeable()->where('for_sale', true)->with('building:id,name,region,photo_path')
                    ->withSum('charges', 'amount_cents')->withSum('payments', 'amount_cents'),
                fn ($q) => $q->topLevel()->when($this->type !== 'all', fn ($one) => $one->where('type', $this->type)),
            )
            ->withCount('units')
            ->with('owner:id,name')
            ->orderBy('name')
            ->get();
    }

    #[Computed]
    public function propertiesTotal(): int
    {
        return Property::query()->topLevel()->count();
    }

    /** Desktop: the five latest payments, client payments and rent together, across all properties. */
    #[Computed]
    public function latestPayments()
    {
        $with = ['id', 'name', 'type', 'building_id', 'owner_id'];
        $latest = fn ($query) => $query->orderByDesc('payment_date')->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get();
        $row = fn ($payment, Property $property, bool $rent): array => [
            'key' => ($rent ? 'rent-' : 'payment-').$payment->id,
            'date' => $payment->payment_date,
            'order' => [$payment->payment_date->toDateString(), (string) $payment->created_at, $payment->id],
            'property' => $property,
            'cents' => $payment->amount_cents,
            'rent' => $rent,
            'url' => $rent ? route('admin.leases.show', $payment->lease_id) : route('admin.properties.show', $property),
        ];

        $payments = $latest(Payment::query()->with([
            'property' => fn ($q) => $q->select($with), 'property.building:id,name', 'property.owner:id,name',
        ]))->map(fn (Payment $payment): array => $row($payment, $payment->property, false));

        $rents = $latest(RentPayment::query()->with([
            'lease.property' => fn ($q) => $q->select($with), 'lease.property.building:id,name', 'lease.property.owner:id,name',
        ]))->map(fn (RentPayment $payment): array => $row($payment, $payment->lease->property, true));

        return collect($payments->all())->merge($rents->all())->sortByDesc('order')->take(5)->values();
    }

    /** Desktop: the three latest announcements, to a building or to one client. */
    #[Computed]
    public function recentAnnouncements()
    {
        return Announcement::query()
            ->with('property:id,name', 'client:id,name')
            ->orderByDesc('announcement_date')->orderByDesc('id')
            ->limit(3)
            ->get();
    }

    /** Yearly contracts that renew within 30 days, or should have already. */
    #[Computed]
    public function renewals()
    {
        return Contract::query()->due()->with('client:id,name')->orderBy('renews_on')->get();
    }

    /** Leases with rent overdue or due within 7 days, the most urgent first. */
    #[Computed]
    public function rentDue()
    {
        return Lease::query()
            ->whereHas('installments', fn ($q) => $q->unpaid()->whereDate('due_on', '<=', Lease::today()->addDays(Lease::DUE_SOON_DAYS)->toDateString()))
            ->with(['tenant:id,name,phone,locale', 'property.building:id,name', 'installments' => fn ($q) => $q->withSum('payments', 'amount_cents')])
            ->get()
            ->sortBy(fn (Lease $lease) => $lease->nextDueInstallment()?->due_on->toDateString())
            ->values();
    }

    /** Leases renewing within 60 days (or past their renewal date), not renewed yet. */
    #[Computed]
    public function leaseRenewals()
    {
        return Lease::query()->renewalDue()
            ->with('tenant:id,name,phone,locale', 'property.building:id,name', 'nextLease:id,previous_lease_id')
            ->orderBy('renews_on')
            ->get();
    }

    /** Services overdue or due within 7 days (follow-up payments, cleaning, pest control...), the most urgent first. */
    #[Computed]
    public function servicesDue()
    {
        return ServiceItem::query()->due()
            ->with('service.property:id,type,building_id,name', 'service.property.building:id,name', 'service.client:id,name')
            ->orderBy('due_on')->orderBy('id')
            ->get();
    }

    #[Computed]
    public function summary(): AdminSummary
    {
        return AdminSummary::make();
    }
}; ?>

@php($summary = $this->summary)

<div class="flex flex-col gap-[22px] leading-[normal] lg:gap-6">
    {{-- Greeting and global search: stacked on phones, side by side on desktop. --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between lg:gap-5">
        <x-greeting class="lg:hidden" />
        <x-greeting desktop class="max-lg:hidden" />
        <div class="flex gap-3">
            <div class="min-w-0 flex-1 lg:w-[360px] lg:flex-none"><livewire:global-search /></div>
            <x-notification-bell class="size-12 rounded-[14px] border border-border bg-surface max-lg:hidden" />
        </div>
    </div>

    <x-push-prompt />

    {{-- Desktop: the summary figures in a row of cards, the first one black with the logo watermark. --}}
    <section class="grid grid-cols-2 gap-4 max-lg:hidden xl:grid-cols-4" aria-label="{{ __('Summary') }}" data-test="summary-desktop">
        <div class="relative isolate overflow-hidden rounded-[20px] bg-ink p-5 text-on-ink ring-1 ring-ink-edge">
            <img src="/brand/dari/dari-mark-white.svg" alt="" aria-hidden="true" class="pointer-events-none absolute -end-[18px] -top-3 -z-10 h-auto w-[120px] opacity-35 select-none">
            <p class="text-[13px] text-on-ink-muted">{{ __('Outstanding across properties') }}</p>
            <p class="mt-2 font-latin text-[32px] font-extrabold tracking-[-1px]">
                <x-amount :cents="$summary->outstandingCents" cents-class="text-[20px] text-on-ink-muted" />
            </p>
            {{-- Rent is not in the figure above: say so, with what tenants are late with. --}}
            @if ($summary->overdueRentCents > 0)
                <p class="mt-1 text-[12.5px] text-on-ink-muted" data-test="overdue-rent">{!! __('Plus overdue rent: :amount', ['amount' => '<bdi dir="ltr" class="font-latin font-bold text-gold">'.e(\App\Support\Money::format($summary->overdueRentCents)).'</bdi>']) !!}</p>
            @endif
        </div>
        <div class="rounded-[20px] bg-surface p-5 shadow-hairline">
            <p class="text-[13px] text-muted">{{ __('Collected in :month', ['month' => $summary->month->translatedFormat('F')]) }}</p>
            <p class="mt-2 font-latin text-[32px] font-extrabold tracking-[-1px]">
                <x-amount :cents="$summary->collectedThisMonthCents" cents-class="text-[20px] text-muted" />
            </p>
        </div>
        <div class="rounded-[20px] bg-surface p-5 shadow-hairline">
            <p class="text-[13px] text-muted">{{ __('Properties owing (count)') }}</p>
            <p class="mt-2 flex items-baseline gap-1.5 text-[32px] font-extrabold tracking-[-1px]">
                <span @class(['font-latin', 'text-owes' => $summary->propertiesOwing > 0])>{{ $summary->propertiesOwing }}</span>
                <span class="text-[18px] font-semibold tracking-normal text-muted">{{ __('of :total', ['total' => $summary->propertiesTotal]) }}</span>
            </p>
        </div>
        <div class="rounded-[20px] bg-surface p-5 shadow-hairline">
            <p class="text-[13px] text-muted">{{ __('Properties managed (count)') }}</p>
            <p class="mt-2 font-latin text-[32px] font-extrabold tracking-[-1px]">{{ $this->propertiesTotal }}</p>
        </div>
    </section>

    {{-- Summary card: black, the logo as a watermark cut off by the top end corner. --}}
    <section class="relative isolate overflow-hidden rounded-[22px] bg-ink p-5 text-on-ink ring-1 ring-ink-edge lg:hidden" aria-labelledby="summary-outstanding" data-test="summary">
        <img src="/brand/dari/dari-mark-white.svg" alt="" aria-hidden="true" class="pointer-events-none absolute -end-[22px] -top-[16px] -z-10 h-auto w-32 opacity-45 select-none">
        <p id="summary-outstanding" class="text-[13px] font-medium text-on-ink-muted">{{ __('Outstanding across properties') }}</p>
        <p class="mt-1.5 font-latin text-[36px] font-extrabold tracking-[-1px]">
            <x-amount :cents="$summary->outstandingCents" cents-class="text-[22px] text-on-ink-muted" />
        </p>
        @if ($summary->overdueRentCents > 0)
            <p class="mt-1 text-[13px] text-on-ink-muted">{!! __('Plus overdue rent: :amount', ['amount' => '<bdi dir="ltr" class="font-latin font-bold text-gold">'.e(\App\Support\Money::format($summary->overdueRentCents)).'</bdi>']) !!}</p>
        @endif
        <div class="mt-4 grid grid-cols-2 gap-3 border-t border-gold/30 pt-3.5">
            {{-- Opens the collection log (every receipt, who collected it). --}}
            <a href="{{ route('admin.receipts.index') }}" wire:navigate class="-m-1.5 rounded-xl p-1.5 transition-colors hover:bg-white/5" data-test="collected-link">
                <p class="flex items-center gap-1 text-[12px] text-on-ink-muted">{{ __('Collected in :month', ['month' => $summary->month->translatedFormat('F')]) }}<x-icon name="forward" :size="13" /></p>
                <p class="mt-0.5 font-latin text-[17px] font-bold text-gold"><bdi dir="ltr">{{ \App\Support\Money::format($summary->collectedThisMonthCents) }}</bdi></p>
            </a>
            <div>
                <p class="text-[12px] text-on-ink-muted">{{ __('Properties owing (count)') }}</p>
                <p class="mt-0.5 text-[17px] font-bold text-gold">{{ __(':owing of :total', ['owing' => $summary->propertiesOwing, 'total' => $summary->propertiesTotal]) }}</p>
            </div>
        </div>
        {{-- Every other figure (desktop: "Dashboard" in the sidebar). --}}
        <a href="{{ route('admin.dashboard') }}" wire:navigate class="-mx-1.5 -mb-2 mt-2 flex min-h-11 items-center justify-between gap-3 rounded-xl px-1.5 text-[13.5px] font-semibold transition-colors hover:bg-white/5" data-test="dashboard-link">
            <span class="flex items-center gap-2"><x-icon name="chart" :size="17" class="text-gold" />{{ __('Dashboard') }}</span>
            <x-icon name="forward" :size="15" class="text-on-ink-muted" />
        </a>
    </section>

    {{-- Phones: services to do or pay, above the grid (desktop: a panel further down). --}}
    @if ($this->servicesDue->isNotEmpty())
        <section class="rounded-[20px] bg-surface px-4 py-3.5 shadow-hairline lg:hidden" aria-labelledby="services-due" data-test="services-due">
            <h2 id="services-due" class="flex items-center gap-2 text-[16px] font-bold">
                <x-icon name="briefcase" :size="18" class="text-owes" />{{ __('Services due') }}
            </h2>
            @include('partials.services-due-list', ['items' => $this->servicesDue])
        </section>
    @endif

    {{-- Phones: rent to collect and leases to renew, above the grid (desktop: panels further down). --}}
    @if ($this->rentDue->isNotEmpty())
        <section class="rounded-[20px] bg-surface px-4 py-3.5 shadow-hairline lg:hidden" aria-labelledby="rent-due" data-test="rent-due">
            <h2 id="rent-due" class="flex items-center gap-2 text-[16px] font-bold">
                <x-icon name="cash" :size="18" class="text-owes" />{{ __('Rent due') }}
            </h2>
            @include('partials.rent-due-list', ['leases' => $this->rentDue])
        </section>
    @endif
    @if ($this->leaseRenewals->isNotEmpty())
        <section class="rounded-[20px] bg-surface px-4 py-3.5 shadow-hairline lg:hidden" aria-labelledby="lease-renewals" data-test="lease-renewals">
            <h2 id="lease-renewals" class="flex items-center gap-2 text-[16px] font-bold">
                <x-icon name="key" :size="18" class="text-owes" />{{ __('Lease renewals') }}
            </h2>
            @include('partials.lease-renewals-list', ['leases' => $this->leaseRenewals])
        </section>
    @endif

    {{-- Phones: yearly contracts to renew, above the grid (desktop: a panel further down). --}}
    @if ($this->renewals->isNotEmpty())
        <section class="rounded-[20px] bg-surface px-4 py-3.5 shadow-hairline lg:hidden" aria-labelledby="renewals-due" data-test="renewals">
            <h2 id="renewals-due" class="flex items-center gap-2 text-[16px] font-bold">
                <x-icon name="clock" :size="18" class="text-owes" />{{ __('Renewals due') }}
            </h2>
            @include('partials.renewals-list', ['contracts' => $this->renewals])
        </section>
    @endif

    <section class="flex flex-col gap-3.5">
        <div class="flex items-center justify-between gap-3">
            <h2 class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3] lg:text-[20px]">{{ __('Your properties') }}</h2>
            <x-button size="sm" icon="plus" :icon-stroke="2.2" icon-class="text-white lg:text-gold" :href="route('admin.properties.create')" aria-label="{{ __('Add property') }}">
                <span class="lg:hidden">{{ __('Add') }}</span><span class="max-lg:hidden">{{ __('Add property') }}</span>
            </x-button>
        </div>

        @if ($this->propertiesTotal > 0)
            <div role="group" aria-label="{{ __('Show') }}" class="flex flex-wrap gap-1.5" data-test="type-filters">
                @foreach (['all' => __('All'), ...$this->types->mapWithKeys(fn ($t) => [$t->value => $t->pluralLabel()])->all(), 'sale' => __('For sale')] as $key => $label)
                    <button type="button" wire:click="show('{{ $key }}')" data-test="type-{{ $key }}" aria-pressed="{{ $type === $key ? 'true' : 'false' }}"
                            class="h-9 rounded-full bg-segment px-3.5 text-[13px] font-semibold text-muted transition-colors hover:text-fg aria-pressed:bg-ink aria-pressed:font-bold aria-pressed:text-gold">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        @endif

        @if ($this->properties->isEmpty())
            <x-empty-state icon="buildings">{{ $this->propertiesTotal > 0 ? __('No properties of this type.') : __('No properties yet.') }}</x-empty-state>
        @else
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 lg:gap-4 xl:grid-cols-4">
                @foreach ($this->properties as $property)
                    {{-- A unit (only in "For sale"): its own balance, its building's name, photo and region. --}}
                    @php($due = $property->isUnit() ? max(0, $property->balanceCents()) : $summary->dueFor($property->id))
                    <a href="{{ $property->isBuilding() ? route('admin.buildings.show', $property) : route('admin.properties.show', $property) }}" wire:navigate wire:key="property-{{ $property->id }}"
                       class="pressable flex min-w-0 flex-col overflow-hidden rounded-[18px] bg-surface shadow-card" data-test="property-card">
                        <x-property-photo :property="$property->isUnit() ? $property->building : $property" class="aspect-square w-full lg:aspect-auto lg:h-[150px]" />
                        <div class="flex flex-col gap-2 px-3 pt-3 pb-3.5 lg:px-4 lg:pt-3.5 lg:pb-4">
                            <div class="min-w-0">
                                <p class="line-clamp-2 text-[15px] leading-[1.25] font-bold wrap-anywhere" dir="auto">@if ($property->isUnit())<x-place :property="$property" />@else{{ $property->name }}@endif</p>
                                <p class="mt-0.5 line-clamp-2 text-[12.5px] text-muted wrap-anywhere">
                                    @if ($property->isBuilding())
                                        {{ $property->region?->label() ?? $property->type->label() }} · {{ trans_choice(':count unit|:count units', $property->units_count) }}
                                    @else
                                        {{ $property->type->label() }}@if ($region = $property->effectiveRegion()) · {{ $region->label() }}@endif
                                        @if ($property->owner) · <bdi>{{ $property->owner->name }}</bdi>@endif
                                    @endif
                                </p>
                            </div>
                            <x-sale-chip :property="$property" price class="self-start" />
                            @if ($due > 0)
                                <x-status-chip owes class="self-start">
                                    {!! __(':amount due', ['amount' => '<bdi dir="ltr" class="font-latin">'.e(\App\Support\Money::compact($due)).'</bdi>']) !!}
                                </x-status-chip>
                            @else
                                <x-status-chip class="self-start">{{ __('All settled') }}</x-status-chip>
                            @endif
                        </div>
                    </a>
                @endforeach

                {{-- Desktop: one more tile at the end of the grid to add a property. --}}
                <a href="{{ route('admin.properties.create') }}" wire:navigate aria-hidden="true" tabindex="-1"
                   class="flex min-h-[230px] flex-col items-center justify-center gap-2 rounded-[18px] border-[1.5px] border-dashed border-zinc-300 text-[14px] font-semibold text-muted transition-colors hover:border-fg/40 hover:text-fg max-lg:hidden dark:border-zinc-600">
                    <x-icon name="plus" :size="26" :stroke="1.8" />
                    {{ __('Add property') }}
                </a>
            </div>
        @endif
    </section>

    {{-- Desktop: what happened lately, side by side under the properties. --}}
    <div class="grid grid-cols-[minmax(0,3fr)_minmax(0,2fr)] items-start gap-4 max-lg:hidden">
        <section class="rounded-[20px] bg-surface px-[22px] py-5 shadow-hairline" aria-labelledby="latest-payments" data-test="latest-payments">
            <div class="mb-2.5 flex items-center justify-between gap-3">
                <h2 id="latest-payments" class="text-[17px] font-bold">{{ __('Latest payments') }}</h2>
                <a href="{{ route('admin.receipts.index') }}" wire:navigate class="inline-flex items-center gap-1 rounded-md text-[13.5px] font-semibold text-fg hover:underline" data-test="all-receipts">
                    {{ __('All receipts') }}<x-icon name="forward" :size="15" class="text-muted" />
                </a>
            </div>
            @if ($this->latestPayments->isEmpty())
                <p class="border-t border-line pt-3 text-[14px] text-muted">{{ __('Nothing here yet.') }}</p>
            @else
                <table class="w-full border-collapse text-[14px]">
                    <thead>
                        <tr class="text-[12.5px] text-muted">
                            <th scope="col" class="py-2 pe-3 text-start font-semibold">{{ __('Date') }}</th>
                            <th scope="col" class="py-2 pe-3 text-start font-semibold">{{ __('Client') }}</th>
                            <th scope="col" class="py-2 pe-3 text-start font-semibold">{{ __('Property') }}</th>
                            <th scope="col" class="py-2 text-end font-semibold">{{ __('Amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->latestPayments as $payment)
                            {{-- The whole row opens the property (a rent payment: its lease): the client's link is stretched over it. --}}
                            <tr wire:key="latest-{{ $payment['key'] }}" class="relative border-t border-line transition-colors hover:bg-fg/[.03]">
                                <td class="py-[11px] pe-3 whitespace-nowrap text-muted">{{ $payment['date']->translatedFormat('j M') }}</td>
                                <td class="py-[11px] pe-3 font-semibold">
                                    <a href="{{ $payment['url'] }}" wire:navigate class="rounded-md after:absolute after:inset-0"><bdi>{{ $payment['property']->owner?->name ?? __('No client') }}</bdi></a>
                                </td>
                                <td class="py-[11px] pe-3 text-fg-2">
                                    <bdi>@if ($payment['property']->isUnit()){{ $payment['property']->building->name }} <span class="font-latin whitespace-nowrap">{{ $payment['property']->name }}</span>@else{{ $payment['property']->name }}@endif</bdi>
                                    @if ($payment['rent'])
                                        <span class="ms-1.5 inline-flex rounded-full bg-gold-tint px-2 py-0.5 text-[12px] font-semibold whitespace-nowrap text-gold-text" data-test="rent-mark">{{ __('Rent (payment mark)') }}</span>
                                    @endif
                                </td>
                                <td class="py-[11px] text-end font-latin font-bold whitespace-nowrap text-ok"><bdi dir="ltr">{{ \App\Support\Money::format($payment['cents']) }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="flex flex-col gap-4">
        @if ($this->servicesDue->isNotEmpty())
            <section class="rounded-[20px] bg-surface px-[22px] py-5 shadow-hairline" aria-labelledby="services-due-desktop" data-test="services-due-desktop">
                <div class="mb-1 flex items-center justify-between gap-3">
                    <h2 id="services-due-desktop" class="flex items-center gap-2 text-[17px] font-bold">
                        <x-icon name="briefcase" :size="18" class="text-owes" />{{ __('Services due') }}
                    </h2>
                    <a href="{{ route('admin.services.index', ['filter' => 'due']) }}" wire:navigate class="inline-flex items-center gap-1 rounded-md text-[13.5px] font-semibold text-fg hover:underline">
                        {{ __('Services') }}<x-icon name="forward" :size="15" class="text-muted" />
                    </a>
                </div>
                @include('partials.services-due-list', ['items' => $this->servicesDue])
            </section>
        @endif
        @if ($this->rentDue->isNotEmpty())
            <section class="rounded-[20px] bg-surface px-[22px] py-5 shadow-hairline" aria-labelledby="rent-due-desktop" data-test="rent-due-desktop">
                <div class="mb-1 flex items-center justify-between gap-3">
                    <h2 id="rent-due-desktop" class="flex items-center gap-2 text-[17px] font-bold">
                        <x-icon name="cash" :size="18" class="text-owes" />{{ __('Rent due') }}
                    </h2>
                    <a href="{{ route('admin.rentals.index') }}" wire:navigate class="inline-flex items-center gap-1 rounded-md text-[13.5px] font-semibold text-fg hover:underline">
                        {{ __('Rentals') }}<x-icon name="forward" :size="15" class="text-muted" />
                    </a>
                </div>
                @include('partials.rent-due-list', ['leases' => $this->rentDue])
            </section>
        @endif
        @if ($this->leaseRenewals->isNotEmpty())
            <section class="rounded-[20px] bg-surface px-[22px] py-5 shadow-hairline" aria-labelledby="lease-renewals-desktop" data-test="lease-renewals-desktop">
                <h2 id="lease-renewals-desktop" class="mb-1 flex items-center gap-2 text-[17px] font-bold">
                    <x-icon name="key" :size="18" class="text-owes" />{{ __('Lease renewals') }}
                </h2>
                @include('partials.lease-renewals-list', ['leases' => $this->leaseRenewals])
            </section>
        @endif
        @if ($this->renewals->isNotEmpty())
            <section class="rounded-[20px] bg-surface px-[22px] py-5 shadow-hairline" aria-labelledby="renewals-due-desktop" data-test="renewals-desktop">
                <h2 id="renewals-due-desktop" class="mb-1 flex items-center gap-2 text-[17px] font-bold">
                    <x-icon name="clock" :size="18" class="text-owes" />{{ __('Renewals due') }}
                </h2>
                @include('partials.renewals-list', ['contracts' => $this->renewals])
            </section>
        @endif
        <section class="rounded-[20px] bg-surface px-[22px] py-5 shadow-hairline" aria-labelledby="recent-announcements" data-test="recent-announcements">
            <h2 id="recent-announcements" class="mb-2.5 text-[17px] font-bold">{{ __('Recent announcements') }}</h2>
            @if ($this->recentAnnouncements->isEmpty())
                <p class="border-t border-line pt-3 text-[14px] text-muted">{{ __('Nothing here yet.') }}</p>
            @else
                <ul class="divide-y divide-line border-t border-line">
                    @foreach ($this->recentAnnouncements as $announcement)
                        <li wire:key="recent-announcement-{{ $announcement->id }}">
                            <a href="{{ route('admin.announcements.edit', $announcement) }}" wire:navigate class="flex items-start justify-between gap-2.5 py-[11px] transition-colors hover:bg-fg/[.03]">
                                <span class="min-w-0">
                                    <span class="block text-[14px] font-semibold wrap-anywhere"><bdi>{{ $announcement->title }}</bdi></span>
                                    {{-- A personal announcement has no building: its client's name instead. --}}
                                    <span class="mt-0.5 block text-[12.5px] text-muted wrap-anywhere"><bdi>{{ $announcement->property?->name ?? __('Only for :name', ['name' => $announcement->client?->name]) }}</bdi></span>
                                </span>
                                <span class="shrink-0 text-[12.5px] text-muted">{{ $announcement->announcement_date->translatedFormat('j M') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
        </div>
    </div>
</div>
