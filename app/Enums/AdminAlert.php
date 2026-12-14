<?php

namespace App\Enums;

/**
 * The types of notification admins get. Each admin can turn each one off (Settings > Notifications).
 *
 * A new type: add a case here (with its label, description and icon) and a class extending
 * App\Notifications\Admin\AdminNotification; the settings switch and the list pick it up by themselves.
 */
enum AdminAlert: string
{
    case Maintenance = 'maintenance';
    case Payment = 'payment';
    case RentOverdue = 'rent_overdue';
    case Renewal = 'renewal';
    case Account = 'account';

    /** The switch's name in Settings. */
    public function label(): string
    {
        return match ($this) {
            self::Maintenance => __('New maintenance requests'),
            self::Payment => __('Payments recorded'),
            self::RentOverdue => __('Overdue rent'),
            self::Renewal => __('Renewals in 30 days'),
            self::Account => __('New accounts set up'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Maintenance => __('A client, tenant or concierge sends a request.'),
            self::Payment => __('Another admin records a payment or a rent payment.'),
            self::RentOverdue => __('A rent installment passes its due date unpaid.'),
            self::Renewal => __('A lease or a client contract renews soon.'),
            self::Account => __('A client, tenant or concierge creates their password.'),
        };
    }

    /** The short word above a notification in the list. */
    public function tag(): string
    {
        return match ($this) {
            self::Maintenance => __('Maintenance'),
            self::Payment => __('Payment'),
            self::RentOverdue => __('Rent'),
            self::Renewal => __('Renewal'),
            self::Account => __('Account'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Maintenance => 'wrench',
            self::Payment => 'cash',
            self::RentOverdue => 'clock',
            self::Renewal => 'note',
            self::Account => 'users',
        };
    }
}
