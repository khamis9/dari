{{-- A section title with a small icon tile; the slot holds the section's action button. --}}
@props(['icon', 'title', 'subtitle' => null, 'level' => 2])

<div {{ $attributes->class('flex flex-wrap items-center justify-between gap-x-3 gap-y-2') }}>
    <div class="flex min-w-0 items-center gap-3">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-brand-700 dark:bg-brand-900 dark:text-brand-200" aria-hidden="true">
            <flux:icon :icon="$icon" variant="mini" class="size-5" />
        </span>
        <div class="min-w-0">
            <flux:heading size="lg" :level="$level" class="font-semibold [overflow-wrap:normal]">{{ $title }}</flux:heading>
            @if ($subtitle)
                <flux:text size="sm">{{ $subtitle }}</flux:text>
            @endif
        </div>
    </div>
    @if ($slot->isNotEmpty())
        <div class="ms-auto shrink-0">{{ $slot }}</div>
    @endif
</div>
