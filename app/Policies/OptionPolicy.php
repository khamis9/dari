<?php

namespace App\Policies;

use App\Models\Option;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** The lists of options are the admins'. What an option allows depends on its list and on whether it is used. */
class OptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Lists that drive calculations or steps take no new options: the page and the forms check the list. */
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Names, and the order of a managed list. */
    public function update(User $user, Option $option): bool
    {
        return $user->isAdmin();
    }

    public function hide(User $user, Option $option): Response
    {
        return $user->isAdmin() && $option->canBeHidden() ? Response::allow() : Response::deny();
    }

    public function delete(User $user, Option $option): Response
    {
        return $user->isAdmin() && $option->canBeDeleted() ? Response::allow() : Response::deny();
    }
}
