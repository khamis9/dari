<?php

use App\Models\Apartment;
use App\Models\Payment;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Apartment')] class extends Component {
    public Apartment $apartment;

    public function mount(Apartment $apartment): void
    {
        // Another owner's apartment does not exist for this owner (404).
        $this->authorize('view', $apartment);

        $this->apartment = $apartment->load('building:id,name');
    }

    #[Computed]
    public function balanceCents(): int
    {
        return $this->apartment->balanceCents();
    }

    /**
     * Charges and payments together, newest first. Only charges open a detail page.
     */
    #[Computed]
    public function history()
    {
        $charges = $this->apartment->charges()->with('expense:id,title,expense_date')->get()
            ->map(fn ($c) => [
                'key' => 'charge-'.$c->id,
                'date' => $c->expense->expense_date,
                'title' => $c->expense->title,
                'cents' => $c->amount_cents,
                'href' => route('owner.expenses.show', [$this->apartment, $c->expense_id]),
                'created' => $c->created_at,
            ]);

        $payments = $this->apartment->payments()->get()
            ->map(fn (Payment $p) => [
                'key' => 'payment-'.$p->id,
                'date' => $p->payment_date,
                'title' => __('Payment'),
                'cents' => -$p->amount_cents,
                'href' => null,
                'created' => $p->created_at,
            ]);

        return \App\Support\History::withBalanceAfter($charges->concat($payments)
            ->sortBy([['date', 'desc'], ['created', 'desc']])
            ->values());
    }
}; ?>

@php($balance = $this->balanceCents)

<div class="leading-[normal]">
    <x-top-bar :back="route('owner.home')" :title="__('Apartment')"
               :crumbs="[[__('Home'), route('owner.home')], [$apartment->building->name.' · '.__('Apartment').' '.$apartment->number, null]]" />

    {{--
        Desktop (from 1280px): details in a 380px column, the history beside them; 1024-1279px: the two cards side
        by side above the history. On phones one column (the wrapper is display: contents).
    --}}
    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="contents lg:grid lg:grid-cols-2 lg:items-start lg:gap-4 xl:flex xl:flex-col">
        <section class="flex items-center gap-3.5 lg:rounded-[20px] lg:bg-surface lg:p-5 lg:shadow-hairline">
            <x-unit-tile variant="ink" :number="$apartment->number" />
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3] lg:text-[21px]"><bdi>{{ $apartment->building->name }}</bdi></h1>
                <p class="mt-[3px] text-[13.5px] text-muted">
                    {{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi>
                    @if ($apartment->floor !== null) · {{ __('Floor :floor', ['floor' => $apartment->floor]) }}@endif
                    · <bdi dir="ltr">{{ Apartment::displayArea($apartment->area) }} m²</bdi>
                </p>
            </div>
        </section>

        <section class="flex items-start justify-between gap-3 rounded-[22px] bg-surface p-5 shadow-raised">
            <div class="min-w-0">
                <p class="text-[13px] font-medium text-muted">{{ $balance > 0 ? __('Amount due') : __('Balance') }}</p>
                <p @class(['mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]', 'text-owes' => $balance > 0, 'text-ok' => $balance <= 0])
                   data-balance="{{ $balance > 0 ? 'owes' : ($balance < 0 ? 'credit' : 'settled') }}">
                    <x-amount :cents="$balance" cents-class="text-[22px]" />
                </p>
            </div>
            <x-status-chip :owes="$balance > 0" size="md" class="mt-1">
                {{ $balance > 0 ? __('Due') : ($balance < 0 ? __('Credit') : __('Settled')) }}
            </x-status-chip>
        </section>
        </div>

        <x-history-table :rows="$this->history" class="max-lg:hidden" />

        <section class="flex flex-col gap-2.5 lg:hidden">
            <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('History') }}</h2>

            @if ($this->history->isEmpty())
                <x-empty-state icon="clock">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->history as $row)
                        <li wire:key="{{ $row['key'] }}">
                            <{{ $row['href'] ? 'a' : 'div' }} @if ($row['href']) href="{{ $row['href'] }}" wire:navigate @endif
                               @class(['flex items-center gap-3 py-[13px]', 'pressable' => $row['href']])>
                                <x-history-icon :payment="$row['cents'] < 0" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $row['title'] }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $row['date']->translatedFormat('j M Y') }}</p>
                                </div>
                                <p @class(['shrink-0 font-latin text-[15px] font-bold', 'text-ok' => $row['cents'] < 0])>
                                    <bdi dir="ltr">{{ $row['cents'] < 0 ? '−'.Money::format(-$row['cents']) : '+'.Money::format($row['cents']) }}</bdi>
                                </p>
                                @if ($row['href'])
                                    <x-icon name="forward" :size="16" class="-me-1 text-muted" />
                                @else
                                    <span class="-me-1 w-4 shrink-0" aria-hidden="true"></span>
                                @endif
                            </{{ $row['href'] ? 'a' : 'div' }}>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
