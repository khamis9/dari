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
     * A building responsible of the owners' union who is not a client: sees the buildings they are responsible for. (A
     * client can be one too, with their client account: what counts is properties.union_responsible_id.)
     */
    case UnionResponsible = 'union_responsible';

    /**
     * Where this role lands after login.
     */
    public function homePath(): string
    {
        return match ($this) {
            self::Admin => '/admin',
            self::Client => '/my',
            self::Concierge, self::UnionResponsible => '/building',
            self::Tenant => '/rent',
        };
    }
}
