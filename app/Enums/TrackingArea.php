<?php

namespace App\Enums;

/** What the company keeps track of, one list each. Petty cash, the fourth, has its own pages. */
enum TrackingArea: string
{
    case Municipality = 'municipality';
    case Cleaning = 'cleaning';
    case Dates = 'dates';

    public function label(): string
    {
        return match ($this) {
            self::Municipality => __('Municipality fees'),
            self::Cleaning => __('Cleaning invoices'),
            self::Dates => __('Renewals and pest control'),
        };
    }

    /** The service whose items are in the list. */
    public function subtype(): ServiceSubtype
    {
        return match ($this) {
            self::Municipality => ServiceSubtype::MunicipalityFees,
            self::Cleaning => ServiceSubtype::Cleaning,
            self::Dates => ServiceSubtype::PestControl,
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Municipality => 'receipt',
            self::Cleaning => 'sparkle',
            self::Dates => 'calendar',
        };
    }
}
