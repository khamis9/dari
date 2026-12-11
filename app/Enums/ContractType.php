<?php

namespace App\Enums;

/** A client's contract with the company: renewed every year, or a one-time job. */
enum ContractType: string
{
    case Yearly = 'yearly';
    case OneTime = 'one_time';

    public function label(): string
    {
        return match ($this) {
            self::Yearly => __('Yearly contract'),
            self::OneTime => __('One-time'),
        };
    }
}
