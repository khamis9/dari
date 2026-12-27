<?php

namespace App\Enums;

use App\Support\Options;

/** Where a maintenance request is, in order. The admin moves it. */
enum MaintenanceStatus: string
{
    case Submitted = 'submitted';
    case Received = 'received';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Closed = 'closed';

    /** $variant: the wording of this place, shown until an admin renames it. */
    public function label(?string $variant = null): string
    {
        return Options::label(OptionList::MaintenanceStatus, $this->value, match ($this) {
            self::Submitted => __('Submitted'),
            self::Received => __('Received (request)'),
            self::Assigned => __('Assigned'),
            self::InProgress => __('In progress'),
            self::Completed => __('Completed'),
            self::Closed => __('Closed'),
        }, $variant);
    }

    /** 1 (submitted) to 6 (closed). */
    public function step(): int
    {
        return (int) array_search($this, self::cases(), true) + 1;
    }

    public function next(): ?self
    {
        return self::cases()[$this->step()] ?? null;
    }

    /** Still to be done: neither completed nor closed. */
    public function isOpen(): bool
    {
        return $this->step() < self::Completed->step();
    }

    /** @return list<self> */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => $status->isOpen()));
    }
}
