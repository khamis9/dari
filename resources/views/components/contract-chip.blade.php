{{--
    A client's contract, as a small pill: "Yearly" (red "Renewal due" when it renews within 30 days or
    is overdue), "One-time", or "No contract" for clients from before contracts existed.
--}}
@props(['contract' => null])

@php
    $due = $contract?->isDue() === true;
    $label = match (true) {
        $contract === null => __('No contract'),
        $due => __('Renewal due'),
        default => $contract->type->label($contract->isYearly() ? __('Yearly') : null),
    };
@endphp

<span {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-1 rounded-full px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap',
    'bg-owes-tint text-owes' => $due,
    'bg-segment text-fg-2' => ! $due && $contract !== null,
    'bg-segment text-muted' => $contract === null,
]) }} data-test="contract-chip">
    @if ($due)<x-icon name="clock" :size="12" :stroke="2.4" />@endif
    {{ $label }}
</span>
