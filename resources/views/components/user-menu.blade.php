{{--
    The user's menu (Settings, Log out). "header": the avatar (first letter of the name) in the phone header.
    "sidebar": avatar, name and role at the bottom of the desktop sidebar (avatar only when it is collapsed).
--}}
@props(['variant' => 'header'])
@php($user = auth()->user())

<flux:dropdown :position="$variant === 'sidebar' ? 'top' : 'bottom'" :align="$variant === 'sidebar' ? 'start' : 'end'" {{ $attributes }}>
    @if ($variant === 'sidebar')
    <button type="button" aria-label="{{ $user->name }}" data-test="sidebar-user-button"
        class="flex h-12 w-full min-w-0 items-center gap-2.5 rounded-xl px-1.5 text-start transition-colors hover:bg-fg/5 collapsed:justify-center collapsed:px-0">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-ink text-sm font-bold text-gold ring-1 ring-ink-edge rtl:text-[15px]" aria-hidden="true">{{ $user->initial() }}</span>
        <span class="min-w-0 flex-1 collapsed:hidden">
            <span class="block truncate text-[14px] font-bold"><bdi>{{ $user->name }}</bdi></span>
            <span class="block truncate text-[12px] text-muted">{{ match (true) { $user->isAdmin() => __('Admin'), $user->isConcierge() => __('Building keeper'), $user->isUnionResponsible() => __('Building responsible, owners\' union'), $user->isTenant() => __('Tenant'), default => __('Client') } }}</span>
        </span>
    </button>
    @else
    <button type="button" aria-label="{{ $user->name }}" data-test="user-menu-button"
        class="relative flex size-9 items-center justify-center rounded-full bg-border text-sm font-bold text-fg rtl:text-[15px] after:absolute after:-inset-1 after:content-['']">
        {{ $user->initial() }}
    </button>
    @endif

    {{-- data-motion: which way it opens (app.css "Motion"). --}}
    <flux:menu class="min-w-60" data-motion="{{ $variant === 'sidebar' ? 'up' : 'down' }}">
        <div class="flex items-center gap-3 px-2 py-2">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-border text-sm font-bold text-fg" aria-hidden="true">{{ $user->initial() }}</span>
            <div class="min-w-0 leading-tight">
                <div class="truncate text-sm font-semibold text-fg"><bdi>{{ $user->name }}</bdi></div>
                <div class="truncate text-[13px] text-muted"><bdi dir="ltr">{{ $user->phone ? \App\Models\User::editablePhone($user->phone) : $user->username }}</bdi></div>
            </div>
        </div>

        <flux:menu.separator />

        {{-- The design's line icons, not Flux's solid ones. --}}
        {{-- Admins on phones: the Dashboard is not in the tab bar (desktop: in the sidebar). --}}
        @if ($variant === 'header' && $user->isAdmin())
            <flux:menu.item :href="route('admin.dashboard')" wire:navigate data-test="menu-dashboard">
                <x-slot:icon><x-icon name="chart" :size="18" class="me-2.5 text-muted" /></x-slot:icon>
                {{ __('Dashboard') }}
            </flux:menu.item>
        @endif
        <flux:menu.item :href="route('profile.edit')" wire:navigate>
            <x-slot:icon><x-icon name="settings" :size="18" class="me-2.5 text-muted" /></x-slot:icon>
            {{ __('Settings') }}
        </flux:menu.item>

        {{-- Logging out also turns off this device's phone notifications (resources/js/push.js). --}}
        <form method="POST" action="{{ route('logout') }}" class="w-full" data-logout-form
              @if (\App\Notifications\AppNotification::pushIsConfigured()) data-push-unsubscribe="{{ route($user->isAdmin() ? 'admin.push-subscriptions.destroy' : 'client.push-subscriptions.destroy') }}" @endif>
            @csrf
            <flux:menu.item as="button" type="submit" class="w-full cursor-pointer" data-test="logout-button">
                <x-slot:icon><x-icon name="logout" :size="18" class="me-2.5 text-muted" /></x-slot:icon>
                {{ __('Log out') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
