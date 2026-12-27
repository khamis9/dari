<?php

namespace App\Enums;

use App\Support\Options;

/** Where a lease is (Lease::status()); "renewal due" is shown over it when the renewal is near. */
enum LeaseStatus: string
{
    case Upcoming = 'upcoming';
    case Active = 'active';
    case RenewalDue = 'renewal_due';
    case Renewed = 'renewed';
    case Ended = 'ended';

    /** $variant: the wording of this place, shown until an admin renames the status. */
    public function label(?string $variant = null): string
    {
        return Options::label(OptionList::LeaseStatus, $this->value, match ($this) {
            self::Upcoming => __('Starts later'),
            self::Active => __('Active'),
            self::RenewalDue => __('Renewal due'),
            self::Renewed => __('Renewed'),
            self::Ended => __('Ended'),
        }, $variant);
    }
}
