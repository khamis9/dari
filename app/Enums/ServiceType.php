<?php

namespace App\Enums;

/**
 * The service types the app came with, by code. The full list, with every name, is in the database
 * (OptionList::ServiceType, App\Models\Option); admins add to it.
 */
enum ServiceType: string
{
    case Maintenance = 'maintenance';
    case Renovation = 'renovation';
    /** Paid by the company on the client's behalf: recorded as "paid", reminded, charged to them by default. */
    case FollowUp = 'follow_up';
    case Caring = 'caring';
    case Marketing = 'marketing';
    case Legal = 'legal';
}
