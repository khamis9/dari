<?php

namespace App\Enums;

enum MaintenancePriority: string
{
    case Low = 'low';
    case Normal = 'normal';
    case Urgent = 'urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Low (priority)'),
            self::Normal => __('Normal (priority)'),
            self::Urgent => __('Urgent'),
        };
    }

    /** For sorting: the most urgent first. */
    public function rank(): int
    {
        return match ($this) {
            self::Urgent => 1,
            self::Normal => 2,
            self::Low => 3,
        };
    }
}
