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
    case FollowUp = 'follow_up';
    case PettyCash = 'petty_cash';

    /** The switch's name in Settings. */
    public function label(): string
    {
        return match ($this) {
            self::Maintenance => __('New maintenance requests'),
            self::Payment => __('Payments recorded'),
            self::RentOverdue => __('Overdue rent'),
            self::Renewal => __('Renewals in 30 days'),
            self::FollowUp => __('Follow-up payments due'),
            self::PettyCash => __('Petty cash to approve'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Maintenance => __('A client, a tenant or a building contact sends a request.'),
            self::Payment => __('Another admin records a payment or a rent payment.'),
            self::RentOverdue => __('A rent installment passes its due date unpaid.'),
            self::Renewal => __('A lease or a client contract renews soon.'),
            self::FollowUp => __('A payment made for a client is due in 7 days, and on its due date.'),
            self::PettyCash => __('An admin records a spending from petty cash.'),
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
            self::FollowUp => __('Follow-up'),
            self::PettyCash => __('Petty cash'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Maintenance => 'wrench',
            self::Payment => 'cash',
            self::RentOverdue => 'clock',
            self::Renewal => 'note',
            self::FollowUp => 'receipt',
            self::PettyCash => 'wallet',
        };
    }
}
