{{-- An empty list: a quiet card (list-card radius and shadow) with a line icon in a tile and one line of text. $icon: an x-icon name. --}}
@props(['icon'])

<div {{ $attributes->class('flex flex-col items-center justify-center gap-3 rounded-[20px] bg-surface px-6 py-9 text-center leading-[normal] shadow-hairline') }}>
    <span class="flex size-11 items-center justify-center rounded-[13px] bg-segment text-muted" aria-hidden="true">
        <x-icon :name="$icon" />
    </span>
    <p class="max-w-sm text-[14px] leading-relaxed text-balance text-muted">{{ $slot }}</p>
</div>
