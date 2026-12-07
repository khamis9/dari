<?php

namespace App\Support;

final class Locales
{
    /**
     * Supported locales: code => name written in its own language.
     *
     * @var array<string, string>
     */
    public const SUPPORTED = [
        'en' => 'English',
        'ar' => 'العربية',
    ];

    private const RTL = ['ar'];

    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::SUPPORTED);
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::SUPPORTED);
    }

    public static function isRtl(?string $locale = null): bool
    {
        return in_array($locale ?? app()->getLocale(), self::RTL, true);
    }

    /**
     * Value for the <html dir=""> attribute.
     */
    public static function dir(?string $locale = null): string
    {
        return self::isRtl($locale) ? 'rtl' : 'ltr';
    }

    /**
     * The locale the switch button should offer (the one that is not active).
     */
    public static function other(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        foreach (self::codes() as $code) {
            if ($code !== $locale) {
                return $code;
            }
        }

        return $locale;
    }

    public static function label(string $locale): string
    {
        return self::SUPPORTED[$locale] ?? $locale;
    }
}
