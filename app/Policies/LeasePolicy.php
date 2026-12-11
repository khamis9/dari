<?php

namespace App\Policies;

use App\Models\Lease;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Leases are managed by the admin. A tenant sees their own leases (terms, schedule, payments, receipts);
 * anyone else's is a 404 for them.
 */
class LeasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Lease $lease): Response
    {
        return $user->isAdmin() || ($user->isTenant() && $lease->tenant_id === $user->id)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Lease $lease): bool
    {
        return $user->isAdmin();
    }

    /** Only a lease without payments: receipts were issued for the others. */
    public function delete(User $user, Lease $lease): bool
    {
        return $user->isAdmin() && ! $lease->hasPayments();
    }

    public function recordPayment(User $user, Lease $lease): bool
    {
        return $user->isAdmin();
    }
}
