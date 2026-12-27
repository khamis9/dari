<?php

namespace App\Enums;

/** Lebanon's governorates, in the official order: the groups of the region list. Fixed. */
enum Governorate: string
{
    case Beirut = 'beirut';
    case MountLebanon = 'mount_lebanon';
    case North = 'north';
    case Akkar = 'akkar';
    case BaalbekHermel = 'baalbek_hermel';
    case Beqaa = 'beqaa';
    case South = 'south';
    case Nabatieh = 'nabatieh';

    public function label(): string
    {
        return match ($this) {
            self::Beirut => __('Beirut (governorate)'),
            self::MountLebanon => __('Mount Lebanon'),
            self::North => __('North'),
            self::Akkar => __('Akkar (governorate)'),
            self::BaalbekHermel => __('Baalbek-Hermel'),
            self::Beqaa => __('Beqaa'),
            self::South => __('South'),
            self::Nabatieh => __('Nabatieh (governorate)'),
        };
    }

    public function order(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
