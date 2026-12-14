<?php

namespace App\Enums;

use Illuminate\Support\Str;

/** The sub-types of the service catalogue. The value starts with its type: "caring.cleaning". */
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

    public function type(): ServiceType
    {
        return ServiceType::from(Str::before($this->value, '.'));
    }

    public function isOther(): bool
    {
        return str_ends_with($this->value, '.other');
    }

    public function label(): string
    {
        return match ($this) {
            self::Electrical => __('Electrical'),
            self::Sanitary => __('Sanitary'),
            self::Fixing => __('Fixing'),
            self::Outside => __('Outside'),
            self::Inside => __('Inside'),
            self::Painting => __('Painting'),
            self::Tiling => __('Tiling'),
            self::MunicipalityFees => __('Municipality fees'),
            self::Telephone => __('Telephone'),
            self::Electricity => __('Electricity'),
            self::CommonCharges => __('Common charges'),
            self::GeneratorFuel => __('Generator fuel'),
            self::Cleaning => __('Cleaning'),
            self::PestControl => __('Pest control'),
            self::Laundry => __('Laundry'),
            self::BuyingGoods => __('Buying goods'),
            self::Buying => __('Buying'),
            self::Selling => __('Selling'),
            self::Renting => __('Renting'),
            self::CollectingRent => __('Collecting rent'),
            self::Campaigns => __('Campaigns'),
            self::Inheritance => __('Inheritance'),
            self::TransferOfOwnership => __('Transfer of ownership'),
            self::Registration => __('Registration'),
            self::MaintenanceOther, self::RenovationOther, self::FollowUpOther,
            self::CaringOther, self::MarketingOther, self::LegalOther => __('Other (category)'),
        };
    }
}
