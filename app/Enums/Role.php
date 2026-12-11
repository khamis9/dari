<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Client = 'client';
    /** A building contact who is not a client: sees the building's announcements, never any money. */
    case Concierge = 'concierge';
    /** Rents a property the company manages for its client: sees their lease, rent schedule, payments and receipts. */
    case Tenant = 'tenant';

    /**
     * Where this role lands after login.
     */
    public function homePath(): string
    {
        return match ($this) {
            self::Admin => '/admin',
            self::Client => '/my',
            self::Concierge => '/building',
            self::Tenant => '/rent',
        };
    }
}
