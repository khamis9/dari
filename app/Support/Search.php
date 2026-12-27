<?php

namespace App\Support;

use App\Enums\OptionList;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Search as you type, for the clients and rentals lists and the admin's global search. Every word typed must match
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
     * Clients by name, username, a property's name or its building's name. A number typed alone
     * ("03 123 456", "+961 3 123 456") matches the phone, however it is spaced, or a unit number.
     *
     * @param  Builder<User>  $query
     */
    public static function clients(Builder $query, string $search): void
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
                $q->orWhereHas('properties', fn (Builder $a) => $a->where('name', 'like', "%{$search}%"));
            });

            return;
        }

        self::everyWord($query, $search, fn (Builder $q, string $like) => $q->where('name', 'like', $like)
            ->orWhere('username', 'like', $like)
            ->orWhereHas('properties', fn (Builder $a) => $a->where('name', 'like', $like)
                ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like))));
    }

    /** Buildings and standalone properties by name, location, cadastral plot (عقار) or area, neighborhood or client. */
    public static function topLevelProperties(Builder $query, string $search): void
    {
        self::everyWord($query, self::clean($search), fn (Builder $q, string $like) => $q->where('name', 'like', $like)
            ->orWhere('location', 'like', $like)
            ->orWhere('cadastral_plot', 'like', $like)
            ->orWhereIn('cadastral_area', Options::matching(OptionList::CadastralArea, self::word($like)))
            ->orWhereIn('neighborhood', Options::matching(OptionList::Neighborhood, self::word($like)))
            ->orWhereHas('owner', fn (Builder $o) => $o->where('name', 'like', $like)));
    }

    /** Units by number, building name or client name: "sahat 2a", "khoury". */
    public static function units(Builder $query, string $search): void
    {
        self::everyWord($query, self::clean($search), fn (Builder $q, string $like) => $q->where('name', 'like', $like)
            ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like))
            ->orWhereHas('owner', fn (Builder $o) => $o->where('name', 'like', $like)));
    }

    /**
     * Tenants by name or username; a number typed alone matches the phone, however it is spaced.
     *
     * @param  Builder<User>  $query
     */
    public static function tenants(Builder $query, string $search): void
    {
        $search = self::clean($search);

        if ($phones = self::phones($search)) {
            $query->where(function (Builder $q) use ($phones): void {
                foreach ($phones as $phone) {
                    $q->orWhere('phone', 'like', "%{$phone}%");
                }
            });

            return;
        }

        self::everyWord($query, $search, fn (Builder $q, string $like) => $q->where('name', 'like', $like)
            ->orWhere('username', 'like', $like));
    }

    /**
     * Leases by tenant (name or phone), property, unit number or building: "sahat 2a", "nadine", "03 123 456".
     *
     * @param  Builder<Lease>  $query
     */
    public static function leases(Builder $query, string $search): void
    {
        $search = self::clean($search);

        if ($phones = self::phones($search)) {
            $query->where(function (Builder $q) use ($phones, $search): void {
                $q->whereHas('tenant', function (Builder $t) use ($phones): void {
                    $t->where(function (Builder $t) use ($phones): void {
                        foreach ($phones as $phone) {
                            $t->orWhere('phone', 'like', "%{$phone}%");
                        }
                    });
                })->orWhereHas('property', fn (Builder $p) => $p->where('name', 'like', "%{$search}%"));
            });

            return;
        }

        self::everyWord($query, $search, fn (Builder $q, string $like) => $q
            ->whereHas('tenant', fn (Builder $t) => $t->where('name', 'like', $like))
            ->orWhereHas('property', fn (Builder $p) => $p->where('name', 'like', $like)
                ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like))));
    }

    /**
     * Maintenance requests by what they say, property, unit number, building, who sent them (name or phone)
     * or who they are assigned to.
     *
     * @param  Builder<MaintenanceRequest>  $query
     */
    public static function maintenance(Builder $query, string $search): void
    {
        $search = self::clean($search);
        $phones = self::phones($search);

        $query->where(function (Builder $any) use ($search, $phones): void {
            $any->where(fn (Builder $text) => self::everyWord($text, $search, fn (Builder $q, string $like) => $q
                ->where('description', 'like', $like)
                ->orWhere('assigned_to', 'like', $like)
                ->orWhereHas('requester', fn (Builder $r) => $r->where('name', 'like', $like))
                ->orWhereHas('property', fn (Builder $p) => $p->where('name', 'like', $like)
                    ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like)))));

            foreach ($phones as $phone) {
                $any->orWhereHas('requester', fn (Builder $r) => $r->where('phone', 'like', "%{$phone}%"));
            }
        });
    }

    /**
     * Services by title, type or sub-type (as named in either language), property, unit number, building
     * or client: "cleaning sahat", "nadine".
     *
     * @param  Builder<Service>  $query
     */
    public static function services(Builder $query, string $search): void
    {
        self::everyWord($query, self::clean($search), function (Builder $q, string $like): void {
            $q->where('title', 'like', $like)
                ->orWhereIn('type', Options::matching(OptionList::ServiceType, self::word($like)))
                ->orWhereIn('subtype', Options::matching(OptionList::ServiceSubtype, self::word($like)))
                ->orWhereHas('client', fn (Builder $c) => $c->where('name', 'like', $like))
                ->orWhereHas('property', fn (Builder $p) => $p->where('name', 'like', $like)
                    ->orWhereHas('building', fn (Builder $b) => $b->where('name', 'like', $like))
                    ->orWhereHas('owner', fn (Builder $o) => $o->where('name', 'like', $like)));
        });
    }

    /**
     * The phone digits to look for when only a number was typed ("+961 3 123 456" also finds 03123456), else [].
     *
     * @return list<string>
     */
    private static function phones(string $search): array
    {
        $digits = preg_replace('/\D/', '', $search);

        if (preg_match('/^[\d\s+()\-.\/]+$/', $search) !== 1 || strlen($digits) < 2) {
            return [];
        }

        $digits = preg_replace('/^00/', '', $digits);

        return array_values(array_filter([$digits, str_starts_with($digits, '961') ? substr($digits, 3) : null]));
    }

    /** The word inside a LIKE, to look for among the options' names. */
    private static function word(string $like): string
    {
        return trim($like, '%');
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
