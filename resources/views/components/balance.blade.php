{{--
    An apartment balance with its status: owes (danger ink), settled (success ink)
    or credit (success ink, "Credit"). Colour is never the only cue: each state has its own icon.
    Large sizes use the heading face, like Zawaya's key figures.
--}}
@props(['cents', 'size' => 'sm'])

@php
    $state = $cents > 0 ? 'owes' : ($cents < 0 ? 'credit' : 'settled');
    $icon = $state === 'owes' ? 'clock' : 'check-circle';
@endphp

<div {{ $attributes->class([
    'text-danger' => $state === 'owes',
    'text-success' => $state !== 'owes',
]) }} data-balance="{{ $state }}">
    <div @class([
        'flex items-center gap-1 font-medium',
        'text-xs' => $size === 'sm',
        'text-sm' => $size !== 'sm',
        'justify-end' => $size === 'sm',
    ])>
        <flux:icon :icon="$icon" variant="micro" class="shrink-0" />
        <span>{{ $state === 'credit' ? __('Credit') : __('Balance') }}</span>
    </div>
    <div @class([
        'tabular',
        'text-base font-semibold' => $size === 'sm',
        'font-heading text-2xl leading-tight font-semibold' => $size === 'md',
        'font-heading text-[2rem] leading-tight font-semibold' => $size === 'lg',
        'font-heading text-[2.5rem] leading-tight font-semibold' => $size === 'xl',
    ])>
        <bdi dir="ltr">{{ \App\Support\Money::format(abs($cents)) }}</bdi>
    </div>
</div>
