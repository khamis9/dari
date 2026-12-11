<?php

namespace App\Enums;

/**
 * Where a property is: Lebanon's districts (qadaa), Beirut included, grouped by governorate.
 */
enum Region: string
{
    case Beirut = 'beirut';

    case Baabda = 'baabda';
    case Aley = 'aley';
    case Chouf = 'chouf';
    case Metn = 'metn';
    case Keserwan = 'keserwan';
    case Jbeil = 'jbeil';

    case Tripoli = 'tripoli';
    case Koura = 'koura';
    case Zgharta = 'zgharta';
    case Bsharri = 'bsharri';
    case Batroun = 'batroun';
    case MiniehDanniyeh = 'minieh_danniyeh';

    case Akkar = 'akkar';

    case Baalbek = 'baalbek';
    case Hermel = 'hermel';

    case Zahle = 'zahle';
    case WestBeqaa = 'west_beqaa';
    case Rashaya = 'rashaya';

    case Saida = 'saida';
    case Jezzine = 'jezzine';
    case Tyre = 'tyre';

    case Nabatieh = 'nabatieh';
    case Marjeyoun = 'marjeyoun';
    case Hasbaya = 'hasbaya';
    case BintJbeil = 'bint_jbeil';

    /** Governorate => its districts, in the official order. */
    private const GOVERNORATES = [
        'Beirut (governorate)' => [self::Beirut],
        'Mount Lebanon' => [self::Baabda, self::Aley, self::Chouf, self::Metn, self::Keserwan, self::Jbeil],
        'North' => [self::Tripoli, self::Koura, self::Zgharta, self::Bsharri, self::Batroun, self::MiniehDanniyeh],
        'Akkar (governorate)' => [self::Akkar],
        'Baalbek-Hermel' => [self::Baalbek, self::Hermel],
        'Beqaa' => [self::Zahle, self::WestBeqaa, self::Rashaya],
        'South' => [self::Saida, self::Jezzine, self::Tyre],
        'Nabatieh (governorate)' => [self::Nabatieh, self::Marjeyoun, self::Hasbaya, self::BintJbeil],
    ];

    public function label(): string
    {
        return match ($this) {
            self::Beirut => __('Beirut'),
            self::Baabda => __('Baabda'),
            self::Aley => __('Aley'),
            self::Chouf => __('Chouf'),
            self::Metn => __('Metn'),
            self::Keserwan => __('Keserwan'),
            self::Jbeil => __('Jbeil'),
            self::Tripoli => __('Tripoli'),
            self::Koura => __('Koura'),
            self::Zgharta => __('Zgharta'),
            self::Bsharri => __('Bsharri'),
            self::Batroun => __('Batroun'),
            self::MiniehDanniyeh => __('Minieh-Danniyeh'),
            self::Akkar => __('Akkar'),
            self::Baalbek => __('Baalbek'),
            self::Hermel => __('Hermel'),
            self::Zahle => __('Zahle'),
            self::WestBeqaa => __('West Beqaa'),
            self::Rashaya => __('Rashaya'),
            self::Saida => __('Saida'),
            self::Jezzine => __('Jezzine'),
            self::Tyre => __('Tyre'),
            self::Nabatieh => __('Nabatieh'),
            self::Marjeyoun => __('Marjeyoun'),
            self::Hasbaya => __('Hasbaya'),
            self::BintJbeil => __('Bint Jbeil'),
        };
    }

    /**
     * For the region select: governorate label => its districts.
     *
     * @return array<string, list<self>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::GOVERNORATES as $governorate => $districts) {
            $groups[__($governorate)] = $districts;
        }

        return $groups;
    }
}
