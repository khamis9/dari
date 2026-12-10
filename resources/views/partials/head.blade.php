@php($appName = __(config('app.name')))
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />

<title>
    {{ filled($title ?? null) ? __($title).' - '.$appName : $appName }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/icons/favicon-32.png" type="image/png" sizes="32x32">

{{-- Home-screen install (no offline caching). --}}
<link rel="manifest" href="{{ route('manifest') }}">
<meta name="theme-color" content="{{ \App\Http\Controllers\ManifestController::THEME_COLOR }}">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="{{ $appName }}">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="application-name" content="{{ $appName }}">

@fonts

{{-- Desktop sidebar collapsed to icons on this computer (resources/js/tables.js): set before the first paint. --}}
<script>try { if (localStorage.getItem('dari.sidebar') === 'collapsed') document.documentElement.classList.add('sidebar-collapsed'); } catch (e) {}</script>

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
