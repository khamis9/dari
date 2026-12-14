<?php

namespace App\Enums;

/** A petty cash spending: it only counts in the holder's balance once approved. */
enum PettyCashStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Awaiting approval'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
        };
    }
}
