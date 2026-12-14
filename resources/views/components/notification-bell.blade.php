{{--
    The admin's bell, with the unread count: in the phone header and at the top end of desktop pages.
    (Clients, tenants and concierges have Notifications in their tab bar and sidebar instead.)
--}}
@php($unread = auth()->user()->unreadCount())

<a href="{{ route('admin.notifications.index') }}" wire:navigate data-test="notification-bell"
    aria-label="{{ $unread > 0 ? trans_choice(':count unread notification|:count unread notifications', $unread) : __('Notifications') }}"
    {{ $attributes->class('relative flex shrink-0 items-center justify-center text-fg-2 transition-colors hover:text-fg') }}>
    <x-icon name="bell" :size="20" />
    @if ($unread > 0)
        <span x-data x-on:notifications-read.window="$el.remove()" data-test="bell-count" aria-hidden="true"
              class="absolute -end-0.5 -top-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-gold px-1 font-latin text-[11px] leading-none font-bold text-[#111111] ring-2 ring-surface tabular">{{ $unread > 9 ? '9+' : $unread }}</span>
    @endif
</a>
