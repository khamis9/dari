<?php

use App\Models\RentInstallment;
use App\Models\RentPayment;
use App\Notifications\Admin\PaymentRecorded;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Money;
use App\Support\WhatsApp;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/*
| A cash rent payment against one installment: all of what is left, or part of it (never more). It gets its
| receipt voucher number from the company's voucher book; after saving, the lease page offers the receipt
| on WhatsApp and as a PDF.
*/
new #[Title('Rent payment')] class extends Component {
    #[Locked]
    public RentInstallment $installment;

    #[Locked]
    public ?RentPayment $rentPayment = null;

    public string $amount = '';
    public string $payment_date = '';
    public string $notes = '';

    public function mount(?RentInstallment $installment = null, ?RentPayment $rentPayment = null): void
    {
        if ($rentPayment?->exists) {
            $this->authorize('update', $rentPayment);

            $this->rentPayment = $rentPayment;
            $this->installment = $rentPayment->installment;
            $this->amount = Money::toInput($rentPayment->amount_cents);
            $this->payment_date = $rentPayment->payment_date->toDateString();
            $this->notes = (string) $rentPayment->notes;
        } else {
            $this->authorize('recordPayment', $installment->lease);
            abort_if($installment->isPaid(), 404);

            $this->installment = $installment;
            $this->payment_date = now('Asia/Beirut')->toDateString();
            $this->amount = Money::toInput($installment->remainingCents());
        }

        $this->installment->load('lease.property.building', 'lease.tenant');
    }

    /** The most this payment can be: what is left on the installment (plus this payment itself, when editing). */
    #[Computed]
    public function maxCents(): int
    {
        return $this->installment->remainingCents() + ($this->rentPayment?->amount_cents ?? 0);
    }

    public function fillRemaining(): void
    {
        $this->amount = Money::toInput($this->maxCents);
        $this->resetErrorBag('amount');
    }

    public function save(): void
    {
        $this->rentPayment ? $this->authorize('update', $this->rentPayment) : $this->authorize('recordPayment', $this->installment->lease);

        $cents = Money::parse($this->amount);

        $this->validate([
            'amount' => ['required', function (string $attribute, mixed $value, Closure $fail) use ($cents): void {
                if ($cents === null || $cents <= 0) {
                    $fail(__('Enter an amount like 125 or 125.50.'));
                }
            }],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'amount' => __('Amount (USD)'),
            'payment_date' => __('Date'),
            'notes' => __('Notes'),
        ]);

        // The installment is locked while the payment is checked and saved: two payments at the same moment
        // can never add up to more than the rent.
        $payment = DB::transaction(function () use ($cents): ?RentPayment {
            $installment = RentInstallment::whereKey($this->installment->id)->lockForUpdate()->firstOrFail();
            $paidByOthers = (int) $installment->payments()
                ->when($this->rentPayment, fn ($q) => $q->whereKeyNot($this->rentPayment->id))
                ->sum('amount_cents');
            $left = $installment->amount_cents - $paidByOthers;

            if ($cents > $left) {
                $this->addError('amount', __('This is more than what is left on this rent: :amount.', ['amount' => Money::format(max(0, $left))]));

                return null;
            }

            $payment = $this->rentPayment ?? new RentPayment([
                'lease_id' => $installment->lease_id,
                'rent_installment_id' => $installment->id,
                'method' => 'cash',
            ]);
            if (! $payment->exists) {
                $payment->setRelation('lease', $this->installment->lease);
            }
            $payment->fill([
                'amount_cents' => $cents,
                'payment_date' => $this->payment_date,
                'notes' => trim($this->notes) === '' ? null : trim($this->notes),
            ])->save();

            return $payment;
        });

        if ($payment === null) {
            return;
        }

        if ($this->rentPayment === null) {
            PaymentRecorded::sendFor($payment);
        }

        // The lease page shows the receipt buttons for this payment.
        session()->flash('rent_receipt_payment_id', $payment->id);

        $this->redirectRoute('admin.leases.show', $this->installment->lease_id, navigate: true);
    }

    public function delete(): void
    {
        abort_unless($this->rentPayment !== null, 404);
        $this->authorize('delete', $this->rentPayment);

        Flux::modal('delete-rent-payment')->close();

        $this->rentPayment->delete();

        $this->redirectRoute('admin.leases.show', $this->installment->lease_id, navigate: true);
    }
}; ?>

@php
    $lease = $installment->lease;
    $back = route('admin.leases.show', $lease);
    $title = $rentPayment ? __('Edit rent payment') : __('Record rent payment');
    $period = $installment->period_from->translatedFormat('j M Y').' – '.$installment->period_to->translatedFormat('j M Y');
@endphp

<div class="leading-[normal]">
    <x-top-bar :back="$back" :label="$lease->property->fullLabel()"
               :crumbs="[[__('Rentals'), route('admin.rentals.index')], [$lease->property->fullLabel(), $back], [$title, null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$title">
            <x-slot:description><bdi>{{ $lease->tenant->name }}</bdi> · <bdi>{{ $lease->property->fullLabel() }}</bdi></x-slot:description>
        </x-page-header>

        {{-- Which rent this is for. --}}
        <section class="flex items-center justify-between gap-3 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="installment">
            <div class="min-w-0">
                <p class="text-[12.5px] text-muted">{{ __('Rent for') }}</p>
                <p class="mt-0.5 text-[15px] font-bold">{{ $period }}</p>
                <p class="mt-0.5 text-[13px] text-muted">{{ __('Due on :date', ['date' => $installment->due_on->translatedFormat('j M Y')]) }}</p>
            </div>
            <div class="shrink-0 text-end">
                <p class="font-latin text-[17px] font-extrabold"><bdi dir="ltr">{{ Money::format($installment->amount_cents) }}</bdi></p>
                @if ($installment->paidCents() > 0)
                    <p class="mt-0.5 text-[12.5px] text-muted">{!! __(':amount left', ['amount' => '<bdi dir="ltr">'.e(Money::format($installment->remainingCents())).'</bdi>']) !!}</p>
                @endif
            </div>
        </section>

        @if ($rentPayment)
            @php($rentPayment->loadMissing('collectedBy:id,name'))
            <section class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="receipt">
                <div class="flex items-center gap-3">
                    <x-history-icon payment />
                    <div class="min-w-0">
                        <p class="text-[15px] font-bold">{!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($rentPayment->receiptNumber()).'</bdi>']) !!}</p>
                        <p class="mt-0.5 text-[13px] text-muted" data-test="collected-by">
                            @if ($rentPayment->collectedBy)
                                {!! __('Collected by :name', ['name' => '<bdi>'.e($rentPayment->collectedBy->name).'</bdi>']) !!}
                            @else
                                {{ __('Collector not recorded') }}
                            @endif
                        </p>
                    </div>
                </div>
                <div class="grid gap-2.5 lg:grid-cols-2">
                    <x-pdf-action icon="download" :urls="Locales::each(fn ($l) => Documents::rentReceiptUrl($rentPayment, $l))" download data-test="receipt-download">{{ __('Download PDF') }}</x-pdf-action>
                    <x-pdf-action icon="print" :urls="Locales::each(fn ($l) => Documents::rentReceiptUrl($rentPayment, $l, print: true))" target="_blank" rel="noopener" data-test="receipt-print">{{ __('Print') }}</x-pdf-action>
                    <x-pdf-action icon="whatsapp" :urls="Locales::each(fn ($l) => WhatsApp::rentReceiptPdfUrl($rentPayment, $l))" :default="$rentPayment->lease->tenant->preferredLocale()" target="_blank" rel="noopener" data-test="receipt-pdf-whatsapp">{{ __('Send receipt PDF on WhatsApp') }}</x-pdf-action>
                </div>
            </section>
        @endif

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline lg:max-w-2xl">
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" data-test="rent-amount" />
                <flux:input wire:model="payment_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />
            </div>
            <p class="-mt-2 text-[13px] leading-relaxed text-muted">{{ __('A part of the rent can be paid now and the rest later.') }}</p>

            @if (! $rentPayment && $installment->paidCents() > 0)
                <x-button wire:click="fillRemaining" size="sm" icon="check" class="-mt-1 self-start">
                    {{ __('All that is left') }} · <bdi dir="ltr">{{ Money::format($this->maxCents) }}</bdi>
                </x-button>
            @endif

            <flux:textarea wire:model="notes" :label="__('Notes')" :description="__('Only you see the notes: they are not on the receipt.')" rows="3" />

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" variant="gold" class="flex-1" data-test="save-rent-payment">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="$back">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($rentPayment)
            <x-delete-action name="delete-rent-payment" :label="__('Delete payment')" :heading="__('Delete this payment?')"
                             :text="__('The rent it paid is due again. This cannot be undone.')" />
        @endif
    </div>
</div>
