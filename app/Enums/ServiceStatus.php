<?php

namespace App\Enums;

enum ServiceStatus: string
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => __('Planned'),
            self::InProgress => __('In progress'),
            self::Completed => __('Completed (services)'),
            self::Cancelled => __('Cancelled'),
        };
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
