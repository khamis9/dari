{{-- Leading icon of a history row: a receipt for a charge, banknotes for a payment. --}}
@props(['payment' => false])

<span @class([
    'flex size-9 shrink-0 items-center justify-center rounded-full',
    'bg-paid-soft text-paid' => $payment,
    'bg-zinc-100 text-zinc-500 dark:bg-white/10 dark:text-zinc-300' => ! $payment,
]) aria-hidden="true">
    <flux:icon :icon="$payment ? 'banknotes' : 'receipt-percent'" variant="mini" class="size-[1.125rem]" />
</span>
