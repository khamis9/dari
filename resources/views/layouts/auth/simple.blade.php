<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir() }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        <div class="relative flex min-h-dvh flex-col items-center justify-center px-5 py-16 leading-[normal]">
            <div class="absolute top-2 end-3 flex items-center gap-1.5">
                <x-theme-toggle />
                <x-language-switch />
            </div>

            <div class="flex w-full max-w-sm flex-col items-center gap-7">
                {{-- The full Dari logo (English and Arabic name, "by Lebanese United Company") above the form, not a link: dark text in light mode, white text in dark mode, same box. --}}
                <div class="h-[97px] w-[280px]">
                    <img src="/brand/dari/dari-logo-full.svg" alt="{{ __(':app property management, by Lebanese United Company', ['app' => __(config('app.name'))]) }}" width="1260" height="436" class="size-full object-contain dark:hidden">
                    <img src="/brand/dari/dari-logo-full-on-dark.svg" alt="{{ __(':app property management, by Lebanese United Company', ['app' => __(config('app.name'))]) }}" width="1260" height="436" class="hidden size-full object-contain dark:block">
                </div>

                <div class="flex w-full flex-col gap-6 rounded-[22px] bg-surface px-5 py-6 shadow-raised">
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
