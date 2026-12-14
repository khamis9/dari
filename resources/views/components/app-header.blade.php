{{--
    Phone header (below lg): logo and app name on the start side; theme, language and avatar on the end side.
    The admin's bell is here; clients' notifications are in the bottom tab bar; from lg up the sidebar (x-sidebar) replaces this header.
    Sticky glass: the page scrolls under it (DESIGN.md "Glass").
--}}
@php($user = auth()->user())

<header {{ $attributes->class('glass sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-[var(--glass-edge)] px-5 pt-[max(14px,env(safe-area-inset-top))] pb-3.5 leading-[normal] lg:px-8') }}>
    <a href="{{ $user->homePath() }}" wire:navigate class="flex min-w-0 items-center gap-2.5 rounded-xl">
        <x-app-logo class="h-[31px] w-11" />
        <span class="truncate text-base font-bold ltr:tracking-[-0.2px]">{{ __(config('app.name')) }}</span>
    </a>

    <div class="flex shrink-0 items-center gap-1.5">
        @if ($user->isAdmin())
            <x-notification-bell class="size-11 rounded-xl hover:bg-fg/5" />
        @endif
        <x-theme-toggle />
        <x-language-switch />
        <x-user-menu />
    </div>
</header>
