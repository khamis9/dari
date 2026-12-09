{{--
    App header: logo and app name on the start side; theme, language, (owners) notifications and avatar on the end side.
    Sticky glass: the page scrolls under it (DESIGN.md "Glass").
--}}
@php($user = auth()->user())

<header {{ $attributes->class('glass sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-[var(--glass-edge)] px-5 pt-[max(14px,env(safe-area-inset-top))] pb-3.5 leading-[normal] lg:px-8') }}>
    <a href="{{ $user->homePath() }}" wire:navigate class="flex min-w-0 items-center gap-2.5 rounded-xl">
        <x-app-logo class="h-[38px] w-[34px]" />
        <span class="truncate text-base font-bold ltr:tracking-[-0.2px]">{{ __(config('app.name')) }}</span>
    </a>

    @if ($user->isAdmin())
        <x-admin-nav variant="inline" class="hidden lg:flex" />
    @endif

    <div class="flex shrink-0 items-center gap-1.5">
        <x-theme-toggle />
        <x-language-switch />
        @if ($user->isOwner())
            {{-- On phones the bell lives in the bottom tab bar. --}}
            <x-notification-bell class="max-lg:hidden" />
        @endif
        <x-user-menu />
    </div>
</header>
