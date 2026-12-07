<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /**
     * Locale comes from the user's saved choice, else the session (guests), else the app default.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;

        if (! Locales::isSupported($locale)) {
            $locale = $request->hasSession() ? $request->session()->get('locale') : null;
        }

        if (! Locales::isSupported($locale)) {
            $locale = $request->cookie('locale'); // survives logout
        }

        if (! Locales::isSupported($locale)) {
            $locale = config('app.locale');
        }

        app()->setLocale($locale);
        Date::setLocale(Locales::dateLocale($locale));

        return $next($request);
    }
}
