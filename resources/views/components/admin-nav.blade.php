{{--
    The admin's three sections. "bar": a floating glass tab bar on phones, inset 12px from the
    sides and bottom (above the home indicator), the active tab an icon in a gold pill with a bold label. "inline": the same links in the header on desktop.
--}}
@props(['variant' => 'bar'])

@php
    $settings = [
        'label' => __('Settings'),
        'icon' => 'settings',
        'href' => route('profile.edit'),
        'active' => request()->routeIs('profile.edit', 'security.edit', 'appearance.edit', 'admin.admins.*'),
    ];

    if (auth()->user()->isOwner()) {
        // Owners: Home, Notifications (bell with the unread badge), Settings.
        $unread = auth()->user()->unreadNotifications()->count();
        $items = [
            [
                'label' => __('Home'),
                'icon' => 'home',
                'href' => route('owner.home'),
                'active' => request()->routeIs('owner.home', 'owner.apartments.*', 'owner.expenses.*', 'owner.announcements.*'),
            ],
            [
                'label' => __('Notifications'),
                'icon' => 'bell',
                'href' => route('owner.notifications.index'),
                'active' => request()->routeIs('owner.notifications.*'),
                'badge' => $unread,
                'aria' => $unread > 0 ? trans_choice(':count unread notification|:count unread notifications', $unread) : null,
            ],
            $settings,
        ];
    } else {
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
            $settings,
        ];
    }
@endphp

@if ($variant === 'bar')
    <nav aria-label="{{ __('Main') }}" data-test="tab-bar"
        {{ $attributes->class('glass-thick glass-edge fixed inset-x-3 bottom-[max(12px,env(safe-area-inset-bottom))] z-30 grid grid-cols-3 rounded-[24px] p-1.5 leading-[normal]') }}>
        @foreach ($items as $item)
            <a href="{{ $item['href'] }}" wire:navigate @if ($item['active']) aria-current="page" @endif
                @if (! empty($item['aria'])) aria-label="{{ $item['aria'] }}" @endif
                @class([
                    'flex h-14 flex-col items-center justify-center gap-1 text-[12px]',
                    'font-bold text-fg' => $item['active'],
                    'font-semibold text-muted' => ! $item['active'],
                ])>
                <span @class([
                    'relative flex h-[30px] items-center justify-center',
                    'w-[52px] rounded-full bg-gold text-[#111111]' => $item['active'],
                ])>
                    <x-icon :name="$item['icon']" />
                    @if (($item['badge'] ?? 0) > 0)
                        <span data-test="unread-count" aria-hidden="true"
                              @class([
                                  'absolute -end-1 -top-1.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full px-1 font-latin text-[11px] leading-none font-bold tabular',
                                  'bg-[#111111] text-gold' => $item['active'],
                                  'bg-gold text-[#111111] ring-2 ring-surface' => ! $item['active'],
                              ])>{{ $item['badge'] > 9 ? '9+' : $item['badge'] }}</span>
                    @endif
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
                    'bg-gold font-bold text-[#111111]' => $item['active'],
                    'font-semibold text-muted hover:bg-fg/5 hover:text-fg' => ! $item['active'],
                ])>
                <x-icon :name="$item['icon']" :size="18" />
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>
@endif
