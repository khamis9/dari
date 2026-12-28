<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * The admin manages every property. A client sees their own units and standalone properties
 * (with their money); any other property is a 404 for them. A building contact (the concierge or one of
 * the two responsibles) opens the contact page of their building. It shows no money, except to the owners'
 * union responsible when the admin lets them see that building's accounts (viewAccounts).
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

    /** The building contact page: nothing about money. */
    public function viewAsContact(User $user, Property $property): Response
    {
        return $user->canBeBuildingContact() && $property->hasContact($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * A building's accounts on the contact pages, read only: its expenses, its units' payments and what they owe.
     * Asked again on every request, so turning the switch off closes them at once. It opens nothing else: a unit's
     * own page, receipts and statements keep their rules (admins and the client who owns it).
     */
    public function viewAccounts(User $user, Property $property): Response
    {
        return $user->canBeBuildingContact() && $property->showsAccountsTo($user)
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
