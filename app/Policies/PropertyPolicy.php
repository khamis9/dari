<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * The admin manages every property. A client sees their own units and standalone properties
 * (with their money); any other property is a 404 for them. A building contact (concierge or
 * representative) opens the contact page of their building, which never shows any money.
 */
class PropertyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Property $property): Response
    {
        if ($user->isAdmin() || ($user->isClient() && ! $property->isBuilding() && (int) $property->owner_id === $user->id)) {
            return Response::allow();
        }

        // Buildings are an admin screen (403, as for any admin page); anyone else's property is a 404.
        return $property->isBuilding() ? Response::deny() : Response::denyAsNotFound();
    }

    /** The building contact page: the building's details and announcements, nothing about money. */
    public function viewAsContact(User $user, Property $property): Response
    {
        return ($user->isConcierge() || $user->isClient()) && $property->hasContact($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Property $property): bool
    {
        return $user->isAdmin();
    }

    public function recordPayment(User $user, Property $property): bool
    {
        return $user->isAdmin() && ! $property->isBuilding();
    }
}
