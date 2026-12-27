<?php

use App\Models\Property;
use App\Models\Payment;
use App\Notifications\Admin\PaymentRecorded;
use App\Pdf\Documents;
use App\Support\Locales;
use App\Support\Money;
use App\Support\WhatsApp;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Payment')] class extends Component {
    public Property $property;
    public ?Payment $payment = null;

    public string $amount = '';
    public string $payment_date = '';
    public string $notes = '';

    /** What it is for, printed on the receipt ("Payment on account" when empty), and the period it covers. */
    public string $description = '';
    public string $period_from = '';
    public string $period_to = '';

    public function mount(?Property $property = null, ?Payment $payment = null): void
    {
        $payment?->exists ? $this->authorize('update', $payment) : $this->authorize('recordPayment', $property);

        if ($payment?->exists) {
            $this->payment = $payment;
            $this->property = $payment->property;
            $this->amount = Money::toInput($payment->amount_cents);
            $this->payment_date = $payment->payment_date->toDateString();
            $this->notes = (string) $payment->notes;
            $this->description = (string) $payment->description;
            $this->period_from = (string) $payment->period_from?->toDateString();
            $this->period_to = (string) $payment->period_to?->toDateString();
        } else {
            $this->property = $property;
            // The manager works in Beirut: "today" is his day, not UTC's.
            $this->payment_date = now('Asia/Beirut')->toDateString();
        }
    }

    /** What the property owes right now, in cents; 0 when it is settled or in credit. */
    #[Computed]
    public function owedCents(): int
    {
        return max(0, $this->property->balanceCents());
    }

    /** "Full balance": fill the amount with everything the property owes. */
    public function fillFullBalance(): void
    {
        $this->authorize('recordPayment', $this->property);

        if ($this->owedCents > 0) {
            $this->amount = Money::toInput($this->owedCents);
            $this->resetErrorBag('amount');
        }
    }

    public function save(): void
    {
        $this->payment ? $this->authorize('update', $this->payment) : $this->authorize('recordPayment', $this->property);

        $cents = Money::parse($this->amount);

        $this->validate([
            'amount' => ['required', function (string $attribute, mixed $value, Closure $fail) use ($cents): void {
                if ($cents === null || $cents <= 0) {
                    $fail(__('Enter an amount like 125 or 125.50.'));
                } elseif ($cents > 100_000_000) {
                    $fail(__('The amount cannot be more than $1,000,000.'));
                }
            }],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string', 'max:200'],
            'period_from' => ['nullable', 'required_with:period_to', 'date_format:Y-m-d'],
            'period_to' => ['nullable', 'required_with:period_from', 'date_format:Y-m-d', 'after_or_equal:period_from'],
        ], [], [
            'amount' => __('Amount (USD)'),
            'payment_date' => __('Date'),
            'notes' => __('Notes'),
            'description' => __('For (on the receipt)'),
            'period_from' => __('Period from'),
            'period_to' => __('Period to'),
        ]);

        $payment = DB::transaction(function () use ($cents): Payment {
            $payment = $this->payment ?? new Payment(['property_id' => $this->property->id, 'method' => 'cash']);
            $payment->fill([
                'amount_cents' => $cents,
                'payment_date' => $this->payment_date,
                'notes' => trim($this->notes) === '' ? null : trim($this->notes),
                'description' => trim($this->description) === '' ? null : trim($this->description),
                'period_from' => $this->period_from === '' ? null : $this->period_from,
                'period_to' => $this->period_to === '' ? null : $this->period_to,
            ])->save();

            return $payment;
        });

        if ($this->payment === null) {
            PaymentRecorded::sendFor($payment);
        }

        // The property page shows the "Send receipt on WhatsApp" button for this payment.
        session()->flash('receipt_payment_id', $payment->id);

        $this->redirectRoute('admin.properties.show', $this->property, navigate: true);
    }

    public function delete(): void
    {
        abort_unless($this->payment !== null, 404);
        $this->authorize('delete', $this->payment);

        Flux::modal('delete-payment')->close();

        DB::transaction(fn () => $this->payment->delete());

        $this->redirectRoute('admin.properties.show', $this->property, navigate: true);
    }
}; ?>

<div class="leading-[normal]">
    @php($property->loadMissing('building:id,name', 'owner:id,name'))
    <x-top-bar :back="route('admin.properties.show', $property)"
               :label="$property->label()"
               :crumbs="[[__('Properties'), route('admin.home')], ...($property->building ? [[$property->building->name, route('admin.buildings.show', $property->building)]] : []), [$property->label(), route('admin.properties.show', $property)], [$payment ? __('Edit payment') : __('Record payment'), null]]" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$payment ? __('Edit payment') : __('Record payment')">
            <x-slot:description>
                <bdi>{{ $property->fullLabel() }}</bdi>@if ($property->owner) · <bdi>{{ $property->owner->name }}</bdi>@endif
            </x-slot:description>
        </x-page-header>

        {{-- The receipt voucher of this payment: its number, who collected it (only here, never on the PDF), the PDF. --}}
        @if ($payment)
            @php($payment->loadMissing('collectedBy:id,name'))
            <section class="flex flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline" data-test="receipt">
                <div class="flex items-center gap-3">
                    <x-history-icon payment />
                    <div class="min-w-0">
                        <p class="text-[15px] font-bold">{!! __('Receipt :number', ['number' => '<bdi dir="ltr" class="font-latin">'.e($payment->receiptNumber()).'</bdi>']) !!}</p>
                        <p class="mt-0.5 text-[13px] text-muted" data-test="collected-by">
                            @if ($payment->collectedBy)
                                {!! __('Collected by :name', ['name' => '<bdi>'.e($payment->collectedBy->name).'</bdi>']) !!}
                            @else
                                {{ __('Collector not recorded') }}
                            @endif
                            · <bdi>{{ $payment->created_at?->timezone(Payment::RECEIPT_TIMEZONE)->translatedFormat('j M Y, H:i') }}</bdi>
                        </p>
                    </div>
                </div>
                <div class="grid gap-2.5 lg:grid-cols-2">
                    <x-pdf-action icon="download" :urls="Locales::each(fn ($l) => Documents::receiptUrl($payment, $l))" download data-test="receipt-download">{{ __('Download PDF') }}</x-pdf-action>
                    <x-pdf-action icon="print" :urls="Locales::each(fn ($l) => Documents::receiptUrl($payment, $l, print: true))" target="_blank" rel="noopener" data-test="receipt-print">{{ __('Print') }}</x-pdf-action>
                    @php($sent = $payment->fresh(['property.owner', 'property.building']))
                    @if ($client = $sent->property->owner)
                        <x-pdf-action icon="whatsapp" :urls="Locales::each(fn ($l) => WhatsApp::receiptPdfUrl($sent, $l))" :default="$client->preferredLocale()" target="_blank" rel="noopener" data-test="receipt-pdf-whatsapp">{{ __('Send receipt PDF on WhatsApp') }}</x-pdf-action>
                    @endif
                </div>
            </section>
        @endif

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" />
                <flux:input wire:model="payment_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />
            </div>

            {{-- Only when the property owes, and only for a new payment (an edited one already counts in the balance). --}}
            @if (! $payment && $this->owedCents > 0)
                <x-button wire:click="fillFullBalance" size="sm" icon="check" class="-mt-1 self-start">
                    {{ __('Full balance') }} · <bdi dir="ltr">{{ Money::format($this->owedCents) }}</bdi>
                </x-button>
            @endif

            <flux:input wire:model="description" :label="__('For (on the receipt)')" :placeholder="__('Payment on account')" maxlength="200" data-test="payment-description" />

            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="period_from" :label="__('Period from')" type="date" dir="ltr" class="min-w-0" />
                <flux:input wire:model="period_to" :label="__('Period to')" type="date" dir="ltr" class="min-w-0" />
            </div>

            <flux:textarea wire:model="notes" :label="__('Notes')" :description="__('Only you see the notes: they are not on the receipt.')" rows="3" />

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" variant="gold" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="route('admin.properties.show', $property)">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($payment)
            <x-delete-action name="delete-payment" :label="__('Delete payment')" :heading="__('Delete this payment?')"
                             :text="__('It is removed from the property’s balance. This cannot be undone.')" />
        @endif
    </div>
</div>
