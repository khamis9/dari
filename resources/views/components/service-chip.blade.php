{{-- A service's status, as a small pill with an icon (never colour alone): Planned and Cancelled grey, In progress gold, Completed green. --}}
@props(['status'])

@php($value = $status->value)

<span data-test="service-status" data-status="{{ $value }}" {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-[5px] rounded-full px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap',
    'bg-ok-tint text-ok' => $value === 'completed',
    'bg-gold-tint text-gold-text' => $value === 'in_progress',
    'bg-segment text-fg-2 dark:bg-[#262626]' => in_array($value, ['planned', 'cancelled'], true),
]) }}>
    <x-icon :name="match ($value) { 'planned' => 'clock', 'in_progress' => 'briefcase', 'cancelled' => 'ban', default => 'check' }" :size="12" :stroke="2.4" />
    {{ $status->label() }}
</span>
