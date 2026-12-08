<?php

namespace App\Policies;

use App\Models\Apartment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * The admin manages every apartment. An owner sees only the apartments they own; for anyone
 * else's apartment the answer is 404, so an owner cannot even learn that an id exists.
 */
class ApartmentPolicy
{
    public function view(User $user, Apartment $apartment): Response
    {
        if ($user->isAdmin() || ($user->isOwner() && (int) $apartment->owner_id === $user->id)) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Apartment $apartment): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Apartment $apartment): bool
    {
        return $user->isAdmin();
    }

    /** Record a payment for this apartment. */
    public function recordPayment(User $user, Apartment $apartment): bool
    {
        return $user->isAdmin();
    }
}
