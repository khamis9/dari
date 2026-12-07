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

<section class="mx-auto w-full max-w-xl space-y-6">
    <div class="space-y-1">
        <flux:heading size="xl" level="1" class="text-2xl! font-semibold">
            {{ $payment ? __('Edit payment') : __('Record payment') }}
        </flux:heading>
        <flux:text class="flex flex-wrap gap-x-1.5 wrap-anywhere">
            <bdi>{{ $apartment->building->name }}</bdi>
            <span aria-hidden="true">·</span>
            <span>{{ __('Apartment') }} <bdi>{{ $apartment->number }}</bdi></span>
        </flux:text>
    </div>

    <form wire:submit="save" class="surface-card space-y-5 p-4">
        <div class="grid grid-cols-2 gap-3">
            <flux:input wire:model="amount" :label="__('Amount (USD)')" inputmode="decimal" required dir="ltr" placeholder="0.00" />
            <flux:input wire:model="payment_date" :label="__('Date')" type="date" required dir="ltr" class="min-w-0" />
        </div>

        <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" dir="auto" />

        <div class="flex gap-3 pt-1">
            <flux:button type="submit" variant="primary" class="flex-1">{{ __('Save') }}</flux:button>
            <flux:button :href="route('admin.apartments.show', $apartment)" wire:navigate>{{ __('Cancel') }}</flux:button>
        </div>
    </form>

    @if ($payment)
        <div class="pt-2">
            <flux:modal.trigger name="delete-payment">
                <flux:button variant="ghost" icon="trash" class="w-full text-red-700! hover:bg-red-50! dark:text-red-400! dark:hover:bg-red-400/10!">{{ __('Delete payment') }}</flux:button>
            </flux:modal.trigger>
        </div>

        <flux:modal name="delete-payment" class="w-full max-w-sm">
            <div class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg">{{ __('Delete this payment?') }}</flux:heading>
                    <flux:text>{{ __('It is removed from the apartment’s balance. This cannot be undone.') }}</flux:text>
                </div>
                <div class="flex gap-3">
                    <flux:modal.close>
                        <flux:button>{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="danger" wire:click="delete" class="flex-1">{{ __('Delete') }}</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</section>
