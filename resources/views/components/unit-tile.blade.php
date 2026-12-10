{{-- An apartment's number in a tile: gold-tint in lists, black with gold text on the apartment page, "sm" in desktop tables. --}}
@props(['number', 'variant' => 'tint'])

<div {{ $attributes->class([
    'flex shrink-0 items-center justify-center font-latin font-extrabold',
    'h-[46px] min-w-[46px] max-w-24 rounded-[13px] bg-gold-tint px-1 text-[15px] text-[#111111] dark:text-gold' => $variant === 'tint',
    'h-[60px] min-w-[60px] max-w-28 rounded-[18px] bg-ink px-1.5 text-[20px] text-gold dark:outline dark:outline-1 dark:outline-ink-edge' => $variant === 'ink',
    'w-fit h-8 min-w-[38px] max-w-24 rounded-[9px] bg-gold-tint px-1.5 text-[13px] text-gold-text' => $variant === 'sm',
]) }}>
    <span class="sr-only">{{ __('Apartment') }}</span>
    <bdi class="truncate">{{ $number }}</bdi>
</div>
