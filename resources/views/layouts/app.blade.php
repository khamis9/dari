@php
    // Top-level screens show the app header (and, for the admin, the bottom tab bar). Detail screens
    // open on phones with their own top bar (back, title, action) instead, as in the approved mockups.
    $isTopLevel = request()->routeIs('admin.home', 'admin.clients.index', 'admin.rentals.index', 'admin.maintenance.index', 'admin.services.index', 'client.home', 'tenant.home', 'contact.home', 'maintenance.index', 'profile.edit', 'security.edit', 'appearance.edit', 'admin.options.index', 'admin.admins.index', 'admin.notification-settings.edit');
    // Clients' tab bar also shows on the notifications page, which keeps its own top bar.
    $hasTabBar = auth()->user()->isAdmin()
        ? $isTopLevel || request()->routeIs('admin.notifications.index', 'admin.dashboard')
        : request()->routeIs('client.home', 'tenant.home', 'client.notifications.index', 'contact.home', 'maintenance.index', 'profile.edit', 'security.edit', 'appearance.edit');
    // Desktop (lg and up): lists, dashboards and two-column pages use the full content width (1280px);
    // forms, settings and single items to read stay a comfortable centred column.
    $isWide = request()->routeIs(
        'admin.home', 'admin.dashboard', 'admin.buildings.show', 'admin.properties.show', 'admin.expenses.show', 'admin.clients.index', 'admin.clients.show', 'admin.responsibles.show',
        'admin.rentals.index', 'admin.leases.show', 'admin.tenants.show', 'admin.maintenance.index', 'admin.maintenance.show',
        'admin.services.index', 'admin.services.show', 'admin.tracking.index', 'admin.petty-cash.index', 'admin.petty-cash.holder',
        'client.home', 'tenant.home', 'tenant.leases.show', 'client.properties.show', 'client.notifications.index', 'admin.notifications.index', 'contact.home', 'contact.buildings.show', 'contact.expenses.show', 'maintenance.index',
    );
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir() }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        {{-- Desktop: the sidebar on the start side; phones keep the header and the bottom tab bar. --}}
        <x-sidebar class="max-lg:hidden" />

        <div data-sidebar-offset class="flex min-h-dvh flex-col lg:ps-(--sidebar-w)">
            <x-app-header @class(['max-lg:hidden' => ! $isTopLevel, 'lg:hidden']) />

            <main @class([
                'mx-auto w-full max-w-3xl flex-1 px-5 pb-8 lg:px-9 lg:pt-7 lg:pb-12',
                'lg:max-w-[calc(1280px+72px)]' => $isWide,
                'lg:max-w-[calc(720px+72px)]' => ! $isWide,
                // Clear the floating tab bar so the last card can scroll above it.
                'max-lg:pb-[var(--tab-bar-space)]' => $hasTabBar,
                'max-lg:pb-[max(32px,env(safe-area-inset-bottom))]' => ! $hasTabBar,
                'max-lg:pt-2' => $isTopLevel,
            ])>
                {{-- Desktop admin: global search and the notification bell at the top end of every page. The home has
                     them in its own header; the clients, rentals, maintenance and services lists have their own search, and
                     their bell sits in the page header. --}}
                @if (auth()->user()->isAdmin() && ! request()->routeIs('admin.home', 'admin.clients.index', 'admin.rentals.index', 'admin.maintenance.index', 'admin.services.index'))
                    <div class="mb-4 flex justify-end gap-3 max-lg:hidden">
                        <div class="w-[360px]"><livewire:global-search /></div>
                        <x-notification-bell class="size-12 rounded-[14px] border border-border bg-surface max-lg:hidden" />
                    </div>
                @endif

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
