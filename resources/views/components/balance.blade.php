{{--
    An apartment balance with its status: owes (warm red), settled (green) or credit (green, "Credit").
    Colour is never the only cue: each state also has its own icon.
--}}
@props(['cents', 'size' => 'sm'])

@php
    $state = $cents > 0 ? 'owes' : ($cents < 0 ? 'credit' : 'settled');
    $icon = $state === 'owes' ? 'clock' : 'check-circle';
@endphp

<div {{ $attributes->class([
    'text-owes' => $state === 'owes',
    'text-paid' => $state !== 'owes',
]) }} data-balance="{{ $state }}">
    <div @class([
        'flex items-center gap-1 text-sm font-medium',
        'justify-end' => $size === 'sm',
    ])>
        <flux:icon :icon="$icon" variant="micro" class="shrink-0" />
        <span>{{ $state === 'credit' ? __('Credit') : __('Balance') }}</span>
    </div>
    <div @class([
        'font-semibold tabular-nums',
        'text-base' => $size === 'sm',
        'text-3xl leading-tight tracking-tight' => $size === 'lg',
        'text-4xl leading-tight tracking-tight' => $size === 'xl',
    ])>
        <bdi dir="ltr">{{ \App\Support\Money::format(abs($cents)) }}</bdi>
    </div>
</div>
