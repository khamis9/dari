<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Owner = 'owner';

    /**
     * Where this role lands after login.
     */
    public function homePath(): string
    {
        return match ($this) {
            self::Admin => '/admin',
            self::Owner => '/my',
        };
    }
}
