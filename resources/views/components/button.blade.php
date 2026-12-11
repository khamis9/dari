{{--
    Buttons are only gold or black (docs/design/DESIGN.md):
    - gold: the main money actions (Add expense, Record cash payment); ink text and icon.
    - black: everything else; white text, gold icon.
    - link: ink text without a background, for Edit, Cancel and back.
    Renders a link when it has an href (wire:navigate unless it opens a new tab or downloads a file), else a button.
--}}
@props([
    'variant' => 'black',
    'size' => 'md',
    'href' => null,
    'icon' => null,
    'iconClass' => null,
    'iconStroke' => 2,
    'type' => 'button',
])

@php
    $classes = [
        'inline-flex shrink-0 items-center justify-center whitespace-nowrap select-none transition-[background-color,filter,transform] duration-150 ease-out active:translate-y-px disabled:pointer-events-none disabled:opacity-60 data-loading:pointer-events-none data-loading:opacity-60',
        match ($size) {
            'lg' => 'h-[52px] gap-2 rounded-[14px] px-5 text-base font-bold',
            'sm' => 'h-11 gap-1.5 rounded-xl px-4 text-sm font-semibold',
            default => 'h-12 gap-2 rounded-[14px] px-5 text-[15px] font-bold',
        },
        match ($variant) {
            'gold' => 'bg-gold text-[#111111] hover:brightness-[0.96]',
            'link' => 'px-3.5 text-fg hover:bg-fg/5',
            default => 'bg-btn text-btn-fg hover:bg-btn-hover',
        },
    ];

    $iconSize = match ($size) {
        'lg' => 19,
        'sm' => 16,
        default => 18,
    };

    $iconClass ??= match ($variant) {
        'gold' => 'text-[#111111]',
        'link' => null,
        default => 'text-gold',
    };

    // A new tab or a file download is a plain link.
    $navigate = $href !== null && ! $attributes->has('target') && ! $attributes->has('download');
@endphp

@if ($href !== null)
    <a href="{{ $href }}" @if ($navigate) wire:navigate @endif {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" :size="$iconSize" :stroke="$iconStroke" :class="$iconClass" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" :size="$iconSize" :stroke="$iconStroke" :class="$iconClass" />@endif
        {{ $slot }}
    </button>
@endif
