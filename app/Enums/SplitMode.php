<?php

namespace App\Enums;

/** How an expense is divided between apartments. Chosen when it is added, then fixed. */
enum SplitMode: string
{
    case Area = 'area';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Area => __('By area'),
            self::Manual => __('Manual'),
        };
    }
}
