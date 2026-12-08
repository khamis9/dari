{{--
    The admin's three sections. "bar": a floating glass tab bar on phones, inset 12px from the
    sides and bottom (above the home indicator), the active tab an icon in a yellow pill with a bold label. "inline": the same links in the header on desktop.
--}}
@props(['variant' => 'bar'])

@php
    $items = [
        [
            'label' => __('Buildings'),
            'icon' => 'buildings',
            'href' => route('admin.home'),
            'active' => request()->routeIs('admin.home', 'admin.buildings.*', 'admin.apartments.*', 'admin.expenses.*', 'admin.payments.*', 'admin.announcements.*'),
        ],
        [
            'label' => __('Owners'),
            'icon' => 'users',
            'href' => route('admin.owners.index'),
            'active' => request()->routeIs('admin.owners.*'),
        ],
        [
            'label' => __('Settings'),
            'icon' => 'settings',
            'href' => route('profile.edit'),
            'active' => request()->routeIs('profile.edit', 'security.edit', 'appearance.edit'),
        ],
    ];
@endphp

@if ($variant === 'bar')
    <nav aria-label="{{ __('Main') }}" data-test="tab-bar"
        {{ $attributes->class('glass-thick glass-edge fixed inset-x-3 bottom-[max(12px,env(safe-area-inset-bottom))] z-30 grid grid-cols-3 rounded-[24px] p-1.5 leading-[normal]') }}>
        @foreach ($items as $item)
            <a href="{{ $item['href'] }}" wire:navigate @if ($item['active']) aria-current="page" @endif
                @class([
                    'flex h-14 flex-col items-center justify-center gap-1 text-[12px]',
                    'font-bold text-fg' => $item['active'],
                    'font-semibold text-muted' => ! $item['active'],
                ])>
                <span @class([
                    'flex h-[30px] items-center justify-center',
                    'w-[52px] rounded-full bg-yellow text-[#111111]' => $item['active'],
                ])>
                    <x-icon :name="$item['icon']" />
                </span>
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>
@else
    <nav aria-label="{{ __('Main') }}" {{ $attributes->class('flex items-center gap-1') }}>
        @foreach ($items as $item)
            <a href="{{ $item['href'] }}" wire:navigate @if ($item['active']) aria-current="page" @endif
                @class([
                    'flex h-11 items-center gap-2 rounded-full px-4 text-sm transition-colors',
                    'bg-yellow font-bold text-[#111111]' => $item['active'],
                    'font-semibold text-muted hover:bg-fg/5 hover:text-fg' => ! $item['active'],
                ])>
                <x-icon :name="$item['icon']" :size="18" />
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>
@endif
