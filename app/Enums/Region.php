<?php

namespace App\Enums;

/**
 * Lebanon's districts (qadaa) by code, for the demo data and the tests. The list itself, with its names and
 * governorates, is in the database (OptionList::Region, App\Models\Option); admins add to it.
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
}
