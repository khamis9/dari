<?php

namespace App\Enums;

use App\Support\Options;

/** A petty cash spending: it only counts in the holder's balance once approved. */
enum PettyCashStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    /** $variant: the wording of this place, shown until an admin renames it. */
    public function label(?string $variant = null): string
    {
        return Options::label(OptionList::PettyCashStatus, $this->value, match ($this) {
            self::Pending => __('Awaiting approval'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
        }, $variant);
    }
}
