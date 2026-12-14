{{--
    The main sections (App\Support\MainNav) as a floating glass tab bar on phones, inset 12px from the
    sides and bottom (above the home indicator), the active tab an icon in a gold pill with a bold label.
    The admin's Settings are in the avatar menu only (MainNav::tabs). From lg up the same sections are in the sidebar (x-sidebar).
--}}
@php($items = \App\Support\MainNav::tabs(auth()->user()))

{{--
    The bar is persisted across wire:navigate, so the gold circle can slide from tab to tab: this carries
    what changes from page to page (resources/js/motion.js).
--}}
<template data-tab-state="{{ json_encode(array_map(fn (array $item): array => ['active' => $item['active'], 'badge' => $item['badge'] ?? 0, 'aria' => $item['aria'] ?? null], $items), JSON_UNESCAPED_UNICODE) }}"></template>

@persist('tab-bar')
    <nav aria-label="{{ __('Main') }}" data-test="tab-bar"
        {{ $attributes->class('glass-thick glass-edge fixed inset-x-3 bottom-[max(12px,env(safe-area-inset-bottom))] z-30 grid grid-cols-3 rounded-[24px] p-1.5 leading-[normal]') }}
        {{-- Four or five sections: equal columns, but a long label ("Maintenance") takes the width it needs. --}}
        @if (count($items) !== 3) style="grid-template-columns: repeat({{ count($items) }}, minmax(max-content, 1fr))" @endif>
        {{-- The sliding circle: placed by measurement, so left-0 (not start-0) in both directions. --}}
        <span data-tab-indicator aria-hidden="true" class="tab-indicator pointer-events-none absolute top-0 left-0 h-[30px] rounded-full bg-gold"></span>

        @foreach ($items as $item)
            <a href="{{ $item['href'] }}" wire:navigate @if ($item['active']) aria-current="page" @endif
                @if (! empty($item['aria'])) aria-label="{{ $item['aria'] }}" @endif
                class="group flex h-14 flex-col items-center justify-center gap-1 text-[12px] font-semibold text-muted aria-[current=page]:font-bold aria-[current=page]:text-fg">
                <span data-tab-pill class="relative flex h-[30px] items-center justify-center rounded-full transition-colors duration-200 ease-out group-aria-[current=page]:w-[52px] group-aria-[current=page]:text-[#111111]">
                    <x-icon :name="$item['icon']" />
                    @isset($item['badge'])
                        <span data-tab-badge @if ($item['badge'] > 0) data-test="unread-count" @else hidden @endif aria-hidden="true"
                              class="absolute -end-1 -top-1.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-gold px-1 font-latin text-[11px] leading-none font-bold text-[#111111] ring-2 ring-surface tabular group-aria-[current=page]:bg-[#111111] group-aria-[current=page]:text-gold group-aria-[current=page]:ring-0">{{ $item['badge'] > 9 ? '9+' : $item['badge'] }}</span>
                    @endisset
                </span>
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>
@endpersist
