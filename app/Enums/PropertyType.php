<?php

namespace App\Enums;

/**
 * What a property is. A building holds units (apartments and commercial units); every other
 * property is either a unit of a building or standalone, managed directly for its client.
 */
enum PropertyType: string
{
    case Building = 'building';
    case Apartment = 'apartment';
    case Chalet = 'chalet';
    case Villa = 'villa';
    case Commercial = 'commercial';

    public function label(): string
    {
        return match ($this) {
            self::Building => __('Building'),
            self::Apartment => __('Apartment'),
            self::Chalet => __('Chalet'),
            self::Villa => __('Villa'),
            self::Commercial => __('Commercial'),
        };
    }

    /** Plural, for the home filter chips. */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Building => __('Buildings'),
            self::Apartment => __('Apartments'),
            self::Chalet => __('Chalets'),
            self::Villa => __('Villas'),
            self::Commercial => __('Commercial (plural)'),
        };
    }

    /**
     * Types a unit inside a building can have.
     *
     * @return list<self>
     */
    public static function unitTypes(): array
    {
        return [self::Apartment, self::Commercial];
    }

    /**
     * Types a property outside any building can have.
     *
     * @return list<self>
     */
    public static function standaloneTypes(): array
    {
        return [self::Apartment, self::Chalet, self::Villa, self::Commercial];
    }
}
