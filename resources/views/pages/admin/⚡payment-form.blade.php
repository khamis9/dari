<?php

use App\Models\Apartment;
use App\Models\Payment;
use App\Support\Money;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Payment')] class extends Component {
    public Apartment $apartment;
    public ?Payment $payment = null;

    public string $amount = '';
    public string $payment_date = '';
    public string $notes = '';

    public function mount(?Apartment $apartment = null, ?Payment $payment = null): void
    {
        if ($payment?->exists) {
            $this->payment = $payment;
            $this->apartment = $payment->apartment;
            $this->amount = Money::toInput($payment->amount_cents);
            $this->payment_date = $payment->payment_date->toDateString();
            $this->notes = (string) $payment->notes;
        } else {
            $this->apartment = $apartment;
            // The manager works in Beirut: "today" is his day, not UTC's.
            $this->payment_date = now('Asia/Beirut')->toDateString();
        }
    }

    public function save(): void
    {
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
        ], [], [
            'amount' => __('Amount (USD)'),
            'payment_date' => __('Date'),
            'notes' => __('Notes'),
        ]);

        $payment = $this->payment ?? new Payment(['apartment_id' => $this->apartment->id, 'method' => 'cash']);
        $payment->fill([
            'amount_cents' => $cents,
            'payment_date' => $this->payment_date,
            'notes' => trim($this->notes) === '' ? null : trim($this->notes),
        ])->save();

        // The apartment page shows the "Send receipt on WhatsApp" button for this payment.
        session()->flash('receipt_payment_id', $payment->id);

        $this->redirectRoute('admin.apartments.show', $this->apartment, navigate: true);
    }

    public function delete(): void
    {
        Flux::modal('delete-payment')->close();

        $this->payment->delete();

        $this->redirectRoute('admin.apartments.show', $this->apartment, navigate: true);
    }
}; ?>

<div class="leading-[normal]">
    <x-top-bar :back="route('admin.apartments.show', $apartment)"
               :label="__('Apartment').' '.$apartment->number" />

    <div class="flex flex-col gap-5 pt-1">
        <x-page-header :title="$payment ? __('Edit payment') : __('Record payment')">
            <x-slot:description>
                <bdi>{{ $apartment->building->name }}</bdi> · {{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi>@if ($apartment->owner) · <bdi>{{ $apartment->owner->name }}</bdi>@endif
            </x-slot:description>
        </x-page-header>

        <form wire:submit="save" class="flex flex-col gap-5 rounded-[22px] bg-surface p-5 shadow-hairline">
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" />
                <flux:input wire:model="payment_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />
            </div>

            <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" dir="auto" />

            <div class="flex items-center gap-2 pt-1">
                <x-button type="submit" variant="yellow" class="flex-1">{{ __('Save') }}</x-button>
                <x-button variant="link" :href="route('admin.apartments.show', $apartment)">{{ __('Cancel') }}</x-button>
            </div>
        </form>

        @if ($payment)
            <x-delete-action name="delete-payment" :label="__('Delete payment')" :heading="__('Delete this payment?')"
                             :text="__('It is removed from the apartment’s balance. This cannot be undone.')" />
        @endif
    </div>
</div>
