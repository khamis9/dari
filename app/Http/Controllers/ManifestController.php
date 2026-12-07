<?php

namespace App\Http\Controllers;

use App\Support\Locales;
use Illuminate\Http\JsonResponse;

class ManifestController extends Controller
{
    // Brand blue-teal (brand-800), so the phone's status bar matches the header.
    public const THEME_COLOR = '#033e50';

    /**
     * Web app manifest. Name and direction follow the current language.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => __('Building Manager'),
            'short_name' => __('Building Manager'),
            'lang' => app()->getLocale(),
            'dir' => Locales::dir(),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#f9f6f1',
            'theme_color' => self::THEME_COLOR,
            'icons' => [
                ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => '/icons/icon-maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
