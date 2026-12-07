<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? __($title).' - '.__('Building Manager') : __('Building Manager') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">

{{-- Home-screen install (no offline caching). --}}
<link rel="manifest" href="{{ route('manifest') }}">
<meta name="theme-color" content="{{ \App\Http\Controllers\ManifestController::THEME_COLOR }}">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ __('Building Manager') }}">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="application-name" content="{{ __('Building Manager') }}">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
