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
                {{-- The client's full logo (English and Arabic name) above the form, not a link: dark text in light mode, white text in dark mode, same box. --}}
                <div class="h-[156px] w-56">
                    <img src="/brand/luc-logo-full.png" alt="{{ __('Lebanese United S.A.R.L') }}" width="822" height="569" class="size-full object-contain dark:hidden">
                    <img src="/brand/luc-logo-full-on-dark.png" alt="{{ __('Lebanese United S.A.R.L') }}" width="823" height="576" class="hidden size-full object-contain dark:block">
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
