<?php

namespace App\Policies;

use App\Enums\PettyCashStatus;
use App\Models\PettyCashEntry;
use App\Models\User;

/**
 * Admins only. Cash given can be corrected by any admin; a spending by its holder, until it is approved.
 * Any admin approves or rejects a spending, their own too.
 */
class PettyCashEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, PettyCashEntry $entry): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, PettyCashEntry $entry): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        return ! $entry->isSpending() || ($entry->holder_id === $user->id && $entry->status !== PettyCashStatus::Approved);
    }

    public function delete(User $user, PettyCashEntry $entry): bool
    {
        return $this->update($user, $entry);
    }

    public function decide(User $user, PettyCashEntry $entry): bool
    {
        return $user->isAdmin() && $entry->isPending();
    }
}
