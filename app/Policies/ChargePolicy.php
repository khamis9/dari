<?php

namespace App\Policies;

use App\Models\Charge;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A charge is one property's share of an expense: the admin sees all of them, a client only
 * those of their own properties (404 for anything else).
 */
class ChargePolicy
{
    public function view(User $user, Charge $charge): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        return $user->isClient() && (int) $charge->property->owner_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
