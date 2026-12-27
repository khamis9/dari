<?php

use App\Models\Lease;
use App\Models\Property;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Money;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A tenant's lease: its terms, the rent schedule with what is paid, and their payments with the receipts.
| Another tenant's lease is a 404.
*/
new #[Title('My lease')] class extends Component {
    public Lease $lease;

    public function mount(Lease $lease): void
    {
        $this->authorize('view', $lease);

        $this->lease = $lease->load('property.building:id,name,region', 'rents', 'previousLease:id,starts_on,ends_on,tenant_id', 'nextLease:id,previous_lease_id,starts_on,ends_on,tenant_id');
    }

    #[Computed]
    public function installments()
    {
        return $this->lease->installments()->withSum('payments', 'amount_cents')->get();
    }

    #[Computed]
    public function payments()
    {
        return $this->lease->payments()->with('installment:id,period_from,period_to')->orderByDesc('payment_date')->orderByDesc('id')->get();
    }
}; ?>

@php
    $property = $lease->property;
    $lease->setRelation('installments', $this->installments);
    $next = $lease->nextDueInstallment();
    $overdue = $lease->overdueCents();
    $date = fn ($d) => $d?->translatedFormat('j M Y');
    $period = fn ($i) => $date($i->period_from).' – '.$date($i->period_to);
    // Links to the earlier and later lease only when they are this tenant's too.
    $chain = array_filter([
        [__('Previous lease'), $lease->previousLease],
        [__('Renewed by'), $lease->nextLease],
    ], fn ($row) => $row[1] !== null && $row[1]->tenant_id === $lease->tenant_id);
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('tenant.home')" :title="$property->isUnit() ? $property->type->label() : $property->name"
               :crumbs="[[__('Home'), route('tenant.home')], [$property->fullLabel(), null]]" />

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

            <section class="flex items-start justify-between gap-3 rounded-[22px] bg-surface p-5 shadow-raised" data-test="tenant-rent-card">
                <div class="min-w-0">
                    <p class="text-[13px] font-medium text-muted">{{ $overdue > 0 ? __('Rent overdue') : __('Next rent') }}</p>
                    @if ($next)
                        <p @class(['mt-1 font-latin text-[38px] font-extrabold tracking-[-1.2px]', 'text-owes' => $overdue > 0])>
                            <x-amount :cents="$overdue > 0 ? $overdue : $next->remainingCents()" cents-class="text-[22px]" />
                        </p>
                        <p class="mt-0.5 text-[13.5px] text-muted">{{ $next->isOverdue() ? __('Due since :date', ['date' => $date($next->due_on)]) : __('Due on :date', ['date' => $date($next->due_on)]) }}</p>
                    @else
                        <p class="mt-1 text-[22px] font-extrabold text-ok">{{ __('All paid') }}</p>
                    @endif
                </div>
                <x-lease-chip :lease="$lease" :renewal="false" class="mt-1" />
            </section>

            <section class="flex flex-col gap-2 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="lease-terms">
                <h2 id="lease-terms" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Lease') }}</h2>
                <dl class="divide-y divide-line">
                    @foreach (array_filter([
                        [__('Period'), $date($lease->starts_on).' – '.$date($lease->ends_on)],
                        [__('Signing date'), $date($lease->signed_on)],
                        [__('Renewal date'), $date($lease->renews_on)],
                        [__('Paid every'), Lease::frequencyLabel($lease->frequency_months, trans_choice(':count month|:count months', $lease->frequency_months))],
                        [__('Payment method'), __('Cash')],
                    ], fn ($row) => $row[1] !== null) as [$label, $value])
                        <div class="flex min-h-10 items-center justify-between gap-4 py-2">
                            <dt class="text-[13.5px] text-muted">{{ $label }}</dt>
                            <dd class="text-end text-[14px] font-semibold">{{ $value }}</dd>
                        </div>
                    @endforeach
                    <div class="flex min-h-10 items-start justify-between gap-4 py-2">
                        <dt class="pt-px text-[13.5px] text-muted">{{ __('Rent') }}</dt>
                        <dd class="text-end text-[14px] font-semibold">
                            @foreach ($lease->rents as $rent)
                                <span class="block">{{ __('Year :year', ['year' => $rent->year_number]) }} · <bdi dir="ltr" class="font-latin">{{ Money::format($rent->rent_cents) }}</bdi></span>
                            @endforeach
                        </dd>
                    </div>
                </dl>

                @foreach ($chain as [$label, $other])
                    <a href="{{ route('tenant.leases.show', $other) }}" wire:navigate class="pressable -mx-1 flex min-h-12 items-center justify-between gap-3 rounded-xl px-1 py-2">
                        <span class="min-w-0">
                            <span class="block text-[12.5px] text-muted">{{ $label }}</span>
                            <span class="block text-[14px] font-semibold">{{ $date($other->starts_on) }} – {{ $date($other->ends_on) }}</span>
                        </span>
                        <x-icon name="forward" :size="18" class="text-muted" />
                    </a>
                @endforeach
            </section>
        </div>

        <div class="flex flex-col gap-[18px] lg:gap-5">
            <section class="flex flex-col gap-2.5" aria-labelledby="rent-schedule">
                <h2 id="rent-schedule" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Rent schedule') }}</h2>
                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                    @foreach ($this->installments as $installment)
                        <li wire:key="installment-{{ $installment->id }}" class="flex items-center gap-3 py-3" data-test="installment-item">
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span class="text-[14.5px] font-semibold">{{ $date($installment->due_on) }}</span>
                                    <x-rent-chip :status="$installment->status()" />
                                </p>
                                <p class="mt-0.5 text-[12.5px] text-muted">{{ $period($installment) }}</p>
                                @if ($installment->paidCents() > 0 && ! $installment->isPaid())
                                    <p class="mt-0.5 text-[12.5px] text-muted">{!! __('Paid :paid, :left left', ['paid' => '<bdi dir="ltr">'.e(Money::format($installment->paidCents())).'</bdi>', 'left' => '<bdi dir="ltr">'.e(Money::format($installment->remainingCents())).'</bdi>']) !!}</p>
                                @endif
                            </div>
                            <p class="shrink-0 font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($installment->amount_cents) }}</bdi></p>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="flex flex-col gap-2.5" aria-labelledby="rent-payments" x-data="{ pdfLang: '{{ app()->getLocale() }}' }">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="rent-payments" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Payments') }}</h2>
                    @if ($this->payments->isNotEmpty())<x-pdf-lang />@endif
                </div>
                @if ($this->payments->isEmpty())
                    <x-empty-state icon="receipt">{{ __('No rent payments yet.') }}</x-empty-state>
                @else
                    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                        @foreach ($this->payments as $payment)
                            <li wire:key="payment-{{ $payment->id }}">
                                <a @include('partials.pdf-link', ['urls' => Locales::each(fn ($l) => Documents::rentReceiptUrl($payment, $l))]) download class="pressable flex items-center gap-3 py-[13px]" data-test="tenant-receipt">
                                    <x-history-icon payment />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-[14.5px] font-semibold">{!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($payment->receiptNumber()).'</bdi>']) !!}</p>
                                        <p class="mt-0.5 truncate text-[12.5px] text-muted">{{ $date($payment->payment_date) }} · {{ __('For :period', ['period' => $period($payment->installment)]) }}</p>
                                    </div>
                                    <p class="shrink-0 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></p>
                                    <x-icon name="download" :size="16" class="-me-1 text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
</div>
