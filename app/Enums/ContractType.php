<?php

namespace App\Enums;

use App\Support\Options;

/** A client's contract with the company: renewed every year, or a one-time job. */
enum ContractType: string
{
    case Yearly = 'yearly';
    case OneTime = 'one_time';

    /** $variant: the wording of this place, shown until an admin renames it. */
    public function label(?string $variant = null): string
    {
        return Options::label(OptionList::ContractType, $this->value, match ($this) {
            self::Yearly => __('Yearly contract'),
            self::OneTime => __('One-time'),
        }, $variant);
    }
}
