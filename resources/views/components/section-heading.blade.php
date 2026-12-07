{{-- A section title with a caramel-soft icon tile; the slot holds the section's action. --}}
@props(['icon', 'title', 'subtitle' => null, 'level' => 2])

<div {{ $attributes->class('flex flex-wrap items-center justify-between gap-x-3 gap-y-2') }}>
    <div class="flex min-w-0 items-center gap-3">
        <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-caramel-soft text-caramel-ink" aria-hidden="true">
            <flux:icon :icon="$icon" variant="mini" class="size-4" />
        </span>
        <div class="min-w-0">
            @php($tag = 'h'.$level)
            <{{ $tag }} class="text-base leading-snug font-semibold text-foreground [overflow-wrap:normal]">{{ $title }}</{{ $tag }}>
            @if ($subtitle)
                <p class="text-sm text-muted-foreground">{{ $subtitle }}</p>
            @endif
        </div>
    </div>
    @if ($slot->isNotEmpty())
        <div class="ms-auto shrink-0">{{ $slot }}</div>
    @endif
</div>
