<?php

namespace App\Enums;

/** The company's service catalogue: the types. Their sub-types are in ServiceSubtype. */
enum ServiceType: string
{
    case Maintenance = 'maintenance';
    case Renovation = 'renovation';
    case FollowUp = 'follow_up';
    case Caring = 'caring';
    case Marketing = 'marketing';
    case Legal = 'legal';

    public function label(): string
    {
        return match ($this) {
            self::Maintenance => __('Maintenance'),
            self::Renovation => __('Renovation'),
            self::FollowUp => __('Follow-up'),
            self::Caring => __('Caring'),
            self::Marketing => __('Marketing'),
            self::Legal => __('Legal'),
        };
    }

    /** An x-icon name. */
    public function icon(): string
    {
        return match ($this) {
            self::Maintenance => 'wrench',
            self::Renovation => 'brush',
            self::FollowUp => 'receipt',
            self::Caring => 'sparkle',
            self::Marketing => 'megaphone',
            self::Legal => 'scale',
        };
    }

    /** @return list<ServiceSubtype> */
    public function subtypes(): array
    {
        return array_values(array_filter(ServiceSubtype::cases(), fn (ServiceSubtype $s): bool => $s->type() === $this));
    }

    /** Paid by the company on the client's behalf: recorded as "paid", reminded, and charged to them by default. */
    public function isPayment(): bool
    {
        return $this === self::FollowUp;
    }
}
