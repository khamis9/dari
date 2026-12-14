<?php

namespace App\Enums;

/** What a maintenance request is about. */
enum MaintenanceCategory: string
{
    case Electrical = 'electrical';
    case Sanitary = 'sanitary';
    case Fixing = 'fixing';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Electrical => __('Electrical'),
            self::Sanitary => __('Sanitary'),
            self::Fixing => __('Fixing'),
            self::Other => __('Other (category)'),
        };
    }

    /** An x-icon name. */
    public function icon(): string
    {
        return match ($this) {
            self::Electrical => 'bolt',
            self::Sanitary => 'drop',
            self::Fixing => 'wrench',
            self::Other => 'note',
        };
    }
}
