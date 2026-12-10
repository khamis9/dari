<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Search as you type, for the owners list and the admin's global search. Every word typed must match
 * something about the row, in any order. Arabic-Indic digits work like Latin ones.
 */
final class Search
{
    /** What is matched: the text trimmed, with Latin digits and without LIKE's "%". */
    public static function clean(string $search): string
    {
        return trim(str_replace('%', '', User::toLatinDigits($search)));
    }

    /**
     * Owners by name, username, an apartment number or its building's name. A number typed alone
     * ("03 123 456", "+961 3 123 456") matches the phone, however it is spaced, or an apartment number.
     *
     * @param  Builder<User>  $query
     */
    public static function owners(Builder $query, string $search): void
    {
        $search = self::clean($search);
        $digits = preg_replace('/\D/', '', $search);

        if (preg_match('/^[\d\s+()\-.\/]+$/', $search) === 1 && strlen($digits) >= 2) {
            $digits = preg_replace('/^00/', '', $digits);
            // Lebanese numbers are stored without 961: "+961 3 123 456" finds 03123456.
            $phones = array_filter([$digits, str_starts_with($digits, '961') ? substr($digits, 3) : null]);

            $query->where(function (Builder $q) use ($phones, $search): void {
                foreach ($phones as $phone) {
                    $q->orWhere('phone', 'like', "%{$phone}%");
                }
                $q->orWhereHas('apartments', fn (Builder $a) => $a->where('number', 'like', "%{$search}%"));
            });

            return;
        }

        self::everyWord($query, $search, fn (Builder $q, string $like) => $q->where('name', 'like', $like)
            ->orWhere('username', 'like', $like)
            ->orWhereHas('apartments', fn (Builder $a) => $a->where('number', 'like', $like)
                ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like))));
    }

    /** Buildings by name or address. */
    public static function buildings(Builder $query, string $search): void
    {
        self::everyWord($query, self::clean($search), fn (Builder $q, string $like) => $q->where('name', 'like', $like)
            ->orWhere('address', 'like', $like));
    }

    /** Apartments by number, building name or owner name: "sahat 2a", "khoury". */
    public static function apartments(Builder $query, string $search): void
    {
        self::everyWord($query, self::clean($search), fn (Builder $q, string $like) => $q->where('number', 'like', $like)
            ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like))
            ->orWhereHas('owner', fn (Builder $o) => $o->where('name', 'like', $like)));
    }

    /**
     * @param  callable(Builder, string): mixed  $matches  the columns one word may match
     */
    private static function everyWord(Builder $query, string $search, callable $matches): void
    {
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function (Builder $q) use ($matches, $word): void {
                $matches($q, "%{$word}%");
            });
        }
    }
}
