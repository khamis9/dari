{{-- Zawaya's framed empty state: corner marks, dashed border, caramel-soft icon circle, one line of text. --}}
@props(['icon'])

<div {{ $attributes->class('corner-frame flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-card/60 px-6 py-10 text-center') }}>
    <span class="mb-4 flex size-14 items-center justify-center rounded-full bg-caramel-soft" aria-hidden="true">
        <flux:icon :icon="$icon" variant="outline" class="size-6 text-caramel-ink" />
    </span>
    <p class="max-w-md text-sm text-balance text-muted-foreground">{{ $slot }}</p>
</div>
