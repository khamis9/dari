{{-- An empty list: a quiet card with an icon and one line of text. --}}
@props(['icon'])

<div {{ $attributes->class('flex flex-col items-center justify-center gap-3 rounded-[20px] bg-surface px-6 py-9 text-center shadow-hairline') }}>
    <span class="flex size-11 items-center justify-center rounded-full bg-segment text-muted" aria-hidden="true">
        <flux:icon :icon="$icon" variant="outline" class="size-5" />
    </span>
    <p class="max-w-sm text-[14px] leading-relaxed text-balance text-muted">{{ $slot }}</p>
</div>
