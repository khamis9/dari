{{-- Leading tile of a history row: a receipt on yellow-tint for a charge, a down arrow on green tint for a payment. --}}
@props(['payment' => false])

<span @class([
    'flex size-10 shrink-0 items-center justify-center rounded-xl',
    'bg-ok-tint text-ok' => $payment,
    'bg-yellow-tint text-yellow-text' => ! $payment,
]) aria-hidden="true">
    @if ($payment)
        <x-icon name="arrow-down" :size="18" :stroke="2.2" />
    @else
        <x-icon name="receipt" :size="18" />
    @endif
</span>
