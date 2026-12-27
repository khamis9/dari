<?php

namespace App\Enums;

/**
 * The sub-types of services the app came with, by code: it starts with its type, "caring.cleaning". The full
 * list, with every name, is in the database (OptionList::ServiceSubtype, App\Models\Option); admins add to it.
 */
enum ServiceSubtype: string
{
    case Electrical = 'maintenance.electrical';
    case Sanitary = 'maintenance.sanitary';
    case Fixing = 'maintenance.fixing';
    case MaintenanceOther = 'maintenance.other';

    case Outside = 'renovation.outside';
    case Inside = 'renovation.inside';
    case Painting = 'renovation.painting';
    case Tiling = 'renovation.tiling';
    case RenovationOther = 'renovation.other';

    case MunicipalityFees = 'follow_up.municipality';
    case Telephone = 'follow_up.telephone';
    case Electricity = 'follow_up.electricity';
    case CommonCharges = 'follow_up.common_charges';
    case GeneratorFuel = 'follow_up.generator_fuel';
    case FollowUpOther = 'follow_up.other';

    case Cleaning = 'caring.cleaning';
    case PestControl = 'caring.pest_control';
    case Laundry = 'caring.laundry';
    case BuyingGoods = 'caring.buying_goods';
    case CaringOther = 'caring.other';

    case Buying = 'marketing.buying';
    case Selling = 'marketing.selling';
    case Renting = 'marketing.renting';
    case CollectingRent = 'marketing.collecting_rent';
    case Campaigns = 'marketing.campaigns';
    case MarketingOther = 'marketing.other';

    case Inheritance = 'legal.inheritance';
    case TransferOfOwnership = 'legal.transfer_of_ownership';
    case Registration = 'legal.registration';
    case LegalOther = 'legal.other';
}
