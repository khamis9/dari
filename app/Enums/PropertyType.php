<?php

namespace App\Enums;

/**
 * The property types the code knows by name. The full list, with every name, is in the database (OptionList,
 * App\Models\Option); admins add to it. A building holds units; it is not one of the options.
 */
enum PropertyType: string
{
    case Building = 'building';
    case Apartment = 'apartment';
    case Chalet = 'chalet';
    case Villa = 'villa';
    case Commercial = 'commercial';
}
