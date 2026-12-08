{{-- Owner header: a bell to the notifications page, with the unread count on a yellow badge (ink text). --}}
@php($unread = auth()->user()->unreadNotifications()->count())

<a href="{{ route('owner.notifications.index') }}" wire:navigate data-test="notification-bell"
   aria-label="{{ $unread > 0 ? trans_choice(':count unread notification|:count unread notifications', $unread) : __('Notifications') }}"
   {{ $attributes->class('relative flex size-11 items-center justify-center rounded-xl text-fg-2 transition-colors hover:bg-fg/5') }}>
    <x-icon name="bell" :stroke="1.8" />
    @if ($unread > 0)
        <span data-test="unread-count" aria-hidden="true"
              class="absolute end-1 top-1 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-yellow px-1 font-latin text-[11px] leading-none font-bold text-[#111111] tabular">{{ $unread > 9 ? '9+' : $unread }}</span>
    @endif
</a>
