<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Client accounts are managed by the admin. Only client accounts can be edited from the Clients
 * screen: the admin's own account is changed in Settings, never through a client id.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $model): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny();
        }

        return $model->isClient() ? Response::allow() : Response::denyAsNotFound();
    }

    /** Tenant accounts: managed by the admin from Rentals, never through a client's or an admin's id. */
    public function manageTenant(User $user, User $model): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny();
        }

        return $model->isTenant() ? Response::allow() : Response::denyAsNotFound();
    }

    /** Owners' union responsibles who are not clients (a client's page is theirs). */
    public function manageResponsible(User $user, User $model): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny();
        }

        return $model->isUnionResponsible() ? Response::allow() : Response::denyAsNotFound();
    }

    /** A client's account statement (all their properties): the admin, or that client. */
    public function viewStatement(User $user, User $client): Response
    {
        if (! $client->isClient()) {
            return Response::denyAsNotFound();
        }

        return $user->isAdmin() || $user->id === $client->id ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Admin accounts (Settings > Admins): any admin manages every admin, never through a client id.
     */
    public function manageAdmin(User $user, User $model): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny();
        }

        return $model->isAdmin() ? Response::allow() : Response::denyAsNotFound();
    }
}
