<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir() }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-canvas text-zinc-800 antialiased dark:text-zinc-100">
        <div class="relative flex min-h-svh flex-col items-center justify-center gap-6 px-5 py-16 md:p-10">
            {{-- A soft band of brand colour behind the logo. --}}
            <div class="pointer-events-none absolute inset-x-0 top-0 h-64 bg-linear-to-b from-brand-100 to-transparent dark:from-brand-950" aria-hidden="true"></div>

            <x-language-switch class="absolute top-3 end-3" />

            <div class="relative flex w-full max-w-sm flex-col gap-6">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3 rounded-2xl" wire:navigate>
                    <span class="flex size-16 items-center justify-center rounded-2xl bg-brand-700 text-white shadow-lift dark:bg-brand-800">
                        <x-app-logo-icon class="size-9 fill-current" />
                    </span>
                    <span class="text-lg font-semibold text-brand-800 dark:text-brand-200">{{ __('Building Manager') }}</span>
                </a>
                <div class="surface-card flex flex-col gap-6 p-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
