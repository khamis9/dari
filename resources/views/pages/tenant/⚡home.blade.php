<?php

use App\Support\Locales;
use App\Models\RentPayment;
use App\Pdf\Documents;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A tenant's home: each lease they have now (the rent due next, anything overdue), then their earlier leases.
*/
new #[Title('My rent')] class extends Component {
    #[Computed]
    public function leases()
    {
        return Auth::user()->leases()
            ->with(['property.building:id,name', 'nextLease:id,previous_lease_id', 'installments' => fn ($q) => $q->withSum('payments', 'amount_cents')])
            ->orderByDesc('starts_on')
            ->get();
    }

    #[Computed]
    public function latestPayments()
    {
        return RentPayment::query()
            ->whereIn('lease_id', $this->leases->modelKeys())
            ->with('installment:id,period_from,period_to')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->limit(5)
            ->get();
    }
}; ?>

@php
    $current = $this->leases->filter(fn ($l) => in_array($l->status(), ['active', 'upcoming'], true) || $l->overdueCents() > 0);
    $past = $this->leases->diff($current);
    $date = fn ($d) => $d->translatedFormat('j M Y');
@endphp

<div class="flex flex-col gap-[22px] leading-[normal] lg:gap-6">
    <x-greeting :name="auth()->user()->name" class="lg:hidden" />
    <x-greeting :name="auth()->user()->name" desktop class="max-lg:hidden" />

    <section class="flex flex-col gap-3.5 lg:grid lg:grid-cols-2 lg:gap-4 xl:grid-cols-3" aria-labelledby="my-leases">
        <h2 id="my-leases" class="sr-only">{{ __('My leases') }}</h2>

        @if ($current->isEmpty())
            <x-empty-state icon="key" class="lg:col-span-full">{{ __('No lease is linked to your account yet.') }}</x-empty-state>
        @else
            @foreach ($current as $lease)
                @php
                    $next = $lease->nextDueInstallment();
                    $overdue = $lease->overdueCents();
                    $property = $lease->property;
                @endphp
                {{-- One black card per lease, like a client's property card. --}}
                <a href="{{ route('tenant.leases.show', $lease) }}" wire:navigate wire:key="lease-{{ $lease->id }}" data-test="tenant-lease-card"
                   class="pressable relative isolate flex flex-col gap-3.5 overflow-hidden rounded-[22px] bg-ink p-5 text-on-ink ring-1 ring-ink-edge">
                    <img src="/brand/dari/dari-mark-white.svg" alt="" aria-hidden="true" class="pointer-events-none absolute -end-[30px] -bottom-[29px] -z-10 h-auto w-[120px] opacity-[.28] select-none">

                    <div class="flex items-center justify-between gap-2.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex h-11 max-w-24 min-w-11 shrink-0 items-center justify-center rounded-[13px] bg-gold/16 px-1 font-latin text-[15px] font-extrabold text-gold">
                                @if ($property->isUnit())
                                    <span class="sr-only">{{ $property->type->label() }}</span>
                                    <bdi class="truncate">{{ $property->name }}</bdi>
                                @else
                                    <x-icon name="key" :size="20" />
                                @endif
                            </span>
                            <div class="min-w-0">
                                <p class="truncate text-[15px] font-bold"><bdi>{{ $property->isUnit() ? $property->building->name : $property->name }}</bdi></p>
                                <p class="mt-px text-[13px] text-on-ink-muted">{{ $date($lease->starts_on) }} – {{ $date($lease->ends_on) }}</p>
                            </div>
                        </div>
                        <x-icon name="forward" :size="20" class="text-on-ink-muted" />
                    </div>

                    <div class="flex items-end justify-between gap-2.5 border-t border-gold/30 pt-3.5">
                        <div class="min-w-0">
                            <p class="text-[13px] text-on-ink-muted">{{ $overdue > 0 ? __('Rent overdue') : ($next ? __('Next rent') : __('Rent')) }}</p>
                            @if ($next)
                                <p class="mt-0.5 font-latin text-[36px] font-extrabold tracking-[-1px]">
                                    <x-amount :cents="$overdue > 0 ? $overdue : $next->remainingCents()" cents-class="text-[22px] text-on-ink-muted" />
                                </p>
                                <p class="text-[13px] text-on-ink-muted">{{ $next->isOverdue() ? __('Due since :date', ['date' => $date($next->due_on)]) : __('Due on :date', ['date' => $date($next->due_on)]) }}</p>
                            @else
                                <p class="mt-0.5 text-[22px] font-extrabold">{{ __('All paid') }}</p>
                            @endif
                        </div>
                        @if ($next)
                            <x-rent-chip :status="$overdue > 0 ? 'overdue' : $next->status()" />
                        @else
                            <x-rent-chip status="paid" />
                        @endif
                    </div>
                </a>
            @endforeach
        @endif
    </section>

    <x-push-prompt />

    {{-- The latest rent payments, each opening its receipt. --}}
    @if ($this->latestPayments->isNotEmpty())
        <section class="flex flex-col gap-2.5 lg:max-w-[720px]" aria-labelledby="latest-rent-payments" x-data="{ pdfLang: '{{ app()->getLocale() }}' }">
            <div class="flex items-center justify-between gap-3">
                <h2 id="latest-rent-payments" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Latest payments') }}</h2>
                <x-pdf-lang />
            </div>
            <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                @foreach ($this->latestPayments as $payment)
                    <li wire:key="latest-rent-payment-{{ $payment->id }}">
                        <a @include('partials.pdf-link', ['urls' => Locales::each(fn ($l) => Documents::rentReceiptUrl($payment, $l))]) download class="pressable flex items-center gap-3 py-[13px]" data-test="tenant-receipt">
                            <x-history-icon payment />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[14.5px] font-semibold">{!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($payment->receiptNumber()).'</bdi>']) !!}</p>
                                <p class="mt-0.5 truncate text-[12.5px] text-muted">{{ $date($payment->payment_date) }} · {{ __('For :period', ['period' => $date($payment->installment->period_from).' – '.$date($payment->installment->period_to)]) }}</p>
                            </div>
                            <p class="shrink-0 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></p>
                            <x-icon name="download" :size="16" class="-me-1 text-muted" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($past->isNotEmpty())
        <section class="flex flex-col gap-2.5 lg:max-w-[720px]" aria-labelledby="past-leases">
            <h2 id="past-leases" class="text-[19px] font-bold ltr:tracking-[-0.3px] rtl:leading-[1.3]">{{ __('Earlier leases') }}</h2>
            <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                @foreach ($past as $lease)
                    <li wire:key="past-lease-{{ $lease->id }}">
                        <a href="{{ route('tenant.leases.show', $lease) }}" wire:navigate class="pressable flex items-center gap-3 py-3.5">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-[14.5px] font-semibold"><bdi>{{ $lease->property->fullLabel() }}</bdi></p>
                                <p class="mt-0.5 text-[12.5px] text-muted">{{ $date($lease->starts_on) }} – {{ $date($lease->ends_on) }}</p>
                            </div>
                            <x-lease-chip :lease="$lease" :renewal="false" />
                            <x-icon name="forward" :size="18" class="text-muted" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
