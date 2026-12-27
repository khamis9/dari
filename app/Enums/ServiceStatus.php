<?php

namespace App\Enums;

use App\Support\Options;

enum ServiceStatus: string
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** $variant: the wording of this place, shown until an admin renames it. */
    public function label(?string $variant = null): string
    {
        return Options::label(OptionList::ServiceStatus, $this->value, match ($this) {
            self::Planned => __('Planned'),
            self::InProgress => __('In progress'),
            self::Completed => __('Completed (services)'),
            self::Cancelled => __('Cancelled'),
        }, $variant);
    }

    /** Still to be done: only these fall due. */
    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Planned, self::InProgress];
    }
}
