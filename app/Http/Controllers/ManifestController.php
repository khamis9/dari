<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\JsonResponse;

class ManifestController extends Controller
{
    // Ink, from the approved design: the phone's status bar and the installed app's title bar.
    public const THEME_COLOR = '#111111';

    // The page background (light), shown on the installed app's splash screen.
    public const BACKGROUND_COLOR = '#F5F5F2';

    /**
     * Web app manifest. Name and direction follow the current language; the name is APP_NAME
     * (its Arabic form is the APP_NAME key in lang/ar.json).
     */
    public function __invoke(): JsonResponse
    {
        $name = __(config('app.name'));

        return response()->json([
            'name' => $name,
            'short_name' => $name,
            'lang' => app()->getLocale(),
            'dir' => Locales::dir(),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => self::BACKGROUND_COLOR,
            'theme_color' => self::THEME_COLOR,
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
