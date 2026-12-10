<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Owner accounts are managed by the admin. Only owner accounts can be edited from the Owners
 * screen: the admin's own account is changed in Settings, never through an owner id.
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

        return $model->isOwner() ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Admin accounts (Settings > Admins): any admin manages every admin, never through an owner id.
     */
    public function manageAdmin(User $user, User $model): Response
    {
        if (! $user->isAdmin()) {
            return Response::deny();
        }

        return $model->isAdmin() ? Response::allow() : Response::denyAsNotFound();
    }
}
