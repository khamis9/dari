<?php

use App\Livewire\Concerns\ManagesAccountAccess;
use App\Models\Announcement;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use App\Support\Money;
use App\Support\Portfolio;
use App\Support\WhatsApp;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A client: where everything starts. Their contract (with the yearly renewal), their properties
| (units in buildings and standalone properties) with balances, login access and personal announcements.
*/
new #[Title('Client')] class extends Component {
    use ManagesAccountAccess;

    public User $client;

    public function mount(User $client): void
    {
        // Only client accounts (404 for an admin's or a concierge's id).
        $this->authorize('update', $client);

        $this->client = $client->load('contract.feeProperty.building');

        $this->takeFlashedInvite();
    }

    /** Their properties, each with its balance; units first, by building. */
    #[Computed]
    public function properties()
    {
        return $this->client->properties()
            ->with('building:id,name')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->orderBy('building_id')->orderBy('name')
            ->get();
    }

    #[Computed]
    public function balanceCents(): int
    {
        return $this->properties->sum(fn (Property $p) => $p->balanceCents());
    }

    /** What they are responsible for on behalf of the owners' union, if anything. */
    #[Computed]
    public function portfolio(): Portfolio
    {
        return Portfolio::of($this->client);
    }

    /** Services for them or for one of their properties. */
    #[Computed]
    public function services()
    {
        return Service::query()
            ->where(fn ($q) => $q->where('client_id', $this->client->id)->orWhereIn('property_id', $this->client->properties()->select('id')))
            ->with('openItem', 'client:id,name', 'property:id,type,building_id,name', 'property.building:id,name')
            ->inOrder()->get();
    }

    /** Personal announcements: only this client sees them. */
    #[Computed]
    public function announcements()
    {
        return Announcement::where('client_id', $this->client->id)->withCount('photos')->orderByDesc('announcement_date')->orderByDesc('id')->get();
    }

    /** The client renewed their yearly contract: the next year's fee is charged, the date moves on a year. */
    public function renew(): void
    {
        $this->authorize('update', $this->client);

        $contract = $this->client->contract;
        abort_unless($contract?->isYearly() && $contract->renews_on !== null, 404);

        $contract->renew();

        $this->client->load('contract.feeProperty.building');
        unset($this->properties, $this->balanceCents);

        Flux::toast(variant: 'success', text: __('Contract renewed until :date.', ['date' => $contract->renews_on->translatedFormat('j F Y')]));
    }

    protected function accountUser(): User
    {
        return $this->client;
    }

    protected function authorizeAccountAccess(): void
    {
        $this->authorize('update', $this->client);
    }
}; ?>

@php
    $contract = $client->contract;
    $balance = $this->balanceCents;
    $reminder = $balance > 0 ? WhatsApp::clientReminderUrl($client->setRelation('properties', $this->properties)) : null;
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.clients.index')" :label="__('Clients')"
               :crumbs="[[__('Clients'), route('admin.clients.index')], [$client->name, null]]">
        <x-button variant="link" size="sm" :href="route('admin.clients.edit', $client)">{{ __('Edit') }}</x-button>
    </x-top-bar>

    <x-page-header :title="$client->name" class="mb-5 max-lg:hidden">
        <x-slot:description><bdi dir="ltr">{{ User::displayPhone($client->phone) }}</bdi></x-slot:description>
        <x-button variant="link" size="sm" :href="route('admin.clients.edit', $client)">{{ __('Edit') }}</x-button>
        <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.properties.create', ['client' => $client->id, 'type' => 'apartment'])">{{ __('Add property') }}</x-button>
    </x-page-header>

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="contents lg:grid lg:grid-cols-2 lg:items-start lg:gap-4 xl:flex xl:flex-col xl:items-stretch">
            <section class="flex items-center gap-3.5 lg:hidden">
                <span class="flex size-[60px] shrink-0 items-center justify-center rounded-full bg-gold-tint text-[22px] font-bold text-gold-text" aria-hidden="true">{{ $client->initial() }}</span>
                <div class="min-w-0">
                    <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $client->name }}</bdi></h1>
                    <p class="mt-[3px] flex flex-wrap items-center gap-2 text-[13.5px] text-muted">
                        <bdi dir="ltr">{{ User::displayPhone($client->phone) }}</bdi>
                        <x-account-status :user="$client" />
                    </p>
                </div>
            </section>

            {{-- Balance across all their properties, with the reminder when they owe. --}}
            <section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-raised">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[13px] font-medium text-muted">{{ $this->properties->count() > 1 ? __('Net balance') : __('Balance') }}</p>
                        <p @class(['mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]', 'text-owes' => $balance > 0, 'text-ok' => $balance <= 0])
                           data-balance="{{ $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled') }}">
                            <x-amount :cents="$balance" cents-class="text-[22px]" />
                        </p>
                    </div>
                    <x-status-chip :owes="$balance > 0" size="md" class="mt-1">
                        {{ $balance > 0 ? __('Due') : ($balance < 0 ? __('Credit') : __('Settled')) }}
                    </x-status-chip>
                </div>
                @if ($reminder)
                    <x-button icon="whatsapp" class="h-12!" :href="$reminder" target="_blank" rel="noopener" data-test="whatsapp-reminder">{{ __('Send WhatsApp reminder') }}</x-button>
                @else
                    <x-button icon="whatsapp" variant="link" :href="WhatsApp::chatUrl($client)" target="_blank" rel="noopener">{{ __('Open WhatsApp chat') }}</x-button>
                @endif
            </section>

            <livewire:account-statement :client="$client" wire:key="statement-{{ $client->id }}" />

            {{-- Contract: yearly (renewal date, optional fee charged to one property) or one-time. --}}
            <section class="flex flex-col gap-3.5 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="contract" data-test="contract">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="contract" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Contract') }}</h2>
                    <x-contract-chip :contract="$contract" />
                </div>

                @if ($contract === null)
                    <p class="text-[14px] leading-relaxed text-muted">{{ __('No contract is set for this client yet.') }}</p>
                    <x-button icon="plus" :href="route('admin.clients.edit', $client)" data-test="set-contract">{{ __('Set contract') }}</x-button>
                @else
                    <dl class="divide-y divide-line">
                        <div class="flex min-h-10 items-center justify-between gap-4 py-2">
                            <dt class="text-[13.5px] text-muted">{{ __('Type') }}</dt>
                            <dd class="text-[14px] font-semibold">{{ $contract->type->label() }}</dd>
                        </div>
                        <div class="flex min-h-10 items-center justify-between gap-4 py-2">
                            <dt class="text-[13.5px] text-muted">{{ __('Start date') }}</dt>
                            <dd class="text-[14px] font-semibold">{{ $contract->starts_on->translatedFormat('j M Y') }}</dd>
                        </div>
                        @if ($contract->isYearly())
                            <div class="flex min-h-10 items-center justify-between gap-4 py-2">
                                <dt class="text-[13.5px] text-muted">{{ __('Renewal date') }}</dt>
                                <dd @class(['text-[14px] font-semibold', 'text-owes' => $contract->isDue()]) data-test="renews-on">{{ $contract->renews_on?->translatedFormat('j M Y') }}</dd>
                            </div>
                            <div class="flex min-h-10 items-center justify-between gap-4 py-2">
                                <dt class="text-[13.5px] text-muted">{{ __('Yearly fee') }}</dt>
                                <dd class="text-end text-[14px] font-semibold">
                                    @if ($contract->hasFee())
                                        <bdi dir="ltr" class="font-latin">{{ Money::format($contract->yearly_fee_cents) }}</bdi>
                                        <span class="block text-[12.5px] font-normal text-muted"><bdi>{{ __('Charged to :property', ['property' => $contract->feeProperty->fullLabel()]) }}</bdi></span>
                                    @else
                                        <span class="text-muted">{{ __('None') }}</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>

                    @if ($contract->isYearly() && $contract->renews_on)
                        <div class="flex flex-col gap-2.5">
                            @if ($contract->isDue())
                                <x-button icon="whatsapp" :href="WhatsApp::renewalUrl($contract)" target="_blank" rel="noopener" data-test="renewal-reminder">{{ __('Send renewal reminder') }}</x-button>
                            @endif
                            <x-button variant="link" icon="check" wire:click="renew" data-test="renewed"
                                      wire:confirm="{{ $contract->hasFee()
                                          ? __('Mark the contract as renewed? The yearly fee of :amount is charged and the renewal date moves one year on.', ['amount' => Money::format($contract->yearly_fee_cents)])
                                          : __('Mark the contract as renewed? The renewal date moves one year on.') }}">{{ __('Renewed') }}</x-button>
                        </div>
                    @endif

                    <div class="border-t border-line pt-3.5">
                        <livewire:attachments :record="$contract" inside :heading="__('Contract documents')" wire:key="contract-documents-{{ $contract->id }}" />
                    </div>
                @endif
            </section>
        </div>

        <div class="flex flex-col gap-[18px] lg:gap-5">
            <section class="flex flex-col gap-2.5" aria-labelledby="client-properties">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="client-properties" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Properties') }}</h2>
                    <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.properties.create', ['client' => $client->id, 'type' => 'apartment'])" class="lg:hidden" data-test="add-property">{{ __('Add property') }}</x-button>
                </div>

                @if ($this->properties->isEmpty())
                    <x-empty-state icon="buildings">{{ __('No properties yet.') }}</x-empty-state>
                @else
                    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                        @foreach ($this->properties as $property)
                            @php($owed = $property->balanceCents())
                            <li wire:key="client-property-{{ $property->id }}">
                                <a href="{{ route('admin.properties.show', $property) }}" wire:navigate class="pressable flex items-center gap-3 py-3.5">
                                    @if ($property->isUnit())
                                        <x-unit-tile :number="$property->name" />
                                    @else
                                        <x-property-photo :property="$property" class="size-[46px] shrink-0 rounded-[14px]" />
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-[15px] font-bold"><bdi>{{ $property->isUnit() ? $property->building->name : $property->name }}</bdi></p>
                                        <p class="mt-0.5 truncate text-[12.5px] text-muted">{{ $property->isUnit() ? $property->label() : $property->type->label() }}</p>
                                        <x-sale-chip :property="$property" class="mt-1" />
                                    </div>
                                    {{-- A credit has its minus, so that the rows add up to the balance above. --}}
                                    <div @class(['shrink-0 text-end', 'text-owes' => $owed > 0, 'text-ok' => $owed <= 0]) data-test="client-property-balance">
                                        <p class="font-latin text-[15px] font-extrabold"><bdi dir="ltr">{{ $owed < 0 ? '−'.Money::format(-$owed) : Money::format($owed) }}</bdi></p>
                                        @if ($owed < 0)<p class="mt-0.5 text-[12.5px] font-semibold">{{ __('Credit') }}</p>@endif
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Also responsible for buildings, from the owners' union: the portfolio as they see it. --}}
            @if ($this->portfolio->buildings->isNotEmpty())
                <section class="flex flex-col gap-2.5" aria-labelledby="client-portfolio" data-test="client-portfolio">
                    <h2 id="client-portfolio" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Building responsible, owners\' union') }}</h2>
                    <x-portfolio :portfolio="$this->portfolio" admin />
                </section>
            @endif

            @include('partials.services-panel', ['services' => $this->services, 'places' => true, 'create' => route('admin.services.create', ['client' => $client->id])])

            <x-account-access :user="$client" :invite-url="$inviteUrl" :temporary-password="$temporaryPassword" />

            <section class="flex flex-col gap-3 lg:grid lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center lg:gap-x-4" aria-labelledby="personal-announcements">
                <div>
                    <h2 id="personal-announcements" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Personal announcements') }}</h2>
                    <p class="mt-1 text-[14px] text-muted">{{ __('Only this client sees them.') }}</p>
                </div>
                <x-button icon="plus" :href="route('admin.clients.announcements.create', $client)" class="w-full lg:w-auto">{{ __('Add announcement') }}</x-button>
                <div class="lg:col-span-2 lg:mt-px">
                    <x-announcement-list :announcements="$this->announcements" />
                </div>
            </section>
        </div>
    </div>
</div>
