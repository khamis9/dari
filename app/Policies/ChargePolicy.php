<?php

namespace App\Policies;

use App\Models\Charge;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A charge is one apartment's share of an expense: the admin sees all of them, an owner only
 * those of their own apartments (404 for anything else).
 */
class ChargePolicy
{
    public function view(User $user, Charge $charge): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }

        return $user->isOwner() && (int) $charge->apartment->owner_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
