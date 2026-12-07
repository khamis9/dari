{{-- Leading tile of a history row: a receipt for a charge, banknotes for a payment. --}}
@props(['payment' => false])

<span @class([
    'flex size-9 shrink-0 items-center justify-center rounded-lg',
    'bg-success-soft text-success' => $payment,
    'bg-neutral-soft text-neutral-ink' => ! $payment,
]) aria-hidden="true">
    <flux:icon :icon="$payment ? 'banknotes' : 'receipt-percent'" variant="micro" class="size-4" />
</span>
