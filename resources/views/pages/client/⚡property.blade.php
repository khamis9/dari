<?php

use App\Support\Locales;
use App\Models\Payment;
use App\Models\Property;
use App\Pdf\Documents;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Property')] class extends Component {
    public Property $property;

    public function mount(Property $property): void
    {
        // Another client's property does not exist for this client (404).
        $this->authorize('view', $property);

        $this->property = $property->load('building:id,name,region,location');
    }

    /**
     * Rent the company collected from the property's tenants, newest first. Separate from the balance:
     * no commission, and it never pays the client's expenses.
     */
    #[Computed]
    public function rentPayments()
    {
        return $this->property->rentPayments()
            ->with('installment:id,period_from,period_to', 'lease:id,tenant_id', 'lease.tenant:id,name')
            ->orderByDesc('payment_date')->orderByDesc('rent_payments.id')
            ->get();
    }

    #[Computed]
    public function balanceCents(): int
    {
        return $this->property->balanceCents();
    }

    /**
     * Charges and payments together, newest first. A charge opens its detail page, a payment its receipt (PDF).
     */
    #[Computed]
    public function history()
    {
        $charges = $this->property->charges()->with('expense:id,title,expense_date,contract_id')->get()
            ->map(fn ($c) => [
                'key' => 'charge-'.$c->id,
                'date' => $c->expense->expense_date,
                'title' => $c->expense->displayTitle(),
                'cents' => $c->amount_cents,
                'href' => route('client.expenses.show', [$this->property, $c->expense_id]),
                'created' => $c->created_at,
            ]);

        // A payment opens its receipt voucher (PDF).
        $payments = $this->property->payments()->get()
            ->map(fn (Payment $p) => [
                'key' => 'payment-'.$p->id,
                'date' => $p->payment_date,
                'title' => __('Payment'),
                'meta' => __('Receipt :number', ['number' => $p->receiptNumber()]),
                'cents' => -$p->amount_cents,
                'href' => Documents::receiptUrl($p, app()->getLocale()),
                'hrefs' => Locales::each(fn (string $l): string => Documents::receiptUrl($p, $l)),
                'download' => true,
                'created' => $p->created_at,
            ]);

        return \App\Support\History::withBalanceAfter(\App\Support\History::newestFirst($charges, $payments));
    }
}; ?>

@php($balance = $this->balanceCents)

<div class="leading-[normal]">
    <x-top-bar :back="route('client.home')" :title="$property->isUnit() ? $property->type->label() : $property->name"
               :crumbs="[[__('Home'), route('client.home')], [$property->fullLabel(), null]]" />

    {{--
        Desktop (from 1280px): details in a 380px column, the history beside them; 1024-1279px: the two cards side
        by side above the history. On phones one column (the wrapper is display: contents).
    --}}
    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="contents lg:grid lg:grid-cols-2 lg:items-start lg:gap-4 xl:flex xl:flex-col xl:items-stretch">
        <section class="flex items-center gap-3.5 lg:rounded-[20px] lg:bg-surface lg:p-5 lg:shadow-hairline">
            @if ($property->isUnit())
                <x-unit-tile variant="ink" :number="$property->name" />
            @else
                <x-property-photo :property="$property" class="size-14 shrink-0 rounded-2xl" />
            @endif
            <div class="min-w-0">
                <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3] lg:text-[21px]"><bdi>{{ $property->isUnit() ? $property->building->name : $property->name }}</bdi></h1>
                <p class="mt-[3px] text-[13.5px] text-muted">
                    {{ $property->isUnit() ? $property->label() : $property->type->label() }}
                    @if ($property->floor !== null) · {{ __('Floor :floor', ['floor' => $property->floor]) }}@endif
                    @if ($property->area !== null) · <bdi dir="ltr">{{ Property::displayArea($property->area) }} m²</bdi>@endif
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

        <div class="lg:col-span-2 xl:col-span-1"><livewire:account-statement :property="$property" wire:key="statement-{{ $property->id }}" /></div>

        {{-- Rented out by the company: the rent collected for this property, apart from the balance. --}}
        @if ($this->rentPayments->isNotEmpty())
            @php($thisYear = $this->rentPayments->filter(fn ($p) => $p->payment_date->year === \App\Models\Lease::today()->year))
            <section class="flex flex-col gap-3 rounded-[22px] bg-surface p-5 shadow-hairline lg:col-span-2 xl:col-span-1" aria-labelledby="rent-collected" data-test="rent-collected" x-data="{ all: false }">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="rent-collected" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Rent collected') }}</h2>
                        <p class="mt-1 text-[13px] text-muted">{{ __('Rent from your tenants, collected by us for you.') }}</p>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3 border-t border-line pt-3 text-[13px]">
                    <div>
                        <p class="text-muted">{{ __('This year') }}</p>
                        <p class="mt-0.5 font-latin text-[17px] font-bold text-ok" data-test="rent-this-year"><bdi dir="ltr">{{ Money::format($thisYear->sum('amount_cents')) }}</bdi></p>
                    </div>
                    <div>
                        <p class="text-muted">{{ __('In total') }}</p>
                        <p class="mt-0.5 font-latin text-[17px] font-bold" data-test="rent-total"><bdi dir="ltr">{{ Money::format($this->rentPayments->sum('amount_cents')) }}</bdi></p>
                    </div>
                </div>
                <ul class="-mb-1 divide-y divide-line border-t border-line">
                    {{-- The latest 12, then the rest with one tap: together they add up to the total above. --}}
                    @foreach ($this->rentPayments as $payment)
                        <li wire:key="rent-payment-{{ $payment->id }}" @if ($loop->index >= 12) x-show="all" x-cloak @endif class="flex items-center justify-between gap-3 py-2.5" data-test="rent-collected-row">
                            <div class="min-w-0">
                                <p class="truncate text-[14px] font-semibold">{{ $payment->payment_date->translatedFormat('j M Y') }} · <bdi>{{ $payment->lease->tenant->name }}</bdi></p>
                                <p class="mt-0.5 text-[12.5px] text-muted">{{ __('For :period', ['period' => $payment->installment->period_from->translatedFormat('j M Y').' – '.$payment->installment->period_to->translatedFormat('j M Y')]) }}</p>
                            </div>
                            <p class="shrink-0 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></p>
                        </li>
                    @endforeach
                </ul>
                @if ($this->rentPayments->count() > 12)
                    <div x-show="! all"><x-button variant="link" size="sm" x-on:click="all = true" data-test="rent-show-all">{{ __('Show all :count payments', ['count' => $this->rentPayments->count()]) }}</x-button></div>
                @endif
            </section>
        @endif
        </div>

        <x-history-table :rows="$this->history" class="max-lg:hidden" />

        <section class="flex flex-col gap-2.5 lg:hidden" x-data="{ pdfLang: '{{ app()->getLocale() }}' }">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('History') }}</h2>
                @if ($this->history->contains(fn (array $row): bool => isset($row['hrefs'])))<x-pdf-lang />@endif
            </div>

            @if ($this->history->isEmpty())
                <x-empty-state icon="clock">{{ __('Nothing here yet.') }}</x-empty-state>
            @else
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->history as $row)
                        <li wire:key="{{ $row['key'] }}">
                            <{{ $row['href'] ? 'a' : 'div' }} @if ($row['href']) @if (isset($row['hrefs'])) @include('partials.pdf-link', ['urls' => $row['hrefs']]) @else href="{{ $row['href'] }}" @endif @if (empty($row['download'])) wire:navigate @else download @endif @endif
                               @class(['flex items-center gap-3 py-[13px]', 'pressable' => $row['href']])>
                                <x-history-icon :payment="$row['cents'] < 0" />
                                <div class="min-w-0 flex-1">
                                    <p class="flex text-[14.5px] font-semibold" data-test="history-title"><bdi class="truncate">{{ $row['title'] }}</bdi></p>
                                    <p class="mt-0.5 text-[12.5px] text-muted">{{ $row['date']->translatedFormat('j M Y') }}</p>
                                    @if (! empty($row['meta']))
                                        <p class="mt-0.5 text-[12.5px] text-muted"><bdi>{{ $row['meta'] }}</bdi></p>
                                    @endif
                                </div>
                                <p @class(['shrink-0 font-latin text-[15px] font-bold', 'text-ok' => $row['cents'] < 0])>
                                    <bdi dir="ltr">{{ $row['cents'] < 0 ? '−'.Money::format(-$row['cents']) : '+'.Money::format($row['cents']) }}</bdi>
                                </p>
                                @if ($row['href'])
                                    <x-icon :name="empty($row['download']) ? 'forward' : 'download'" :size="16" class="-me-1 text-muted" />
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
