{{-- Where a petty cash spending is: awaiting approval (gold), approved (green), rejected (red), each with an icon. --}}
@props(['status'])

@php($value = $status->value)

<span data-test="petty-cash-status" data-status="{{ $value }}" {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-[5px] rounded-full px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap',
    'bg-gold-tint text-gold-text' => $value === 'pending',
    'bg-ok-tint text-ok' => $value === 'approved',
    'bg-owes-tint text-owes' => $value === 'rejected',
]) }}>
    <x-icon :name="match ($value) { 'pending' => 'clock', 'approved' => 'check', default => 'close' }" :size="12" :stroke="2.4" />
    {{ $status->label() }}
</span>
