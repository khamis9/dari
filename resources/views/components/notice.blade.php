{{-- A notice above a form (e.g. "This apartment cannot be deleted."): yellow tint with an alert icon. --}}
@props(['heading'])

<div {{ $attributes->class('flex gap-3 rounded-[20px] bg-yellow-tint p-4 leading-[normal]') }} role="alert">
    <x-icon name="alert" :size="20" class="mt-px text-yellow-text" />
    <div class="min-w-0">
        <p class="text-[15px] font-bold text-fg">{{ $heading }}</p>
        @if ($slot->isNotEmpty())
            <p class="mt-1 text-[14px] leading-relaxed text-fg-2">{{ $slot }}</p>
        @endif
    </div>
</div>
