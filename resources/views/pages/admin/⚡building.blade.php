<?php

use App\Models\Apartment;
use App\Models\Building;
use App\Models\Payment;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Building')] class extends Component {
    public const TABS = ['apartments', 'expenses', 'payments', 'announcements'];

    public Building $building;

    /** The open tab, kept in the address (?tab=) so Back returns to it. Switching happens in the browser. */
    #[Url(except: 'apartments')]
    public string $tab = 'apartments';

    public function mount(): void
    {
        $this->authorize('view', $this->building);

        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'apartments';
        }
    }

    #[Computed]
    public function apartments()
    {
        return $this->building->apartments()
            ->with('owner:id,name')
            ->withSum('charges', 'amount_cents')
            ->withSum('payments', 'amount_cents')
            ->orderBy('floor')->orderBy('number')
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
            ->whereIn('apartment_id', $this->building->apartments()->select('id'))
            ->with('apartment:id,number')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->limit(20)
            ->get();
    }

    #[Computed]
    public function announcements()
    {
        return $this->building->announcements()->orderByDesc('announcement_date')->orderByDesc('id')->get();
    }

    #[Computed]
    public function totalArea(): string
    {
        return Apartment::displayArea(Apartment::unitsToArea($this->apartments->sum(fn (Apartment $a): int => Apartment::areaUnits($a->area))));
    }

    /** What the building's apartments owe; a credit does not reduce what others owe. */
    #[Computed]
    public function dueCents(): int
    {
        return $this->apartments->sum(fn (Apartment $a) => max(0, $a->balanceCents()));
    }
}; ?>

@php($tabs = ['apartments' => __('Apartments'), 'expenses' => __('Expenses'), 'payments' => __('Payments'), 'announcements' => __('Notices')])

<div class="leading-[normal]"
     x-data="{
        tab: @js($tab),
        tabs: @js(array_keys($tabs)),
        select(name) {
            this.tab = name;
            const url = new URL(window.location.href);
            name === 'apartments' ? url.searchParams.delete('tab') : url.searchParams.set('tab', name);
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
            this.$nextTick(() => document.getElementById('tab-' + next)?.focus());
        },
     }"
>
    {{--
        Back and Edit: small glass buttons over the photo. They stay pinned while the page scrolls under them
        (below the sticky header on desktop). The row takes no height: the hero starts at the same place.
    --}}
    <div class="pointer-events-none sticky top-[max(12px,env(safe-area-inset-top))] z-20 mt-6 -mb-[68px] flex h-11 items-center justify-between px-3 lg:top-[79px]">
        <a href="{{ route('admin.home') }}" wire:navigate data-test="back-link" aria-label="{{ __('Back to buildings') }}"
           class="glass glass-edge pressable pointer-events-auto flex size-11 items-center justify-center rounded-full text-fg">
            <x-icon name="back" :size="22" />
        </a>
        <a href="{{ route('admin.buildings.edit', $building) }}" wire:navigate
           class="glass glass-edge pressable pointer-events-auto flex h-11 items-center rounded-full px-[18px] text-[14px] font-bold text-fg">{{ __('Edit') }}</a>
    </div>

    <div class="flex flex-col gap-5 pt-3">
        {{-- Hero: the photo with a dark gradient, the name and address on it. --}}
        <section class="relative h-[200px] overflow-hidden rounded-[22px]">
            <x-building-photo :building="$building" variant="hero" class="absolute inset-0 size-full" />
            <div class="absolute inset-0 bg-[linear-gradient(180deg,rgba(17,17,17,0)_35%,rgba(17,17,17,0.85)_100%)]"></div>
            <div class="absolute inset-x-[18px] bottom-4 text-[#FFFFFF]">
                <h1 class="text-[26px] leading-[1.15] font-extrabold wrap-anywhere ltr:tracking-[-0.6px] rtl:font-bold rtl:leading-[1.3]" dir="auto">{{ $building->name }}</h1>
                @if ($building->address)
                    <p class="mt-1 flex items-center gap-[5px] text-[13.5px] text-[#FFF4C2]">
                        <x-icon name="pin" :size="14" />
                        <span class="min-w-0 truncate"><bdi>{{ $building->address }}</bdi></span>
                    </p>
                @endif
            </div>
        </section>

        @if ($building->notes)
            <section class="flex gap-2.5 rounded-2xl bg-surface p-3.5 shadow-hairline">
                <x-icon name="note" :size="18" class="mt-px text-muted" />
                <p class="min-w-0 text-[13.5px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $building->notes }}</p>
            </section>
        @endif

        <section class="grid grid-cols-3 gap-2.5">
            <div class="rounded-2xl bg-surface p-3">
                <p class="text-[12px] font-medium text-muted">{{ __('Apartments') }}</p>
                <p class="mt-1 font-latin text-[20px] font-extrabold">{{ $this->apartments->count() }}</p>
            </div>
            <div class="rounded-2xl bg-surface p-3">
                <p class="text-[12px] font-medium text-muted">{{ __('Total area') }}</p>
                <p class="mt-1 font-latin text-[20px] font-extrabold"><bdi dir="ltr">{{ $this->totalArea }}<span class="text-[13px] font-semibold text-muted"> m²</span></bdi></p>
            </div>
            <div @class(['rounded-2xl p-3', 'bg-owes-tint' => $this->dueCents > 0, 'bg-surface' => $this->dueCents <= 0])>
                <p @class(['text-[12px]', 'font-semibold text-owes' => $this->dueCents > 0, 'font-medium text-muted' => $this->dueCents <= 0])>{{ __('Due') }}</p>
                <p @class(['mt-1 font-latin text-[20px] font-extrabold', 'text-owes' => $this->dueCents > 0])><bdi dir="ltr">{{ Money::compact($this->dueCents) }}</bdi></p>
            </div>
        </section>

        <section class="grid grid-cols-2 gap-2.5">
            {{-- Expenses are split by area: there is nothing to split until the building has apartments. --}}
            @if ($this->apartments->isNotEmpty())
                <x-button variant="yellow" icon="receipt" class="h-[50px]!" :href="route('admin.expenses.create', $building)">{{ __('Add expense') }}</x-button>
            @endif
            <x-button icon="plus" :href="route('admin.apartments.create', $building)" aria-label="{{ __('Add apartment') }}"
                      :class="$this->apartments->isEmpty() ? 'col-span-2 h-[50px]!' : 'h-[50px]!'">{{ __('Apartment (add button)') }}</x-button>
        </section>

        {{-- Segmented tabs: the active one a black pill with yellow text. --}}
        <div role="tablist" aria-label="{{ __('Sections') }}" class="grid grid-cols-4 gap-0.5 rounded-[14px] bg-segment p-1"
             x-on:keydown.arrow-right.prevent="move(1)" x-on:keydown.arrow-left.prevent="move(-1)">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}"
                        aria-selected="{{ $tab === $key ? 'true' : 'false' }}" tabindex="{{ $tab === $key ? '0' : '-1' }}"
                        x-bind:aria-selected="tab === '{{ $key }}'" x-bind:tabindex="tab === '{{ $key }}' ? 0 : -1"
                        x-on:click="select('{{ $key }}')"
                        class="h-10 truncate rounded-[11px] px-1 text-[13px] font-semibold text-muted transition-colors aria-selected:bg-ink aria-selected:font-bold aria-selected:text-yellow">
                    {{ $label }}
                </button>
            @endforeach
        </div>

        {{-- Apartments --}}
        <section role="tabpanel" id="panel-apartments" aria-labelledby="tab-apartments" x-show="tab === 'apartments'" @if ($tab !== 'apartments') style="display: none" @endif>
            <h2 class="sr-only">{{ __('Apartments') }}</h2>
            @if ($this->apartments->isEmpty())
                <x-empty-state icon="buildings">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->apartments as $apt)
                        @php($balance = $apt->balanceCents())
                        <li wire:key="apartment-{{ $apt->id }}">
                            <a href="{{ route('admin.apartments.show', $apt) }}" wire:navigate class="pressable flex items-center gap-3 py-3.5">
                                <x-unit-tile :number="$apt->number" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[15px] font-bold"><bdi>{{ $apt->owner?->name ?? __('No owner') }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">
                                        @if ($apt->floor !== null){{ __('Floor :floor', ['floor' => $apt->floor]) }} · @endif<bdi dir="ltr">{{ Apartment::displayArea($apt->area) }} m²</bdi>
                                    </p>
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
            @if ($this->apartments->isEmpty())
                <x-empty-state icon="receipt">{{ __('Add apartments to this building first. Expenses are split across its apartments by area.') }}</x-empty-state>
            @elseif ($this->expenses->isEmpty())
                <x-empty-state icon="receipt">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->expenses as $expense)
                        <li wire:key="expense-{{ $expense->id }}">
                            <a href="{{ route('admin.expenses.show', $expense) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]">
                                <x-history-icon />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $expense->title }}</bdi></p>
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
                <x-empty-state icon="cash">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->payments as $payment)
                        <li wire:key="payment-{{ $payment->id }}">
                            <a href="{{ route('admin.apartments.show', $payment->apartment_id) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]">
                                <x-history-icon payment />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14.5px] font-semibold">{{ __('Apartment') }} <bdi>{{ $payment->apartment->number }}</bdi></p>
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
            <x-button icon="plus" :href="route('admin.announcements.create', $building)" class="w-full">{{ __('Add announcement') }}</x-button>

            @if ($this->announcements->isEmpty())
                <x-empty-state icon="megaphone">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->announcements as $announcement)
                        <li wire:key="announcement-{{ $announcement->id }}">
                            <a href="{{ route('admin.announcements.edit', $announcement) }}" wire:navigate class="pressable flex items-center gap-3 py-[13px]">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-segment text-fg" aria-hidden="true">
                                    <x-icon name="megaphone" :size="18" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $announcement->title }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $announcement->announcement_date->translatedFormat('j M Y') }}</p>
                                </div>
                                @if ($announcement->isNew())
                                    <x-new-chip />
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
