<?php

use App\Models\Property;
use App\Models\Payment;
use App\Support\Money;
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

    public function mount(?Property $property = null, ?Payment $payment = null): void
    {
        $payment?->exists ? $this->authorize('update', $payment) : $this->authorize('recordPayment', $property);

        if ($payment?->exists) {
            $this->payment = $payment;
            $this->property = $payment->property;
            $this->amount = Money::toInput($payment->amount_cents);
            $this->payment_date = $payment->payment_date->toDateString();
            $this->notes = (string) $payment->notes;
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
        ], [], [
            'amount' => __('Amount (USD)'),
            'payment_date' => __('Date'),
            'notes' => __('Notes'),
        ]);

        $payment = DB::transaction(function () use ($cents): Payment {
            $payment = $this->payment ?? new Payment(['property_id' => $this->property->id, 'method' => 'cash']);
            $payment->fill([
                'amount_cents' => $cents,
                'payment_date' => $this->payment_date,
                'notes' => trim($this->notes) === '' ? null : trim($this->notes),
            ])->save();

            return $payment;
        });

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

            <flux:textarea wire:model="notes" :label="__('Notes')" rows="3" />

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
