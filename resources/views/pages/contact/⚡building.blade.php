<?php

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
| A building as its contacts see it, read only.
| - A concierge, or the responsible appointed by the company: its photo, where it is and its announcements. No units,
|   no clients, no amounts.
| - The owners' union responsible: its units with their clients, announcements and maintenance too and, only while the
|   admin lets them see its accounts, its expenses, payments and what each unit owes. That permission is asked again on
|   every request; without it no amount is even read.
*/
new #[Title('Building')] class extends Component {
    public Property $building;

    /** The open tab, kept in the address (?tab=) so Back returns to it. Switching happens in the browser. */
    #[Url(except: 'units')]
    public string $tab = 'units';

    public function mount(): void
    {
        $this->authorize('viewAsContact', $this->building);
    }

    public function hydrate(): void
    {
        $this->authorize('viewAsContact', $this->building);
    }

    #[Computed]
    public function isResponsible(): bool
    {
        return $this->building->hasUnionResponsible(Auth::user());
    }

    #[Computed]
    public function seesAccounts(): bool
    {
        return Gate::allows('viewAccounts', $this->building);
    }

    /** @return array<string, string> */
    #[Computed]
    public function tabs(): array
    {
        return [
            'units' => __('Units'),
            ...($this->seesAccounts ? ['expenses' => __('Expenses'), 'payments' => __('Payments')] : []),
            'announcements' => __('Notices'),
            'maintenance' => __('Maintenance'),
        ];
    }

    #[Computed]
    public function announcements()
    {
        return $this->building->announcements()->orderByDesc('announcement_date')->orderByDesc('id')->get();
    }

    /** Its units and whose they are; the client's phone and the balance only with the accounts. */
    #[Computed]
    public function units()
    {
        return $this->building->units()
            ->select('id', 'type', 'building_id', 'owner_id', 'name', 'floor', 'area')
            ->with($this->seesAccounts ? 'owner:id,name,phone' : 'owner:id,name')
            ->when($this->seesAccounts, fn ($units) => $units->withSum('charges', 'amount_cents')->withSum('payments', 'amount_cents'))
            ->orderBy('floor')->orderBy('name')
            ->get();
    }

    /** The building's and its units'. Never loaded here: the notes and the cost, which are the admin's. */
    #[Computed]
    public function requests()
    {
        return MaintenanceRequest::query()
            ->whereIn('property_id', Property::query()->select('id')->where('id', $this->building->id)->orWhere('building_id', $this->building->id))
            ->select('id', 'property_id', 'category', 'priority', 'description', 'status', 'created_at')
            ->with('property:id,type,building_id,name', 'property.building:id,name')
            ->orderByDesc('id')
            ->get()
            // The open ones first.
            ->sortByDesc(fn (MaintenanceRequest $request): bool => $request->status->isOpen())
            ->values();
    }

    /** The building's own expenses: never what one client alone is charged (a yearly fee, a repair in their unit). */
    #[Computed]
    public function expenses()
    {
        $this->authorize('viewAccounts', $this->building);

        return $this->building->expenses()->orderByDesc('expense_date')->orderByDesc('id')->get();
    }

    /** What its units paid, without the admin's notes. */
    #[Computed]
    public function payments()
    {
        $this->authorize('viewAccounts', $this->building);

        return Payment::query()
            ->whereIn('property_id', $this->building->units()->select('id'))
            ->select('id', 'property_id', 'amount_cents', 'payment_date')
            ->with('property:id,name,type,building_id,owner_id', 'property.owner:id,name')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->get();
    }

    #[Computed]
    public function totalArea(): string
    {
        return Property::displayArea(Property::unitsToArea($this->units->sum(fn (Property $u): int => Property::areaUnits($u->area))));
    }

    #[Computed]
    public function dueCents(): int
    {
        $this->authorize('viewAccounts', $this->building);

        return Property::dueCents($this->units);
    }
}; ?>

@php
    $responsible = $this->isResponsible;
    // A client's home is their own account; a responsible's buildings are on their portfolio.
    $back = auth()->user()->isClient() && ! $responsible ? route('client.home') : route('contact.home');
    $backLabel = $responsible ? __('My buildings') : __('Home');
    $where = collect([$building->region?->label(), $building->location])->filter()->implode(' · ');
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$backLabel" :crumbs="[[$backLabel, $back], [$building->name, null]]">
        @if ($responsible)
            <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('maintenance.create', ['property' => $building->id])" data-test="new-request">{{ __('New request') }}</x-button>
        @endif
    </x-top-bar>

    <div class="flex flex-col gap-5 pt-1">
        <section class="relative h-[200px] overflow-hidden rounded-[22px] lg:h-[250px]">
            <x-property-photo :property="$building" variant="hero" class="absolute inset-0 size-full" />
            <div class="absolute inset-0 bg-[linear-gradient(180deg,rgba(17,17,17,0)_35%,rgba(17,17,17,0.85)_100%)]"></div>
            <div class="absolute inset-x-[18px] bottom-4 text-[#FFFFFF]">
                <h1 class="text-[26px] leading-[1.15] font-extrabold wrap-anywhere ltr:tracking-[-0.6px] rtl:font-bold rtl:leading-[1.3]" dir="auto">{{ $building->name }}</h1>
                @if ($where !== '')
                    <p class="mt-1 flex items-center gap-[5px] text-[13.5px] text-[#F7EFDB]">
                        <x-icon name="pin" :size="14" />
                        <span class="min-w-0 truncate"><bdi>{{ $where }}</bdi></span>
                    </p>
                @endif
            </div>
        </section>

        <div class="flex items-center justify-between gap-3">
            <p class="min-w-0 text-[13.5px] text-muted" data-test="contact-role">
                {{ match (true) {
                    $responsible => __('Building responsible, owners\' union'),
                    $building->concierge_id === auth()->id() => __('You are the building keeper here.'),
                    default => __('Building responsible, appointed by the company'),
                } }}
            </p>
            @if ($responsible)
                <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('maintenance.create', ['property' => $building->id])" class="max-lg:hidden">{{ __('New request') }}</x-button>
            @endif
        </div>

        @if ($responsible)
            @include('partials.responsible-building')
        @else
            <section class="flex flex-col gap-3" aria-labelledby="announcements">
                <div class="flex items-center gap-2">
                    <x-icon name="megaphone" :size="20" />
                    <h2 id="announcements" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Announcements') }}</h2>
                </div>

                @include('partials.contact-announcements', ['announcements' => $this->announcements, 'showBuilding' => false])
            </section>
        @endif
    </div>
</div>
