<?php

use App\Models\Payment;
use App\Models\Property;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Building')] class extends Component {
    public const TABS = ['units', 'expenses', 'payments', 'announcements'];

    public Property $building;

    /** The open tab, kept in the address (?tab=) so Back returns to it. Switching happens in the browser. */
    #[Url(except: 'units')]
    public string $tab = 'units';

    public function mount(): void
    {
        $this->authorize('view', $this->building);
        abort_unless($this->building->isBuilding(), 404);

        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'units';
        }
    }

    #[Computed]
    public function units()
    {
        return $this->building->units()
            ->with('owner:id,name,phone')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->orderBy('floor')->orderBy('name')
            ->get();
    }

    #[Computed]
    public function expenses()
    {
        return $this->building->expenses()->orderByDesc('expense_date')->orderByDesc('id')->get();
    }

    #[Computed]
    public function payments()
    {
        return Payment::query()
            ->whereIn('property_id', $this->building->units()->select('id'))
            ->with('property:id,name,type,building_id,owner_id', 'property.owner:id,name')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->get();
    }

    #[Computed]
    public function announcements()
    {
        return $this->building->announcements()->withCount('photos')->orderByDesc('announcement_date')->orderByDesc('id')->get();
    }

    /** For the building itself; a unit's services are on its own page. */
    #[Computed]
    public function services()
    {
        return $this->building->services()->with('openItem')->inOrder()->get();
    }

    #[Computed]
    public function totalArea(): string
    {
        return Property::displayArea(Property::unitsToArea($this->units->sum(fn (Property $u): int => Property::areaUnits($u->area))));
    }

    /** What the building's units owe; a credit does not reduce what others owe. */
    #[Computed]
    public function dueCents(): int
    {
        return $this->units->sum(fn (Property $u) => max(0, $u->balanceCents()));
    }
}; ?>

@php($tabs = ['units' => __('Units'), 'expenses' => __('Expenses'), 'payments' => __('Payments'), 'announcements' => __('Notices')])

<div class="leading-[normal]"
     x-data="{
        tab: @js($tab),
        tabs: @js(array_keys($tabs)),
        {{-- Desktop: what is typed in the search box, per tab. --}}
        q: { units: '', expenses: '', payments: '', announcements: '' },
        select(name) {
            this.tab = name;
            const url = new URL(window.location.href);
            name === 'units' ? url.searchParams.delete('tab') : url.searchParams.set('tab', name);
            history.replaceState(history.state, '', url);
        },
        init() {
            {{-- Back to this page from a later screen restores the tab it was left on. --}}
            const fromUrl = new URLSearchParams(window.location.search).get('tab');
            if (this.tabs.includes(fromUrl)) this.tab = fromUrl;
        },
        move(step) {
            if (document.dir === 'rtl') step = -step;
            const next = this.tabs[(this.tabs.indexOf(this.tab) + step + this.tabs.length) % this.tabs.length];
            this.select(next);
            this.$nextTick(() => [...this.$root.querySelectorAll(`[role=tab][data-tab=${next}]`)].find((el) => el.offsetParent)?.focus());
        },
     }"
>
    {{--
        Back and Edit: small glass buttons over the photo. They stay pinned while the page scrolls under them
        (below the sticky header on desktop). The row takes no height: the hero starts at the same place.
    --}}
    <div class="pointer-events-none sticky top-[max(12px,env(safe-area-inset-top))] z-20 mt-6 -mb-[68px] flex h-11 items-center justify-between px-3 lg:hidden">
        <a href="{{ route('admin.home') }}" wire:navigate data-test="back-link" aria-label="{{ __('Back to buildings') }}"
           class="glass glass-edge pressable pointer-events-auto flex size-11 items-center justify-center rounded-full text-fg">
            <x-icon name="back" :size="22" />
        </a>
        <a href="{{ route('admin.properties.edit', $building) }}" wire:navigate
           class="glass glass-edge pressable pointer-events-auto flex h-11 items-center rounded-full px-[18px] text-[14px] font-bold text-fg">{{ __('Edit') }}</a>
    </div>

    {{-- Desktop: breadcrumbs, the name with the page's actions, the photo beside the figures. --}}
    <div class="flex flex-col gap-5 max-lg:hidden">
        <x-breadcrumbs :items="[[__('Properties'), route('admin.home')], [$building->name, null]]" />

        <x-page-header :title="$building->name">
            <x-slot:description><span class="flex items-center gap-[5px]"><x-icon name="pin" :size="14" /><bdi>{{ collect([$building->region?->label(), $building->location])->filter()->implode(' · ') ?: __('Region not set') }}</bdi></span></x-slot:description>
            <x-button variant="link" size="sm" :href="route('admin.properties.edit', $building)">{{ __('Edit') }}</x-button>
            <x-button size="sm" icon="plus" :icon-stroke="2.2" :href="route('admin.units.create', $building)" aria-label="{{ __('Add unit') }}">{{ __('Unit (add button)') }}</x-button>
            @if ($this->units->isNotEmpty())
                <x-button variant="gold" size="sm" icon="receipt" :href="route('admin.expenses.create', $building)" class="font-bold">{{ __('Add expense') }}</x-button>
            @endif
        </x-page-header>

        <section class="grid grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-4">
            <div class="relative h-[250px] overflow-hidden rounded-[20px]">
                <x-property-photo :property="$building" variant="hero" class="absolute inset-0 size-full" />
            </div>
            <div class="grid grid-rows-3 gap-3">
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-surface px-[18px] py-3.5 shadow-hairline">
                    <span class="text-[13.5px] text-muted">{{ __('Units (count)') }}</span>
                    <span class="font-latin text-[22px] font-extrabold">{{ $this->units->count() }}</span>
                </div>
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-surface px-[18px] py-3.5 shadow-hairline">
                    <span class="text-[13.5px] text-muted">{{ __('Total area') }}</span>
                    <span class="font-latin text-[22px] font-extrabold"><bdi dir="ltr">{{ $this->totalArea }}<span class="text-[13px] font-semibold text-muted"> m²</span></bdi></span>
                </div>
                <div @class(['flex items-center justify-between gap-3 rounded-2xl px-[18px] py-3.5', 'bg-owes-tint' => $this->dueCents > 0, 'bg-surface shadow-hairline' => $this->dueCents <= 0])>
                    <span @class(['text-[13.5px]', 'font-semibold text-owes' => $this->dueCents > 0, 'text-muted' => $this->dueCents <= 0])>{{ __('Due') }}</span>
                    <span @class(['font-latin text-[22px] font-extrabold', 'text-owes' => $this->dueCents > 0])><bdi dir="ltr">{{ Money::format($this->dueCents) }}</bdi></span>
                </div>
            </div>
        </section>

        @include('partials.property-details', ['property' => $building])

        @if ($building->notes)
            <section class="flex gap-2.5 rounded-2xl bg-surface px-[18px] py-3.5 shadow-hairline">
                <x-icon name="note" :size="18" class="mt-px text-muted" />
                <p class="min-w-0 text-[14px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $building->notes }}</p>
            </section>
        @endif
    </div>

    <div class="flex flex-col gap-5 pt-3 lg:pt-5">
        {{-- Hero: the photo with a dark gradient, the name and address on it. --}}
        <section class="relative h-[200px] overflow-hidden rounded-[22px] lg:hidden">
            <x-property-photo :property="$building" variant="hero" class="absolute inset-0 size-full" />
            <div class="absolute inset-0 bg-[linear-gradient(180deg,rgba(17,17,17,0)_35%,rgba(17,17,17,0.85)_100%)]"></div>
            <div class="absolute inset-x-[18px] bottom-4 text-[#FFFFFF]">
                <h1 class="text-[26px] leading-[1.15] font-extrabold wrap-anywhere ltr:tracking-[-0.6px] rtl:font-bold rtl:leading-[1.3]" dir="auto">{{ $building->name }}</h1>
                <p class="mt-1 flex items-center gap-[5px] text-[13.5px] text-[#F7EFDB]">
                    <x-icon name="pin" :size="14" />
                    <span class="min-w-0 truncate"><bdi>{{ collect([$building->region?->label(), $building->location])->filter()->implode(' · ') ?: __('Region not set') }}</bdi></span>
                </p>
            </div>
        </section>

        <div class="lg:hidden">@include('partials.property-details', ['property' => $building])</div>

        @if ($building->notes)
            <section class="flex gap-2.5 rounded-2xl bg-surface p-3.5 shadow-hairline lg:hidden">
                <x-icon name="note" :size="18" class="mt-px text-muted" />
                <p class="min-w-0 text-[13.5px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $building->notes }}</p>
            </section>
        @endif

        <section class="grid grid-cols-3 gap-2.5 lg:hidden">
            <div class="rounded-2xl bg-surface p-3">
                <p class="text-[12px] font-medium text-muted">{{ __('Units (count)') }}</p>
                <p class="mt-1 font-latin text-[20px] font-extrabold">{{ $this->units->count() }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-3">
                <p class="text-[12px] font-medium text-muted">{{ __('Total area') }}</p>
                <p class="mt-1 font-latin text-[20px] font-extrabold"><bdi dir="ltr">{{ $this->totalArea }}<span class="text-[13px] font-semibold text-muted"> m²</span></bdi></p>
            </div>
            <div @class(['rounded-2xl p-3', 'bg-owes-tint' => $this->dueCents > 0, 'bg-surface' => $this->dueCents <= 0])>
                <p @class(['text-[12px]', 'font-semibold text-owes' => $this->dueCents > 0, 'font-medium text-muted' => $this->dueCents <= 0])>{{ __('Due') }}</p>
                @php($due = Money::compact($this->dueCents))
                {{-- "$1,063.61" is too wide for the box at 20px. --}}
                <p @class(['mt-1 font-latin font-extrabold whitespace-nowrap', strlen($due) > 7 ? 'text-[16px] leading-[26px]' : 'text-[20px]', 'text-owes' => $this->dueCents > 0])><bdi dir="ltr">{{ $due }}</bdi></p>
            </div>
        </section>

        <section class="grid grid-cols-2 gap-2.5 lg:hidden">
            {{-- Expenses are split by area: there is nothing to split until the building has units. --}}
            @if ($this->units->isNotEmpty())
                <x-button variant="gold" icon="receipt" class="h-[50px]!" :href="route('admin.expenses.create', $building)">{{ __('Add expense') }}</x-button>
            @endif
            <x-button icon="plus" :href="route('admin.units.create', $building)" aria-label="{{ __('Add unit') }}"
                      :class="$this->units->isEmpty() ? 'col-span-2 h-[50px]!' : 'h-[50px]!'">{{ __('Unit (add button)') }}</x-button>
        </section>

        {{-- Segmented tabs: the active one a black pill with gold text. --}}
        <div role="tablist" aria-label="{{ __('Sections') }}" class="grid grid-cols-4 gap-0.5 rounded-[14px] bg-segment p-1 lg:hidden"
             x-on:keydown.arrow-right.prevent="move(1)" x-on:keydown.arrow-left.prevent="move(-1)">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" id="tab-{{ $key }}" data-tab="{{ $key }}" aria-controls="panel-{{ $key }}"
                        aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                        x-bind:aria-selected="tab === '{{ $key }}'" x-bind:tabindex="tab === '{{ $key }}' ? 0 : -1"
                        x-on:click="select('{{ $key }}')"
                        class="h-10 truncate rounded-[11px] px-1 text-[13px] font-semibold text-muted transition-colors aria-selected:bg-ink aria-selected:font-bold aria-selected:text-gold">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        {{-- Desktop: one card, the tabs and a search box on top, each panel a table. On phones a plain wrapper. --}}
        <div class="lg:overflow-hidden lg:rounded-[20px] lg:bg-surface lg:shadow-hairline">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-[18px] py-3.5 max-lg:hidden"
             x-data="{ placeholders: @js(['units' => __('Search unit or client'), 'expenses' => __('Search expenses'), 'payments' => __('Search payments'), 'announcements' => __('Search announcements')]) }">
            <div role="tablist" aria-label="{{ __('Sections') }}" class="flex gap-1 rounded-xl bg-segment p-1"
                 x-on:keydown.arrow-right.prevent="move(1)" x-on:keydown.arrow-left.prevent="move(-1)">
                @foreach ($tabs as $key => $label)
                    <button type="button" role="tab" id="dtab-{{ $key }}" data-tab="{{ $key }}" aria-controls="panel-{{ $key }}"
                            aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                            x-bind:aria-selected="tab === '{{ $key }}'" x-bind:tabindex="tab === '{{ $key }}' ? 0 : -1"
                            x-on:click="select('{{ $key }}')"
                            class="h-9 rounded-[9px] px-4 text-[13.5px] font-semibold whitespace-nowrap text-muted transition-colors hover:text-fg aria-selected:bg-ink aria-selected:font-bold aria-selected:text-gold">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
            <div class="flex items-center gap-2.5">
                <x-search-input x-model="q[tab]" :placeholder="__('Search unit or client')" x-bind:placeholder="placeholders[tab]" x-bind:aria-label="placeholders[tab]" class="w-[220px] xl:w-[280px]" />
                <x-button size="sm" icon="plus" :href="route('admin.announcements.create', $building)" x-show="tab === 'announcements'" x-cloak>{{ __('Add announcement') }}</x-button>
            </div>
        </div>

        {{-- Units --}}
        <section role="tabpanel" id="panel-units" aria-labelledby="tab-units" x-show="tab === 'units'" @if ($tab !== 'units') style="display: none" @endif>
            <h2 class="sr-only">{{ __('Units') }}</h2>
            @if ($this->units->isEmpty())
                <x-empty-state icon="buildings" class="lg:rounded-none lg:shadow-none">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <x-data-table sort="unit" query="q.units" :card="false" :label="__('Units')" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th key="unit">{{ __('Unit') }}</x-th>
                        <x-th key="owner">{{ __('Client') }}</x-th>
                        <x-th key="floor">{{ __('Floor') }}</x-th>
                        <x-th key="area">{{ __('Area') }}</x-th>
                        <x-th key="balance" end>{{ __('Balance') }}</x-th>
                        <x-th>{{ __('Status') }}</x-th>
                        <x-th><span class="sr-only">{{ __('Open') }}</span></x-th>
                    </x-slot:head>
                    @foreach ($this->units as $apt)
                        @php($balance = $apt->balanceCents())
                        <x-tr wire:key="unit-row-{{ $apt->id }}" :href="route('admin.properties.show', $apt)"
                              :search="implode(' ', [$apt->name, $apt->type->label(), $apt->owner?->name, $apt->owner?->phone, $apt->owner ? \App\Models\User::displayPhone($apt->owner->phone) : null])"
                              :sort="['unit' => $apt->name, 'owner' => $apt->owner?->name, 'floor' => $apt->floor, 'area' => (float) $apt->area, 'balance' => $balance]">
                            <td><x-unit-tile variant="sm" :number="$apt->name" /></td>
                            <td class="font-semibold"><bdi>{{ $apt->owner?->name ?? __('No client') }}</bdi> <x-sale-chip :property="$apt" class="ms-1.5" /></td>
                            <td class="text-fg-2">{{ $apt->floor ?? '—' }}</td>
                            <td class="text-fg-2"><bdi dir="ltr" class="font-latin">{{ Property::displayArea($apt->area) }} m²</bdi></td>
                            <td @class(['text-end font-latin font-bold', 'text-owes' => $balance > 0, 'text-ok' => $balance <= 0])><bdi dir="ltr">{{ Money::format(abs($balance)) }}</bdi></td>
                            <td><x-status-chip :owes="$balance > 0">{{ $balance > 0 ? __('Due') : ($balance < 0 ? __('Credit') : __('Settled')) }}</x-status-chip></td>
                            <td class="text-end"><a href="{{ route('admin.properties.show', $apt) }}" wire:navigate class="rounded-md text-[13.5px] font-semibold hover:underline">{{ __('Open') }}</a></td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($this->units as $apt)
                        @php($balance = $apt->balanceCents())
                        <li wire:key="unit-{{ $apt->id }}">
                            <a href="{{ route('admin.properties.show', $apt) }}" wire:navigate class="pressable flex items-center gap-3 py-3.5">
                                <x-unit-tile :number="$apt->name" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[15px] font-bold"><bdi>{{ $apt->owner?->name ?? __('No client') }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">
                                        @if (! $apt->type->equals(\App\Enums\PropertyType::Apartment)){{ $apt->type->label() }} · @endif @if ($apt->floor !== null){{ __('Floor :floor', ['floor' => $apt->floor]) }} · @endif<bdi dir="ltr">{{ Property::displayArea($apt->area) }} m²</bdi>
                                    </p>
                                    <x-sale-chip :property="$apt" class="mt-1" />
                                </div>
                                <div @class(['shrink-0 text-end', 'text-owes' => $balance > 0, 'text-ok' => $balance <= 0]) data-balance="{{ $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled') }}">
                                    <p class="font-latin text-[15px] font-extrabold"><bdi dir="ltr">{{ Money::format(abs($balance)) }}</bdi></p>
                                    <p class="mt-0.5 flex items-center justify-end gap-1 text-[11.5px] font-semibold">
                                        <x-icon :name="$balance > 0 ? 'clock' : 'check'" :size="11" :stroke="$balance > 0 ? 2.4 : 2.6" />
                                        {{ $balance > 0 ? __('Due') : ($balance < 0 ? __('Credit') : __('Settled')) }}
                                    </p>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Expenses --}}
        <section role="tabpanel" id="panel-expenses" aria-labelledby="tab-expenses" x-show="tab === 'expenses'" @if ($tab !== 'expenses') style="display: none" @endif>
            <h2 class="sr-only">{{ __('Expenses') }}</h2>
            @if ($this->units->isEmpty())
                <x-empty-state icon="receipt" class="lg:rounded-none lg:shadow-none">{{ __('Add units to this building first. Expenses are split across its units by area.') }}</x-empty-state>
            @elseif ($this->expenses->isEmpty())
                <x-empty-state icon="receipt" class="lg:rounded-none lg:shadow-none">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <x-data-table sort="date" dir="desc" query="q.expenses" :card="false" :label="__('Expenses')" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th key="date">{{ __('Date') }}</x-th>
                        <x-th key="title">{{ __('Title') }}</x-th>
                        <x-th key="split">{{ __('Split') }}</x-th>
                        <x-th key="amount" end>{{ __('Amount') }}</x-th>
                    </x-slot:head>
                    @foreach ($this->expenses as $expense)
                        <x-tr wire:key="expense-row-{{ $expense->id }}" :href="route('admin.expenses.show', $expense)"
                              :search="implode(' ', [$expense->displayTitle(), $expense->expense_date->translatedFormat('j M Y'), $expense->split_mode->label(), Money::format($expense->amount_cents)])"
                              :sort="['date' => $expense->expense_date->toDateString().'-'.str_pad((string) $expense->id, 10, '0', STR_PAD_LEFT), 'title' => $expense->title, 'split' => $expense->split_mode->label(), 'amount' => $expense->amount_cents]">
                            <td class="whitespace-nowrap text-muted">{{ $expense->expense_date->translatedFormat('j M Y') }}</td>
                            <td class="font-semibold"><a href="{{ route('admin.expenses.show', $expense) }}" wire:navigate class="rounded-md hover:underline"><bdi>{{ $expense->displayTitle() }}</bdi></a></td>
                            <td class="text-fg-2">{{ $expense->split_mode->label() }}</td>
                            <td class="text-end font-latin font-bold"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($this->expenses as $expense)
                        <li wire:key="expense-{{ $expense->id }}">
                            <a href="{{ route('admin.expenses.show', $expense) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]">
                                <x-history-icon />
                                <div class="min-w-0 flex-1">
                                    <p class="flex text-[14.5px] font-semibold"><bdi class="truncate">{{ $expense->displayTitle() }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $expense->expense_date->translatedFormat('j M Y') }}</p>
                                </div>
                                <p class="shrink-0 font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($expense->amount_cents) }}</bdi></p>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Payments --}}
        <section role="tabpanel" id="panel-payments" aria-labelledby="tab-payments" x-show="tab === 'payments'" @if ($tab !== 'payments') style="display: none" @endif>
            <h2 class="sr-only">{{ __('Payments') }}</h2>
            @if ($this->payments->isEmpty())
                <x-empty-state icon="cash" class="lg:rounded-none lg:shadow-none">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <x-data-table sort="date" dir="desc" query="q.payments" :card="false" :label="__('Payments')" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th key="date">{{ __('Date') }}</x-th>
                        <x-th key="unit">{{ __('Unit') }}</x-th>
                        <x-th key="owner">{{ __('Client') }}</x-th>
                        <x-th>{{ __('Notes') }}</x-th>
                        <x-th key="amount" end>{{ __('Amount') }}</x-th>
                    </x-slot:head>
                    @foreach ($this->payments as $payment)
                        <x-tr wire:key="payment-row-{{ $payment->id }}" :href="route('admin.properties.show', $payment->property_id)"
                              :search="implode(' ', [$payment->property->name, $payment->property->owner?->name, $payment->notes, $payment->payment_date->translatedFormat('j M Y'), Money::format($payment->amount_cents)])"
                              :sort="['date' => $payment->payment_date->toDateString().'-'.str_pad((string) $payment->id, 10, '0', STR_PAD_LEFT), 'unit' => $payment->property->name, 'owner' => $payment->property->owner?->name, 'amount' => $payment->amount_cents]">
                            <td class="whitespace-nowrap text-muted">{{ $payment->payment_date->translatedFormat('j M Y') }}</td>
                            <td><x-unit-tile variant="sm" :number="$payment->property->name" /></td>
                            <td class="font-semibold"><a href="{{ route('admin.properties.show', $payment->property_id) }}" wire:navigate class="rounded-md hover:underline"><bdi>{{ $payment->property->owner?->name ?? __('No client') }}</bdi></a></td>
                            <td class="max-w-72 truncate text-fg-2" dir="auto">{{ $payment->notes }}</td>
                            <td class="text-end font-latin font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($this->payments as $payment)
                        <li wire:key="payment-{{ $payment->id }}">
                            <a href="{{ route('admin.properties.show', $payment->property_id) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]">
                                <x-history-icon payment />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $payment->property->label() }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $payment->payment_date->translatedFormat('j M Y') }}</p>
                                </div>
                                <p class="shrink-0 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></p>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Announcements --}}
        <section role="tabpanel" id="panel-announcements" aria-labelledby="tab-announcements" x-show="tab === 'announcements'" @if ($tab !== 'announcements') style="display: none" @endif
                 class="flex flex-col gap-3">
            <h2 class="sr-only">{{ __('Announcements') }}</h2>
            <x-button icon="plus" :href="route('admin.announcements.create', $building)" class="w-full lg:hidden">{{ __('Add announcement') }}</x-button>

            <x-announcement-list :announcements="$this->announcements" query="q.announcements" :card="false" />
        </section>
        </div>

        @include('partials.services-panel', ['services' => $this->services, 'create' => route('admin.services.create', ['property' => $building->id])])

        <livewire:building-contacts :building="$building" />
    </div>
</div>
