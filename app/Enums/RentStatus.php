<?php

namespace App\Enums;

use App\Support\Options;

/** Where a rent installment is (RentInstallment::status()). */
enum RentStatus: string
{
    case Upcoming = 'upcoming';
    case DueSoon = 'due_soon';
    case Partial = 'partial';
    case Overdue = 'overdue';
    case Paid = 'paid';

    /** $variant: the wording of this place, shown until an admin renames the status. */
    public function label(?string $variant = null): string
    {
        return Options::label(OptionList::RentStatus, $this->value, match ($this) {
            self::Upcoming => __('Upcoming'),
            self::DueSoon => __('Due soon'),
            self::Partial => __('Partly paid'),
            self::Overdue => __('Overdue'),
            self::Paid => __('Paid'),
        }, $variant);
    }
}
