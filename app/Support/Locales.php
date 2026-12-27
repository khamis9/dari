<?php

namespace App\Support;

use Illuminate\Support\Facades\Date;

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
     * Run a callback with another language active (texts and dates), then put the current one back.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function with(string $locale, callable $callback): mixed
    {
        $previous = app()->getLocale();
        $previousDates = Date::getLocale();

        app()->setLocale($locale);
        Date::setLocale($locale);

        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
            Date::setLocale($previousDates);
        }
    }

    /**
     * The same thing in every language: code => what the callback gives for it.
     *
     * @template T
     *
     * @param  callable(string): T  $callback
     * @return array<string, T>
     */
    public static function each(callable $callback): array
    {
        $codes = self::codes();

        return array_combine($codes, array_map($callback, $codes));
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

    /**
     * Label on the header's language button: "ع" for Arabic, "EN" for English.
     */
    public static function short(string $locale): string
    {
        return match ($locale) {
            'ar' => 'ع',
            default => strtoupper($locale),
        };
    }
}
