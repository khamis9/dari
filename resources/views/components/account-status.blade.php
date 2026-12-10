{{--
    Account status pill: Invited (has not created a password yet), Active, or Deactivated. Icon + text, never colour alone.
--}}
@props(['user'])

@php($status = $user->accountStatus())

<span data-test="account-status" {{ $attributes->class([
    'inline-flex shrink-0 items-center gap-[5px] rounded-full px-[9px] py-1 text-[12px] font-semibold whitespace-nowrap',
    'bg-gold-tint text-gold-text' => $status === 'invited',
    'bg-ok-tint text-ok' => $status === 'active',
    'bg-segment text-muted' => $status === 'deactivated',
]) }}>
    <x-icon :name="match ($status) { 'invited' => 'clock', 'active' => 'check', default => 'ban' }" :size="12" :stroke="2.4" />
    {{ match ($status) { 'invited' => __('Invited'), 'active' => __('Active'), default => __('Deactivated') } }}
</span>
