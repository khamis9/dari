{{--
    A rent installment's status, as a small pill with an icon (never colour alone): Paid (green), Overdue (red),
    Due soon and Partly paid (gold), Upcoming (grey).
--}}
@props(['status'])

<span data-test="rent-status" data-status="{{ $status }}" {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-[5px] rounded-full px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap',
    'bg-ok-tint text-ok' => $status === 'paid',
    'bg-owes-tint text-owes' => $status === 'overdue',
    'bg-gold-tint text-gold-text' => in_array($status, ['due_soon', 'partial'], true),
    'bg-segment text-fg-2' => $status === 'upcoming',
]) }}>
    <x-icon :name="match ($status) { 'paid' => 'check', 'upcoming' => 'clock', 'partial' => 'cash', default => 'alert' }" :size="12" :stroke="2.4" />
    {{ match ($status) {
        'paid' => __('Paid'),
        'overdue' => __('Overdue'),
        'due_soon' => __('Due soon'),
        'partial' => __('Partly paid'),
        default => __('Upcoming'),
    } }}
</span>
