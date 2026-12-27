<?php

use App\Livewire\Concerns\ManagesAccountAccess;
use App\Models\Lease;
use App\Models\Property;
use App\Models\RentPayment;
use App\Models\User;
use App\Notifications\LeaseNotification;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Money;
use App\Support\WhatsApp;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| One lease: its terms, the rent schedule (each installment with what is paid and a "Record payment"
| button), the rent payments with their receipts, the renewal history, and WhatsApp reminders to the tenant.
*/
new #[Title('Lease')] class extends Component {
    use ManagesAccountAccess;

    public Lease $lease;

    /** The rent payment just saved, for the receipt buttons. */
    #[Locked]
    public ?int $receiptPaymentId = null;

    public function mount(Lease $lease): void
    {
        $this->authorize('update', $lease);

        $this->lease = $lease->load('property.building', 'property.owner:id,name', 'tenant', 'rents', 'previousLease', 'nextLease');

        $id = session('rent_receipt_payment_id');
        if ($id !== null && $lease->payments()->whereKey($id)->exists()) {
            $this->receiptPaymentId = (int) $id;
        }

        // A tenant just added with this lease: the invite to send.
        $this->takeFlashedInvite();
    }

    #[Computed]
    public function installments()
    {
        return $this->lease->installments()->withSum('payments', 'amount_cents')->get();
    }

    #[Computed]
    public function payments()
    {
        return $this->lease->payments()
            ->with('installment:id,lease_id,sequence,period_from,period_to', 'collectedBy:id,name')
            ->orderByDesc('payment_date')->orderByDesc('id')
            ->get();
    }

    #[Computed]
    public function receiptPayment(): ?RentPayment
    {
        return $this->receiptPaymentId ? RentPayment::with('lease.tenant', 'lease.property.building', 'installment')->find($this->receiptPaymentId) : null;
    }

    /** The rent reminder on WhatsApp: the oldest overdue installment, or the next one due. */
    #[Computed]
    public function reminderUrl(): ?string
    {
        return WhatsApp::rentReminderUrl($this->lease->setRelation('installments', $this->installments));
    }

    /** Only a lease without payments can be deleted; its schedule goes with it. */
    public function delete(): void
    {
        $this->authorize('delete', $this->lease);

        DB::transaction(function (): void {
            LeaseNotification::forgetFor($this->lease);
            $this->lease->delete();
        });

        $this->redirectRoute('admin.rentals.index', navigate: true);
    }

    protected function accountUser(): User
    {
        return $this->lease->tenant;
    }

    protected function authorizeAccountAccess(): void
    {
        $this->authorize('manageTenant', $this->lease->tenant);
    }
}; ?>

@php
    $property = $lease->property;
    $tenant = $lease->tenant;
    $installments = $this->installments;
    $lease->setRelation('installments', $installments);
    $next = $lease->nextDueInstallment();
    $overdue = $lease->overdueCents();
    $paid = $installments->sum(fn ($i) => $i->paidCents());
    $total = $installments->sum('amount_cents');
    $date = fn ($d) => $d?->translatedFormat('j M Y');
    $period = fn ($i) => $i->period_from->translatedFormat('j M Y').' – '.$i->period_to->translatedFormat('j M Y');
    $region = $property->effectiveRegion()?->label();
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.rentals.index')" :label="__('Rentals')"
               :crumbs="[[__('Rentals'), route('admin.rentals.index')], [$property->fullLabel(), null]]">
        <x-button variant="link" size="sm" :href="route('admin.leases.edit', $lease)">{{ __('Edit') }}</x-button>
    </x-top-bar>

    <x-page-header :title="$property->fullLabel()" class="mb-5 max-lg:hidden">
        <x-slot:description><bdi>{{ $tenant->name }}</bdi> · {{ $date($lease->starts_on) }} – {{ $date($lease->ends_on) }}</x-slot:description>
        <x-button variant="link" size="sm" :href="route('admin.leases.edit', $lease)">{{ __('Edit') }}</x-button>
        @unless ($lease->isRenewed())
            <x-button size="sm" icon="key" :href="route('admin.leases.renew', $lease)">{{ __('Renew lease') }}</x-button>
        @endunless
    </x-page-header>

    <div class="flex flex-col gap-[18px] pt-1 lg:grid lg:grid-cols-1 lg:items-start lg:gap-5 lg:pt-0 xl:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <div class="contents lg:grid lg:grid-cols-2 lg:items-start lg:gap-4 xl:flex xl:flex-col xl:items-stretch">
            {{-- Just after recording a rent payment: its receipt, to send or download. --}}
            @if ($this->receiptPayment)
                @php $receipt = $this->receiptPayment; @endphp
                <section class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline lg:col-span-2" role="status" data-test="rent-receipt-card">
                    <p class="flex items-center gap-3 text-[15px] font-bold">
                        <x-history-icon payment />
                        <span class="min-w-0">
                            <span class="block">{!! __('Payment saved: :amount.', ['amount' => '<bdi dir="ltr" class="font-latin">'.e(Money::format($receipt->amount_cents)).'</bdi>']) !!}</span>
                            <span class="mt-0.5 block text-[13px] font-medium text-muted" data-test="receipt-number">{!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($receipt->receiptNumber()).'</bdi>']) !!}</span>
                        </span>
                    </p>
                    <x-pdf-action icon="whatsapp" :urls="Locales::each(fn ($l) => WhatsApp::rentReceiptPdfUrl($receipt, $l))" :default="$tenant->preferredLocale()" target="_blank" rel="noopener" data-test="receipt-pdf-whatsapp">{{ __('Send receipt PDF on WhatsApp') }}</x-pdf-action>
                    <x-button icon="whatsapp" :href="WhatsApp::rentReceiptUrl($receipt)" target="_blank" rel="noopener">{{ __('Send receipt on WhatsApp') }}</x-button>
                    <x-pdf-action icon="download" :urls="Locales::each(fn ($l) => Documents::rentReceiptUrl($receipt, $l))" download data-test="receipt-download">{{ __('Download receipt PDF') }}</x-pdf-action>
                    <x-pdf-action icon="print" :urls="Locales::each(fn ($l) => Documents::rentReceiptUrl($receipt, $l, print: true))" target="_blank" rel="noopener" data-test="receipt-print">{{ __('Print') }}</x-pdf-action>
                </section>
            @endif

            @if ($inviteUrl || $temporaryPassword)
                <div class="lg:col-span-2"><x-account-access :user="$tenant" :invite-url="$inviteUrl" :temporary-password="$temporaryPassword" /></div>
            @endif

            {{-- Phones: who and where. --}}
            <section class="flex items-center gap-3.5 lg:hidden">
                @if ($property->isUnit())
                    <x-unit-tile variant="ink" :number="$property->name" />
                @else
                    <x-property-photo :property="$property" class="size-14 shrink-0 rounded-2xl" />
                @endif
                <div class="min-w-0">
                    <h1 class="text-[22px] font-extrabold wrap-anywhere ltr:tracking-[-0.4px] rtl:font-bold rtl:leading-[1.3]"><bdi>{{ $tenant->name }}</bdi></h1>
                    <p class="mt-[3px] text-[13.5px] text-muted"><bdi>{{ $property->fullLabel() }}</bdi></p>
                </div>
            </section>

            {{-- Rent: what is due next, what is overdue, and the reminder. --}}
            <section class="flex flex-col gap-4 rounded-[22px] bg-surface p-5 shadow-raised" data-test="rent-card">
                <div class="flex items-start justify-between gap-3">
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
                    <x-lease-chip :lease="$lease" class="mt-1" />
                </div>

                @if ($next)
                    <x-button variant="gold" size="lg" icon="cash" :href="route('admin.rent-payments.create', $next)" data-test="record-rent">{{ __('Record rent payment') }}</x-button>
                @endif
                @if ($this->reminderUrl)
                    <x-button icon="whatsapp" class="h-12!" :href="$this->reminderUrl" target="_blank" rel="noopener" data-test="whatsapp-rent-reminder">{{ __('Send rent reminder') }}</x-button>
                @endif
                @if ($lease->renewalIsDue())
                    <x-button icon="whatsapp" :href="WhatsApp::leaseRenewalUrl($lease)" target="_blank" rel="noopener" data-test="whatsapp-renewal">{{ __('Send renewal reminder') }}</x-button>
                @endif
                @unless ($lease->isRenewed())
                    <x-button :variant="$lease->renewalIsDue() ? 'black' : 'link'" icon="key" :href="route('admin.leases.renew', $lease)" class="lg:hidden" data-test="renew-lease">{{ __('Renew lease') }}</x-button>
                @endunless

                <div class="grid grid-cols-2 gap-3 border-t border-line pt-3.5 text-[13px]">
                    <div>
                        <p class="text-muted">{{ __('Collected') }}</p>
                        <p class="mt-0.5 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($paid) }}</bdi></p>
                    </div>
                    <div>
                        <p class="text-muted">{{ __('Whole lease') }}</p>
                        <p class="mt-0.5 font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($total) }}</bdi></p>
                    </div>
                </div>
            </section>

            {{-- The terms, like a row of the Excel sheet. --}}
            <section class="flex flex-col gap-2 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="lease-terms" data-test="lease-terms">
                <h2 id="lease-terms" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Lease') }}</h2>
                <dl class="divide-y divide-line">
                    @php
                        $rows = [
                            [__('Tenant'), null],
                            [__('Property'), null],
                            [__('Region'), $region],
                            [__('Floor'), $property->floor],
                            [__('Area'), $property->area !== null ? Property::displayArea($property->area).' m²' : null],
                            [__('Signing date'), $date($lease->signed_on)],
                            [__('Period'), $date($lease->starts_on).' – '.$date($lease->ends_on)],
                            [__('Renewal date'), $date($lease->renews_on)],
                            [__('Paid every'), Lease::frequencyLabel($lease->frequency_months, trans_choice(':count month|:count months', $lease->frequency_months))],
                            [__('Payment method'), __('Cash')],
                        ];
                    @endphp
                    @foreach ($rows as [$label, $value])
                        <div class="flex min-h-10 items-center justify-between gap-4 py-2">
                            <dt class="shrink-0 text-[13.5px] text-muted">{{ $label }}</dt>
                            <dd @class(['min-w-0 text-end text-[14px] font-semibold', 'text-owes' => $label === __('Renewal date') && $lease->renewalIsDue()])>
                                @if ($label === __('Tenant'))
                                    <a href="{{ route('admin.tenants.show', $tenant) }}" wire:navigate class="rounded-md hover:underline" data-test="tenant-link"><bdi>{{ $tenant->name }}</bdi></a>
                                    <bdi dir="ltr" class="block text-[12.5px] font-normal text-muted">{{ User::displayPhone($tenant->phone) }}</bdi>
                                @elseif ($label === __('Property'))
                                    <a href="{{ route('admin.properties.show', $property) }}" wire:navigate class="rounded-md hover:underline"><bdi>{{ $property->fullLabel() }}</bdi></a>
                                    @if ($property->owner)<span class="block text-[12.5px] font-normal text-muted">{{ __('Client: :name', ['name' => $property->owner->name]) }}</span>@endif
                                @else
                                    <bdi>{{ $value ?? '—' }}</bdi>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                    <div class="flex min-h-10 items-start justify-between gap-4 py-2">
                        <dt class="shrink-0 pt-px text-[13.5px] text-muted">{{ __('Rent') }}</dt>
                        <dd class="text-end text-[14px] font-semibold" data-test="lease-rents">
                            @foreach ($lease->rents as $rent)
                                <span class="block">{{ __('Year :year', ['year' => $rent->year_number]) }} · <bdi dir="ltr" class="font-latin">{{ Money::format($rent->rent_cents) }}</bdi></span>
                            @endforeach
                        </dd>
                    </div>
                </dl>
                @if (filled($lease->notes))
                    <p class="rounded-[14px] bg-segment/60 px-3.5 py-3 text-[14px] leading-relaxed whitespace-pre-line text-fg-2 wrap-anywhere" dir="auto">{{ $lease->notes }}</p>
                @endif
                <x-button variant="link" size="sm" :href="route('admin.leases.edit', $lease)" class="-mb-1 max-lg:hidden">{{ __('Edit lease') }}</x-button>
            </section>

            {{-- The renewal chain: the lease this one renews, and the one that renews it. --}}
            @if ($lease->previousLease || $lease->nextLease)
                <section class="flex flex-col gap-2 rounded-[22px] bg-surface p-5 shadow-hairline" aria-labelledby="lease-history" data-test="lease-history">
                    <h2 id="lease-history" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Renewals') }}</h2>
                    <ul class="divide-y divide-line">
                        @foreach (array_filter([[__('Previous lease'), $lease->previousLease], [__('Renewed by'), $lease->nextLease]], fn ($row) => $row[1] !== null) as [$label, $other])
                            <li>
                                <a href="{{ route('admin.leases.show', $other) }}" wire:navigate class="pressable flex min-h-12 items-center justify-between gap-3 py-2">
                                    <span class="min-w-0">
                                        <span class="block text-[12.5px] text-muted">{{ $label }}</span>
                                        <span class="block text-[14px] font-semibold">{{ $date($other->starts_on) }} – {{ $date($other->ends_on) }}</span>
                                    </span>
                                    <x-icon name="forward" :size="18" class="text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <div class="flex flex-col gap-[18px] lg:gap-5">
            {{-- The rent schedule. --}}
            <section class="flex flex-col gap-2.5" aria-labelledby="rent-schedule">
                <h2 id="rent-schedule" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Rent schedule') }}</h2>

                <x-data-table query="''" :label="__('Rent schedule')" class="max-lg:hidden">
                    <x-slot:head>
                        <x-th>{{ __('Due on') }}</x-th>
                        <x-th end>{{ __('Amount') }}</x-th>
                        <x-th>{{ __('Status') }}</x-th>
                        <x-th><span class="sr-only">{{ __('Actions') }}</span></x-th>
                    </x-slot:head>
                    @foreach ($installments as $installment)
                        <x-tr wire:key="installment-row-{{ $installment->id }}" data-test="installment-row">
                            <td class="whitespace-nowrap">
                                <span class="block font-semibold">{{ $date($installment->due_on) }}</span>
                                <span class="block text-[12.5px] text-muted">{{ $period($installment) }}</span>
                            </td>
                            <td class="text-end whitespace-nowrap">
                                <bdi dir="ltr" class="block font-latin font-semibold">{{ Money::format($installment->amount_cents) }}</bdi>
                                @if ($installment->paidCents() > 0 && ! $installment->isPaid())
                                    <span class="block text-[12.5px] text-muted">{!! __(':amount left', ['amount' => '<bdi dir="ltr">'.e(Money::format($installment->remainingCents())).'</bdi>']) !!}</span>
                                @endif
                            </td>
                            <td><x-rent-chip :status="$installment->status()" /></td>
                            <td class="text-end text-[13.5px] font-semibold whitespace-nowrap">
                                @unless ($installment->isPaid())
                                    <a href="{{ route('admin.rent-payments.create', $installment) }}" wire:navigate class="rounded-md hover:underline" aria-label="{{ __('Record payment') }}" data-test="record-installment">{{ __('Record') }}</a>
                                @endunless
                            </td>
                        </x-tr>
                    @endforeach
                </x-data-table>

                <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline lg:hidden">
                    @foreach ($installments as $installment)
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
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                <p class="font-latin text-[15px] font-bold"><bdi dir="ltr">{{ Money::format($installment->amount_cents) }}</bdi></p>
                                @unless ($installment->isPaid())
                                    <a href="{{ route('admin.rent-payments.create', $installment) }}" wire:navigate
                                       class="-me-2 flex h-9 items-center gap-1 rounded-lg px-2 text-[13px] font-semibold hover:bg-fg/5" data-test="record-installment">
                                        <x-icon name="cash" :size="15" class="text-gold-text" />{{ __('Record') }}
                                    </a>
                                @endunless
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>

            {{-- Rent payments with their receipts. --}}
            <section class="flex flex-col gap-2.5" aria-labelledby="rent-payments" x-data="{ pdfLang: '{{ app()->getLocale() }}' }">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="rent-payments" class="text-[18px] font-bold ltr:tracking-[-0.2px] rtl:leading-[1.3]">{{ __('Rent payments') }}</h2>
                    @if ($this->payments->isNotEmpty())<x-pdf-lang />@endif
                </div>

                @if ($this->payments->isEmpty())
                    <x-empty-state icon="receipt">{{ __('No rent payments yet.') }}</x-empty-state>
                @else
                    <ul class="divide-y divide-line rounded-[20px] bg-surface px-4 py-1 shadow-hairline">
                        @foreach ($this->payments as $payment)
                            <li wire:key="rent-payment-{{ $payment->id }}" class="flex items-center gap-1" data-test="rent-payment">
                                <a href="{{ route('admin.rent-payments.edit', $payment) }}" wire:navigate class="pressable flex min-w-0 flex-1 items-center gap-3 py-[13px]">
                                    <x-history-icon payment />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-[14.5px] font-semibold">{!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($payment->receiptNumber()).'</bdi>']) !!} · {{ $date($payment->payment_date) }}</p>
                                        <p class="mt-0.5 truncate text-[12.5px] text-muted">{{ __('For :period', ['period' => $period($payment->installment)]) }}</p>
                                        <p class="mt-0.5 truncate text-[12.5px] text-muted">
                                            @if ($payment->collectedBy)
                                                {!! __('Collected by :name', ['name' => '<bdi>'.e($payment->collectedBy->name).'</bdi>']) !!}
                                            @else
                                                {{ __('Collector not recorded') }}
                                            @endif
                                        </p>
                                    </div>
                                    <p class="shrink-0 font-latin text-[15px] font-bold text-ok"><bdi dir="ltr">{{ Money::format($payment->amount_cents) }}</bdi></p>
                                </a>
                                <a @include('partials.pdf-link', ['urls' => Locales::each(fn ($l) => Documents::rentReceiptUrl($payment, $l))]) download class="-me-2 flex size-11 shrink-0 items-center justify-center rounded-xl text-muted hover:bg-fg/5 hover:text-fg"
                                   aria-label="{{ __('Download receipt :number', ['number' => $payment->receiptNumber()]) }}" data-test="rent-receipt-download">
                                    <x-icon name="download" :size="18" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <livewire:attachments :record="$lease" wire:key="lease-documents" />

            @can('delete', $lease)
                <x-delete-action name="delete-lease" :label="__('Delete lease')" :heading="__('Delete this lease?')"
                                 :text="__('Its rent schedule is deleted with it. This cannot be undone.')" />
            @endcan
        </div>
    </div>
</div>
