{{--
    A lease's status, as a small pill: Active (green), Starts later, Ended or Renewed (grey). When it is not
    renewed and the renewal is within 60 days (or past): "Renewal due" in red, for the admin.
--}}
@props(['lease', 'renewal' => true])

@php
    $status = $lease->status();
    $due = $renewal && $lease->renewalIsDue() && $status !== 'ended';
@endphp

<span data-test="lease-status" data-status="{{ $due ? 'renewal' : $status }}" {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-[5px] rounded-full px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap',
    'bg-owes-tint text-owes' => $due,
    'bg-ok-tint text-ok' => ! $due && $status === 'active',
    'bg-segment text-fg-2' => ! $due && $status !== 'active',
]) }}>
    <x-icon :name="$due ? 'clock' : match ($status) { 'active' => 'check', 'renewed' => 'key', 'upcoming' => 'clock', default => 'ban' }" :size="12" :stroke="2.4" />
    {{ $due ? __('Renewal due') : match ($status) {
        'active' => __('Active'),
        'upcoming' => __('Starts later'),
        'renewed' => __('Renewed'),
        default => __('Ended'),
    } }}
</span>
