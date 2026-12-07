{{-- An apartment's number in a tile: yellow-tint in lists, black with yellow text on the apartment page. --}}
@props(['number', 'variant' => 'tint'])

<div {{ $attributes->class([
    'flex shrink-0 items-center justify-center font-latin font-extrabold',
    'h-[46px] min-w-[46px] max-w-24 rounded-[13px] bg-yellow-tint px-1 text-[15px] text-[#111111] dark:text-yellow' => $variant === 'tint',
    'h-[60px] min-w-[60px] max-w-28 rounded-[18px] bg-ink px-1.5 text-[20px] text-yellow dark:outline dark:outline-1 dark:outline-ink-edge' => $variant === 'ink',
]) }}>
    <span class="sr-only">{{ __('Apartment') }}</span>
    <bdi class="truncate">{{ $number }}</bdi>
</div>
