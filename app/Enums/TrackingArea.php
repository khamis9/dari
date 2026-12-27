<?php

namespace App\Enums;

use App\Models\Option;
use App\Support\Options;

/** What the company keeps track of, one list each. Petty cash, the fourth, has its own pages. */
enum TrackingArea: string
{
    case Municipality = 'municipality';
    case Cleaning = 'cleaning';
    case Dates = 'dates';

    public function label(): string
    {
        return match ($this) {
            self::Municipality => $this->service()->label(),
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

    /** Its option, with the name admins gave it. */
    public function service(): Option
    {
        return Options::get(OptionList::ServiceSubtype, $this->subtype());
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
