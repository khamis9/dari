{{-- One area of the Dashboard: a solid card with its icon and title, and a link to that area's own screen. --}}
@props(['id', 'title', 'icon', 'href' => null, 'link' => null])

<section aria-labelledby="{{ $id }}" data-test="{{ $id }}"
    {{ $attributes->class('flex min-w-0 flex-col gap-3.5 rounded-[20px] bg-surface p-4 shadow-hairline lg:px-[22px] lg:py-5') }}>
    <div class="flex items-center justify-between gap-3">
        <h2 id="{{ $id }}" class="flex min-w-0 items-center gap-2.5 text-[17px] font-bold rtl:leading-[1.3]">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-[11px] bg-gold-tint text-gold-text" aria-hidden="true"><x-icon :name="$icon" :size="18" /></span>
            {{ $title }}
        </h2>
        @if ($href)
            <a href="{{ $href }}" wire:navigate class="-me-1.5 inline-flex min-h-11 shrink-0 items-center gap-1 rounded-lg px-1.5 text-[13.5px] font-semibold text-fg hover:underline">
                {{ $link }}<x-icon name="forward" :size="15" class="text-muted" />
            </a>
        @endif
    </div>
    {{ $slot }}
</section>
