<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir() }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-zinc-800 antialiased dark:text-zinc-100">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-line bg-zinc-50 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ auth()->user()->homePath() }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.item icon="home" :href="auth()->user()->homePath()" :current="request()->routeIs('admin.home', 'admin.buildings.*', 'admin.apartments.*', 'admin.expenses.*', 'admin.payments.*', 'admin.announcements.*', 'owner.*')" wire:navigate>
                    {{ __('Home') }}
                </flux:sidebar.item>
                @if (auth()->user()->isAdmin())
                    <flux:sidebar.item icon="users" :href="route('admin.owners.index')" :current="request()->routeIs('admin.owners.*')" wire:navigate>
                        {{ __('Owners') }}
                    </flux:sidebar.item>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <x-language-switch />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu: a brand-coloured bar. The "dark" class gives its controls light-on-dark styles. -->
        <flux:header class="dark gap-1 bg-brand-800 px-3! text-white shadow-[0_1px_0_oklch(0_0_0/0.15)] lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" />

            <x-app-logo href="{{ auth()->user()->homePath() }}" wire:navigate class="me-0! min-w-0 [&>div:last-child]:truncate" />

            <flux:spacer />

            <x-language-switch class="[&_[data-flux-button]]:px-2.5" />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email ?? auth()->user()->username }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
