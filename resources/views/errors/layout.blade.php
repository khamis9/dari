{{--
    Error pages (403, 404, 419, 429, 500, 503), in the design system: the login screen's full logo
    above one card with the alert icon, a title, one line and a black "Go to home" button.
    They use no session, user or database, so they still render when those are the problem.
    An unknown URL is answered before the web middleware runs: the language then comes from the
    (unencrypted) locale cookie.
--}}
@php
    if (! request()->hasSession() && \App\Support\Locales::isSupported(request()->cookie('locale'))) {
        app()->setLocale(request()->cookie('locale'));
    }

    $title = __($heading);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Support\Locales::dir() }}" class="dark">
    <head>
        @include('partials.head', ['title' => $title])
    </head>
    <body class="min-h-dvh bg-bg font-sans text-fg antialiased">
        <main class="flex min-h-dvh flex-col items-center justify-center px-5 py-16 leading-[normal]">
            <div class="flex w-full max-w-sm flex-col items-center gap-7">
                <div class="h-[97px] w-[280px]">
                    <img src="/brand/dari/dari-logo-full.svg" alt="{{ __(':app property management, by Lebanese United Company', ['app' => __(config('app.name'))]) }}" width="1260" height="436" class="size-full object-contain dark:hidden">
                    <img src="/brand/dari/dari-logo-full-on-dark.svg" alt="{{ __(':app property management, by Lebanese United Company', ['app' => __(config('app.name'))]) }}" width="1260" height="436" class="hidden size-full object-contain dark:block">
                </div>

                <section class="flex w-full flex-col items-center gap-4 rounded-[22px] bg-surface px-5 py-7 text-center shadow-raised" data-test="error-page">
                    <span class="flex size-[60px] items-center justify-center rounded-[18px] bg-gold-tint text-gold-text" aria-hidden="true">
                        <x-icon name="alert" :size="26" :stroke="1.8" />
                    </span>

                    <div>
                        <p class="font-latin text-[13px] font-semibold text-muted">{{ __('Error :code', ['code' => $code]) }}</p>
                        <h1 class="mt-1 text-[26px] font-extrabold ltr:tracking-[-0.6px] rtl:font-bold rtl:leading-[1.3]">{{ $title }}</h1>
                        <p class="mt-2 text-[15px] leading-relaxed text-fg-2">{{ __($message) }}</p>
                    </div>

                    <a href="{{ url('/') }}" wire:navigate
                       class="mt-1 inline-flex h-12 w-full items-center justify-center gap-2 rounded-[14px] bg-btn px-5 text-[15px] font-bold text-btn-fg transition-[background-color,transform] duration-150 select-none hover:bg-btn-hover active:translate-y-px">
                        <x-icon name="back" :size="18" class="text-gold" />
                        {{ __('Go to home') }}
                    </a>
                </section>
            </div>
        </main>
    </body>
</html>
