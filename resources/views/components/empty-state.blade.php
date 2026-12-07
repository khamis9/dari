{{-- A friendly empty state: one icon, one line of text. --}}
@props(['icon'])

<div {{ $attributes->class('flex flex-col items-center gap-3 rounded-2xl border border-dashed border-zinc-300 px-6 py-7 text-center dark:border-zinc-600') }}>
    <span class="flex size-12 items-center justify-center rounded-full bg-brand-50 text-brand-500 dark:bg-brand-900 dark:text-brand-300" aria-hidden="true">
        <flux:icon :icon="$icon" class="size-6" />
    </span>
    <flux:text class="max-w-72 text-balance">{{ $slot }}</flux:text>
</div>
