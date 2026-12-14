<?php

namespace App\Policies;

use App\Models\Service;
use App\Models\User;

/** Services and their items are the company's own follow-up: admins only. Clients see only what they are charged. */
class ServicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Service $service): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Service $service): bool
    {
        return $user->isAdmin();
    }

    /** Not once something was charged to the client: it can be cancelled instead. */
    public function delete(User $user, Service $service): bool
    {
        return $user->isAdmin() && ! $service->hasCharges();
    }
}
