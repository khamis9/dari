@php
    // Top-level screens show the app header (and, for the admin, the bottom tab bar). Detail screens
    // open on phones with their own top bar (back, title, action) instead, as in the approved mockups.
    $isTopLevel = request()->routeIs('admin.home', 'admin.owners.index', 'owner.home', 'profile.edit', 'security.edit', 'appearance.edit', 'admin.admins.index');
    // Owners' tab bar also shows on the notifications page, which keeps its own top bar.
    $hasTabBar = auth()->user()->isAdmin()
        ? $isTopLevel
        : request()->routeIs('owner.home', 'owner.notifications.index', 'profile.edit', 'security.edit', 'appearance.edit');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir() }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        <div class="flex min-h-dvh flex-col">
            <x-app-header @class(['max-lg:hidden' => ! $isTopLevel]) />

            <main @class([
                'mx-auto w-full max-w-3xl flex-1 px-5 pb-8 lg:px-8',
                // Clear the floating tab bar so the last card can scroll above it.
                'max-lg:pb-[var(--tab-bar-space)]' => $hasTabBar,
                'max-lg:pb-[max(32px,env(safe-area-inset-bottom))]' => ! $hasTabBar,
                'pt-2' => $isTopLevel,
                'lg:pt-2' => ! $isTopLevel,
            ])>
                {{ $slot }}
            </main>

            @if ($hasTabBar)
                <x-admin-nav class="lg:hidden" />
            @endif
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
