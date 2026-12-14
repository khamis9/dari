{{--
    A maintenance request's status, as a small pill with an icon (never colour alone): Submitted and In progress
    (gold), Received, Assigned and Closed (grey), Completed (green).
--}}
@props(['status'])

@php($value = $status->value)

<span data-test="maintenance-status" data-status="{{ $value }}" {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-[5px] rounded-full px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap',
    'bg-ok-tint text-ok' => $value === 'completed',
    'bg-gold-tint text-gold-text' => in_array($value, ['submitted', 'in_progress'], true),
    'bg-segment text-fg-2 dark:bg-[#262626]' => in_array($value, ['received', 'assigned', 'closed'], true),
]) }}>
    <x-icon :name="match ($value) { 'submitted' => 'clock', 'assigned' => 'users', 'in_progress' => 'wrench', default => 'check' }" :size="12" :stroke="2.4" />
    {{ $status->label() }}
</span>
