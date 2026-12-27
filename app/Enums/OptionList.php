<?php

namespace App\Enums;

/**
 * The lists of options in the database (App\Models\Option), one set of names each in English and Arabic.
 *
 * Managed lists are the admins' own: add, rename, reorder, hide, delete what is not used. The others drive
 * calculations or steps (the enum with their logic is named beside each): their names can change, nothing else.
 */
enum OptionList: string
{
    case ServiceType = 'service_type';
    case ServiceSubtype = 'service_subtype';
    case MaintenanceCategory = 'maintenance_category';
    case PropertyType = 'property_type';
    case Region = 'region';
    case CadastralArea = 'cadastral_area';
    case Neighborhood = 'neighborhood';

    case MaintenanceStatus = 'maintenance_status'; // App\Enums\MaintenanceStatus
    case ServiceStatus = 'service_status'; // App\Enums\ServiceStatus
    case PettyCashStatus = 'petty_cash_status'; // App\Enums\PettyCashStatus
    case RentStatus = 'rent_status'; // App\Enums\RentStatus
    case LeaseStatus = 'lease_status'; // App\Enums\LeaseStatus
    case ServiceFrequency = 'service_frequency'; // App\Enums\ServiceFrequency
    case RentFrequency = 'rent_frequency'; // Lease::FREQUENCIES
    case ContractType = 'contract_type'; // App\Enums\ContractType

    public function label(): string
    {
        return match ($this) {
            self::ServiceType => __('Service types'),
            self::ServiceSubtype => __('Service sub-types'),
            self::MaintenanceCategory => __('Maintenance categories'),
            self::PropertyType => __('Property types'),
            self::Region => __('Regions'),
            self::CadastralArea => __('Cadastral areas'),
            self::Neighborhood => __('Neighborhoods'),
            self::MaintenanceStatus => __('Maintenance statuses'),
            self::ServiceStatus => __('Service statuses'),
            self::PettyCashStatus => __('Petty cash statuses'),
            self::RentStatus => __('Rent statuses'),
            self::LeaseStatus => __('Lease statuses'),
            self::ServiceFrequency => __('How often a service repeats'),
            self::RentFrequency => __('How often rent is paid'),
            self::ContractType => __('Contract types'),
        };
    }

    /** An x-icon name. */
    public function icon(): string
    {
        return match ($this) {
            self::ServiceType, self::ServiceSubtype, self::ServiceStatus => 'briefcase',
            self::MaintenanceCategory, self::MaintenanceStatus => 'wrench',
            self::PropertyType => 'buildings',
            self::Region, self::CadastralArea, self::Neighborhood => 'pin',
            self::PettyCashStatus => 'wallet',
            self::RentStatus => 'cash',
            self::LeaseStatus => 'key',
            self::ServiceFrequency, self::RentFrequency => 'calendar',
            self::ContractType => 'note',
        };
    }

    public function isManaged(): bool
    {
        return $this->uses() !== null;
    }

    /** @return list<self> */
    public static function managed(): array
    {
        return array_values(array_filter(self::cases(), fn (self $list): bool => $list->isManaged()));
    }

    /** @return list<self> */
    public static function fixed(): array
    {
        return array_values(array_filter(self::cases(), fn (self $list): bool => ! $list->isManaged()));
    }

    /**
     * Where a managed list's options are used: table and column.
     *
     * @return array{0: string, 1: string}|null
     */
    public function uses(): ?array
    {
        return match ($this) {
            self::ServiceType => ['services', 'type'],
            self::ServiceSubtype => ['services', 'subtype'],
            self::MaintenanceCategory => ['maintenance_requests', 'category'],
            self::PropertyType => ['properties', 'type'],
            self::Region => ['properties', 'region'],
            self::CadastralArea => ['properties', 'cadastral_area'],
            self::Neighborhood => ['properties', 'neighborhood'],
            default => null,
        };
    }

    /** A form cannot be sent without one of them: the last one visible stays. */
    public function isRequired(): bool
    {
        return ! in_array($this, [self::CadastralArea, self::Neighborhood], true);
    }

    /**
     * Options the app itself uses by name (the Tracking pages, the reminders of follow-up payments, the type a
     * new unit starts with): they can be renamed, never hidden or deleted.
     *
     * @return list<string>
     */
    public function protectedValues(): array
    {
        return match ($this) {
            self::ServiceType => [ServiceType::FollowUp->value, ServiceType::Caring->value],
            self::ServiceSubtype => array_map(fn (TrackingArea $area): string => $area->subtype()->value, TrackingArea::cases()),
            self::PropertyType => [PropertyType::Building->value, PropertyType::Apartment->value],
            default => [],
        };
    }
}
