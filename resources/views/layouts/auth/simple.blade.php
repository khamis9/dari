<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir() }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-background text-foreground antialiased">
        <div class="relative flex min-h-svh flex-col items-center justify-center overflow-hidden px-5 py-16 md:p-10">
            {{-- Zawaya's auth backdrop: the mark, very faint, at the bottom-start corner. --}}
            <x-app-logo-icon class="pointer-events-none absolute -start-16 -bottom-16 size-72 text-foreground opacity-[0.04] select-none" aria-hidden="true" />

            <x-language-switch class="absolute top-3 end-3" />

            <div class="relative flex w-full max-w-sm flex-col items-center gap-6">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-3 rounded-2xl focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring/45" wire:navigate>
                    <span class="flex size-16 items-center justify-center rounded-2xl bg-caramel-soft text-caramel-ink">
                        <x-app-logo-icon class="size-9 fill-current" />
                    </span>
                    <span class="font-heading text-lg font-semibold text-foreground">{{ __('Building Manager') }}</span>
                </a>
                <div class="corner-frame flex w-full flex-col gap-6 rounded-2xl border bg-card px-6 py-8 shadow-raised">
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
